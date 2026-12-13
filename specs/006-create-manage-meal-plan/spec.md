# Feature: Måltidsplan och inköpslista

## Avsikt
Användaren ska kunna lägga till recept i en måltidsplan, visa måltidsplanen
filtrerad i receptlistan, ta bort recept från planen, och skapa en
inköpslista över ingredienserna i alla recept i måltidsplanen. Inköpslistan
genereras med hjälp av Mistral API, kan redigeras rad för rad, sorteras med
drag-and-drop och exporteras som en txt-lista.

## Ny databastabell: `meal_plan`
- En recept kan ligga i måltidsplanen flera gånger (olika dagar), därför är
  nyckeln kombinationen (recept_id, plan_datum) – inte bara recept_id.
- Tabellen ska läggas till i **alla relevanta spec.md** (särskilt
  `specs/002-databas-structur/spec.md`) och i **databasskripten som skapats
  tidigare**: `database_init/init_database.sql` och
  `database_init/init.test_database.sql` (testdatabasen måste innehålla
  samma tabell; namnet måste innehålla "test" enligt tests/DbTest.php).

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| recept_id | INT | Referens till recept.receptid | FOREIGN KEY, NOT NULL |
| plan_datum | DATE | Vilken dag/datum receptet är planerat | NOT NULL |
| PRIMARY KEY | - | - | (recept_id, plan_datum) |

- Foreign key: `meal_plan.recept_id` → `recept.receptid` (ON DELETE CASCADE,
  så måltidsplan-rader försvinner när receptet raderas).
- InnoDB, utf8mb4/utf8mb4_unicode_ci, samma som övriga tabeller.

## Begränsningar
- All databaskommunikation går via App\Db::query() med platshållare (?) –
  aldrig rå SQL, aldrig PDO/mysqli direkt utanför src/Db.php.
- Vanilla JS SPA i public/ – ingen sidomladdning för receptlistan; nya vyer
  (måltidsplan, inköpslista) får egna sidor/vyer men fortfarande utan hel
  sidomladdning av hela appen där det är möjligt.
- API: JSON-svar från filer i public/api/, en fil per resurs
  (t.ex. public/api/mealplan.php, public/api/shoppinglist.php).
- Mistral API-nyckel (MISTRAL_API_KEY i .env, via env()) används bara
  server-side – aldrig i klient-JS.
- Tester får bara köras mot testdatabasen (namn innehåller "test").

## Funktionella krav

### 1. Lägg till recept i måltidsplanen
- På första sidan, i receptlistan, ska varje receptrad ha en länk
  (t.ex. "Lägg till i måltidsplan").
- Klick på länken lägger till receptet i tabellen `meal_plan`
  (med dagens datum som plan_datum, eller låt användaren välja datum först
  via en liten dialog – minst dagens datum som default).
- Samma recept kan läggas till flera gånger (olika plan_datum).
- Visuell bekräftelse (t.ex. kort "Tillagd i måltidsplanen").

### 2. Menyval i sektionen "Recept"
- Högst upp i sektionen som heter "Recept" ska det finnas två menyval:
  - **"Visa måltidsplan"** – klick filtrerar receptlistan så att bara recept
    som finns i `meal_plan` visas (join mot meal_plan, DISTINCT på receptid).
  - **"Skapa inköpslista"** – se punkt 4.
- Det ska gå att växla tillbaka till "alla recept" (ett menyval eller
  "Rensa filter" ska även tömma måltidsplan-vyn).

### 3. Visa och hantera måltidsplanen
- När "Visa måltidsplan" är aktiv visas bara recept i måltidsplanen.
- Varje rad i denna lista ska ha ett val för att **ta bort receptet från
  måltidsplanen** (DELETE från meal_plan för det recept_id + plan_datum;
  vid flera förekomster samma dag – ta bort den specifika raden, eller alla
  för receptet; spec: en "Ta bort"-länk per rad som tar bort just den
  planerade förekomsten).
- **Recept utan giltig URL markeras med grå bakgrund** i måltidsplan-vyn
  (CSS-klass `tr.no-url`, grå bakgrund `#e0e0e0` och dämpad text). Detta
  gäller bara när måltidsplanen visas – i "alla recept" är raderna normala.
  Tooltip på raden: "Detta recept har ingen URL – ingredienser kan inte
  hämtas automatiskt. Lägg till dem manuellt i inköpslistan."
  En URL är "giltig" om den börjar med `http://` eller `https://`.
- När måltidsplanen innehåller minst en grå rad (utan URL) visas texten
  **"Gråa rader har inte lagts till i inköpslistan"** bredvid knappen
  "Skapa inköpslista" (element `#gray-warning`), som en påminnelse om att
  dessa ingredienser måste läggas till manuellt.

### 4. Skapa inköpslista via Mistral API
- Klick på "Skapa inköpslista" samlar alla recept i måltidsplanen (namn, URL,
  notering – noteringen antas innehålla ingredienser/mängder, annars hämtas
  ingredienser från receptsidan via URL om möjligt).
- **Recept utan giltig URL filtreras bort server-side** innan Mistral anropas
  – de kan inte bidra med några ingredienser automatiskt. En URL är giltig
  om den börjar med `http://` eller `https://`. Sådana recept visas i stället
  med grå bakgrund i måltidsplanen (se punkt 3) så användaren vet att
  ingredienserna måste läggas till manuellt i inköpslistan.
- Servern anropar Mistral API (server-side, nyckel från env) med alla recept
  och ber om strukturerad JSON: en lista med `{ ingrediens, mangd, enhet }`.
- **Dubletter ska slås ihop och summeras** – men bara efter att alla mängder
  konverterats till samma enhet (t.ex. gram, ml, st). Om Vibe/Mistral har
  tillgång till miniräknare som tool ska den användas för summeringen.
- Sammanslagna rader markeras med en ikon märkt **"S+A"** (sammanslagen och
  adderad). Klick på ikonen visar de ursprungliga värdena med enheter och
  **receptnamn per källa** så användaren kan verifiera att summeringen blev
  rätt. Receptnamnet är en länk som hoppar till det receptet i receptlistan
  (receptlistan växlar till "alla recept", raden markeras och scrollas fram).
- Svaret från Mistral valideras server-side: ogiltig JSON, tomma rader och
  saknade enheter hanteras med tydligt fel eller fallback.

### 5. Inköpslistans sida (ny sida/vy)
- Inköpslistan presenteras på en ny sida/vy.
- Per ingrediensrad: ingrediensnamn, total mängd + enhet.
- Per rad finns knapparna **"Ta bort"** och **"Ändra"** (ändra ingrediens,
  mängd eller enhet inline).
- Det ska gå att **manuellt lägga till en ingrediens** i listan via ett
  formulär (ingrediens, mängd, enhet + "Lägg till").
- Raderna ska kunna **flyttas med drag-and-drop** för att sortera listan i
  den ordning varorna dyker upp i butiken. Ordningen ska sparas (t.ex.
  kolumn `sort_order` i en tabell för inköpslistan, eller temporärt i
  sessionen – spec: minst temporär ordning per genererad lista).

### 6. Exportera txt-lista
- Knappen **"Skapa txt lista"** formaterar listan i textformat, en ingrediens
  per rad, i den valda sorteringsordningen, och laddar ner/visar filen
  (t.ex. `inkopslista.txt`). Ingrediensnamnet paddas så mängden hamnar i en jämn kolumn.

### 7. Mobilsida (knappen "Mobil")
- Knappen **"Mobil"** i menyn öppnar en helt ny sida (`public/mobil.html`)
  som bara innehåller inköpslistan: ingrediens, mängd, enhet och en knapp
  **"Plockad"** per rad. Sidan är mobiloptimerad (viewport, stora touchytor).
- Klick på knappen är en **3-lägesknapp**: "Plocka" (ingen gjort något) →
  första klicket "Plockar" (knappen får en **egen färg per webklient**, från en
  `rl_client`-cookie; servern sparar `plockar_client`) → andra klicket
  "Plockad" (grå knapp, hela raden överstruken, server: `plockad=1`).
  Tredje klicket ångrar tillbaka till "Plocka".
- Sidan pollar servern var 15:e sekund (`GET api/shoppinglist.php`) och
  uppdaterar vilka rader som är plockade.
- Inköpslistan sparas i tabellen `shopping_list` när den genereras (plockad-status
  bevaras per ingrediens vid omgenerering).

## API
- `POST public/api/mealplan.php { "recept_id": 123, "plan_datum": "2025-01-15" }`
  → lägger till i måltidsplanen, 201. Validera att receptet finns (404 annars).
- `DELETE public/api/mealplan.php?id=<recept_id>&datum=<plan_datum>` → 200.
- `GET public/api/mealplan.php` → lista över måltidsplanen (recept + datum), 200.
- `GET public/api/recipes.php?mealplan=1` → bara recept som finns i meal_plan
  (tilläggsparameter till befintlig recipes.php).
- `POST public/api/shoppinglist.php` → { "recipes": [recept_id, ...] } eller
  "alla i måltidsplanen" → anropar Mistral server-side, returnerar
  `200 { "items": [ { "ingrediens": "...", "mangd": 2, "enhet": "dl",
  "merged": true, "sources": [ { "mangd": 1, "enhet": "dl",
  "recept_id": 5, "recept": "Pasta Carbonara" }, ... ] } ] }`.
  `sources` sparas bara för S+A-markerade rader och innehåller alltid
  recept_id + receptnamn per ursprunglig ingrediens.
- Alla parametrar whitelistas/valideras; SQL alltid med platshållare.

## Acceptanskriterier
- Tabellen `meal_plan` finns i både `init_database.sql` (ReceptDB) och
  `init.test_database.sql` (ReceptDB_test), och är dokumenterad i
  `specs/002-databas-structur/spec.md`.
- Varje receptrad på startsidan har en länk som lägger till receptet i
  måltidsplanen (POST mealplan.php → 201).
- "Visa måltidsplan" filtrerar receptlistan till bara recept i meal_plan;
  "Ta bort" per rad tar bort receptet från måltidsplanen.
- "Skapa inköpslista" anropar Mistral server-side och visar listan på ny sida
  med mängd + enhet per ingrediens, samt "Ta bort" och "Ändra" per rad.
- **Recept utan giltig URL (ej http/https) exkluderas från AI-genereringen**
  och markeras med grå bakgrund (`tr.no-url`) i måltidsplan-vyn. Vid gråa
  rader visas även varningstexten "Gråa rader har inte lagts till i
  inköpslistan" bredvid "Skapa inköpslista"-knappen.
- Dublett-ingredienser slås ihop med summerad mängd i samma enhet; S+A-ikon
  visar ursprungliga värden vid klick.
- Rader kan sorteras med drag-and-drop; "Skapa txt lista" ger en rad per
  ingrediens i vald ordning.
- Saknas MISTRAL_API_KEY svarar shoppinglist-endpoint 502 med tydligt fel.
- Alla DB-anrop använder platshållare; tester körs bara mot ReceptDB_test.
