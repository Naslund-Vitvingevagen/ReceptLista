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

## Ändringar 2026-12-19: bygg-på-lista, varningsrader och radera-knapp

Beställda ändringar av inköpslistans beteende (ersätter delar av punkterna
4, 5 och 7 ovan):

### 1. Ny kolumn `typ` i `shopping_list`
- Värden: `genererad` (skapad av "Skapa inköpslista"), `manuell` (tillagd
  via formuläret), `info` (varningsrad om recept som inte kunde hämtas).
- Migrering av befintlig databas: `database_init/add_typ_to_shopping_list.sql`
  (körs i phpMyAdmin mot ReceptDB på NAS:en). Gamla rader får default
  `manuell`, dvs de bevaras. Init-skripten för nya databaser är uppdaterade.

### 2. "Skapa inköpslista" bygger på listan i stället för att ersätta den
- Rader med typ `genererad` och `info` skrivs om vid varje generering så att
  de alltid speglar den AKTUELLA måltidsplanen (inga dubletter vid omklick).
- Rader med typ `manuell` rörs aldrig av genereringen.
- Plockad-status bevaras per ingrediensnamn över genereringar.
- Nya rader läggs sist i listan (efter ev. manuella rader).
- API:t svarar alltid med HELA den sparade listan (manuella + genererade +
  info), så huvudvyn och mobilvyn visar samma sak.

### 3. Varningsrader för recept som inte kunde hämtas
- Om ett recept inte ger några ingredienser skapas en rad med typ `info`,
  t.ex. "Vodkapasta kunde inte hämtas pga botskydd (HTTP 403)".
- Orsaker som särskiljs: saknad URL, botskydd (HTTP 401/403/429), timeout,
  nätverksfel, annat HTTP-fel, misslyckat AI-anrop, eller att inga
  ingredienser hittades.
- Info-rader sparas i `shopping_list` och visas i BÅDE huvudvyn
  (gulaktig rad, endast "Ta bort") och mobilvyn (ingen Plocka-knapp,
  räknas inte med i "Allt plockat"). Txt-exporten filtrerar bort info-rader.

### 4. Radera måltidsplan raderar också inköpslistan
- `DELETE api/mealplan.php` utan id/datum (hela måltidsplanen) raderar även
  hela `shopping_list`. Svaret innehåller `shopping_list_raderad: true`.
- Att ta bort ENSKILDA recept från måltidsplanen påverkar inte listan;
  den uppdateras nästa gång "Skapa inköpslista" klickas.

### 5. "Radera inköpslista"-knapp på båda sidorna
- Huvudsidan: ny knapp i inköpsliste-dialogen (bredvid Mobil/txt/Stäng).
- Mobilvyn: knappen flyttad ut ur "Allt plockat"-rutan och visas alltid
  så länge listan har rader.
- Knappen tömmer HELA `shopping_list` (DELETE utan id), även manuella rader.
  Det är enda sättet att tömma listan helt (förutom att radera måltidsplanen).

## Ändringar 2026-12-19 (senare samma dag): åtgärdsknappar på varningsrader

Bakgrund: vissa receptsajter (t.ex. tasteline.com via Cloudflare, ica.se)
blockerar eller fördröjer automatiska anrop medvetet – tasteline väntar
~30 s innan första byten skickas. Ingen rimlig timeout löser det pålitligt,
så varningsraderna fick två åtgärdsknappar i huvudvyn (index.html):

### 1. Ny kolumn `recept_id` i `shopping_list`
- NULL för vanliga rader; sätts på info-rader (varningar) så knapparna vet
  vilket recept de gäller. Samma migreringsfil
  (`database_init/add_typ_to_shopping_list.sql`) kör båda ALTER – säker att
  köra om även om man redan kört en äldre version (IF NOT EXISTS).

### 2. Knappen "Försök igen (40 s)" på varningsraden
- `POST api/shoppinglist.php { "retry": { "recept_id": N, "timeout": 40 } }`
- Hämtar om JUST det receptet med 40 s timeout (standardgenereringen använder
  10 s). Timeout valideras server-side (spann 10–120 s).
- Lyckas det: ingredienserna läggs till som `genererad`-rader och
  varningsraden tas bort. Misslyckas det: varningsradens text uppdateras med
  den nya orsaken (samma rad, ingen dubblett).
- Delad logik: `fetchRecipeItems()` används både av genereringen och retry.

### 3. Knappen "Klistra in ingredienser" på varningsraden
- Öppnar en textruta direkt under raden. Användaren klistrar in ingredienser
  (t.ex. kopierade från receptsidan som blockerar robotar).
- `POST api/shoppinglist.php { "parse": { "recept_id": N, "text": "..." } }`
- Mistral tolkar fritexten till strukturerade rader (egen systemprompt via
  `callMistral`s valfria `$systemPrompt`-parameter) och raderna läggs till
  som **manuella** rader – de bevaras alltså vid framtida genereringar.
  Varningsraden för receptet tas bort om tolkningen lyckas.
- Tom text eller text utan ingredienser ger 422 med tydligt fel.

### 4. Timeout
- Standardtimeout för recipthämtning är 10 s (var 5 s).
  `fetchPageText($url, $timeout)` tar timeout som parameter.

## Ändringar 2026-12-19 (tredje passet): receptlänk och knappregler

- `storedItems()` gör nu en `LEFT JOIN recept` och returnerar `recept_url`
  på rader kopplade till ett recept, så huvudvyn kan visa receptlänk och
  styra knapparna.
- Varningsrader med giltig URL visar länken **"Öppna receptet"**
  (`target="_blank"`, `rel="noopener"`) efter varningstexten – enkelt att
  öppna receptsidan och kopiera ingredienser därifrån.
- Knappen **"Försök igen (40 s)" visas bara för recept med giltig URL** –
  för recept utan URL finns ingen sida att hämta. Knappen "Klistra in
  ingredienser" visas på alla varningsrader med recept_id.

## Ändringar 2026-12-19 (fjärde passet): felkategori styr "Försök igen"

Bakgrund: vid botskydd (t.ex. ica.se HTTP 403) svarar sajten DIREKT – ett
retry-anrop tog 0,46 s i test. Längre timeout hjälper då aldrig, så knappen
ska inte visas för den typen av fel.

- Ny kolumn `orsak` (VARCHAR(20), NULL) i `shopping_list` – felkategori på
  info-rader: `timeout`, `botskydd`, `http`, `natverk`, `saknar_url`,
  `blockerad`, `ai_fel`, `tomt_resultat`, `curl`. Samma migreringsfil
  (`add_typ_to_shopping_list.sql`) kör alla tre ALTER (IF NOT EXISTS).
- `fetchPageText()` returnerar numera även `orsak` (kategori) vid sidan av
  den läsbara feltexten; `fetchRecipeItems()` skickar den vidare som
  `pageOrsak`. Varningsrader sparar kategorin i `orsak`-kolumnen, och
  `upsertInfoRow()` uppdaterar både text och kategori vid misslyckat retry.
- **Regel i huvudvyn: "Försök igen (40 s)" visas bara när `orsak` är
  `timeout` OCH receptet har giltig URL.** Vid botskydd, HTTP-fel,
  nätverksfel m.m. visas i stället bara felorsaken i radens text (samt
  "Klistra in ingredienser" och receptlänken). Vid `ai_fel` (AI-anropet
  misslyckades) retries hela genereringen enklast via "Skapa inköpslista".

## Ändringar 2026-12-19 (femte passet): varningsrader högst upp

- `storedItems()` sorterar nu med `ORDER BY CASE WHEN typ='info' THEN 0
  ELSE 1 END, sort_order, id` – varningsrader (recept som inte kunde
  hämtas) visas ALLTID högst upp i listan, i både huvudvyn och mobilvyn
  (båda läser via `storedItems()`). Övriga rader behåller sin sparade
  sort_order (drag-and-drop påverkas inte; info-rader är inte dragbara).

## Ändringar 2026-12-19 (sjätte passet): dubletthantering

Bakgrund: manuella tillägg skapade dubletter (t.ex. tre rader "olja") och
genererade rader krockade med manuella rader med samma namn.

**Invariant: en rad per ingrediensNAMN (gemener, trimmad) – aldrig dubletter.**

- Ny hjälpfunktion `itemKey()` ger matchnyckel (namn + basenhet) och
  enhetsfaktor; `mergeItems()` grupperar numera på namn och summerar bara
  rader vars enheter går att konvertera till samma basenhet (vid oförenliga
  enheter behålls den första radens mängd).
- Ny funktion `addOrMergeItem()` används av ALLA tilläggsvägar (manuellt
  formulär, "Klistra in ingredienser"/parse, "Försök igen"/retry): finns
  ingrediensen redan summeras mängderna i basenheten (1 msk + 0,5 msk =
  22,5 ml); vid oförenlig enhet (t.ex. st mot ml) vinner den NYA
  inmatningen. Övriga rader med samma namn städas bort. "Manuell" vinner
  som typ så att rader med manuellt innehåll aldrig raderas vid generering.
- Ny funktion `consolidateManualDupes()` körs vid varje generering och städar
  bort gamla dubletter bland manuella rader (samma regel: summera när det
  går, annars vinner första raden). Idempotent.
- `manualRowExists()` matchar på namn (oavsett enhet) och `appendItems()`
  hoppar över genererade ingredienser som redan finns som manuell rad –
  användarens manuella rad gäller, och mängden växer inte vid omgenerering
  (verifierat: två genereringar i rad ger identiska mängder).
- Känd begränsning: att REDIGERA en rad (Ändra) till ett namn som redan
  finns skapar fortfarande en dubblett – dubletthanteringen körs vid
  tillägg och generering, inte vid redigering.

## Ändringar 2026-12-19 (sjunde passet): sortering efter butikskategori

Ingredienserna sorteras i butiksordning så listan följer en vanlig
butiksrunda. Valda designval (av beställaren): AI + nyckelord som metod,
kategorierna nedan i denna ordning, och ENDAST sortering (inga rubriker).

- **Ny fil `src/Kategorier.php`** (klass `App\Kategorier`) – ALL kategori-
  logik på ett ställe, lätt att utöka för icke-experter:
  - `ORDNING`: kategorierna i butiksordning – Frukt & grönt, Bröd, Mejeri,
    Kött & chark, Fisk & skaldjur, Frysvaror, Skafferi, Kryddor, Drycker,
    Övrigt. Ordningen i listan ÄR sorteringsordningen. Lägg till fler
    kategorier här.
  - `NYCKELORD`: nyckelord per kategori för manuell mappning. Längsta
    träffande nyckelord vinner ('tomatpuré' slår 'tomat', 'mjölk' slår
    'mjöl'). Okända ingredienser hamnar i Övrigt.
  - Hjälpfunktioner: `normalisera()` (validerar AI-kategori mot ORDNING),
    `franNyckelord()`, `kategoriFor()` (AI → nyckelord → Övrigt),
    `sorteringsIndex()`.
- **Ny kolumn `kategori` VARCHAR(40) NULL** i `shopping_list` (samma
  migreringsfil, fjärde ALTER). AI:ns kategori sparas; manuella tillägg får
  kategori via nyckelorden; gamla rader (NULL) kategoriseras via nyckelorden
  vid läsning i `storedItems()`.
- **AI-prompterna** (generering + parse) ber numera Mistral sätta
  `kategori` på varje ingrediens – listan byggs dynamiskt från
  `Kategorier::ORDNING` så egena kategorier följer med automatiskt.
  `normalizeAiItems()` validerar mot ORDNING (okända värden → null →
  nyckelordsfallback).
- **Sortering i `storedItems()`** (PHP `usort`, gäller både huvudvy, mobil
  och txt-export): 1) varningsrader (info) först, 2) kategori enligt
  ORDNING, 3) sparad sort_order inom kategori. Drag-and-drop ordnar alltså
  rader INOM en kategori – att dra en rad till en annan kategori "fastnar
  inte" eftersom kategorisorteringen går före.
- Verifierat: AI kategoriserar korrekt (vispgrädde→Mejeri, rigatoni→Skafferi,
  vodka→Drycker), nyckelord träffar rätt på 31 testingredienser inkl.
  kluriga fall (tomatpuré, mjölk, fisksås, pepparoni), manuell adds får
  nyckelordskategori, och GET/POST returnerar samma butiksordning.

## Ändringar 2026-12-19 (åttonde passet): kategorirubriker som går att dra

Beställaren ångrade "bara sortering" – varje kategori ska nu ha en
**rubrikrad** i listan, och man ska kunna **dra i rubriken för att flytta
HELA kategorin** på en gång.

- **Ny tabell `kategori_ordning`** (kategori PK, sort_order) sparar
  användarens egen kategoriordning. Samma migreringsfil
  (`add_typ_to_shopping_list.sql`) skapar den (IF NOT EXISTS).
- **`kategoriOrdning()`** i shoppinglist.php returnerar den effektiva
  ordningen: sparad ordning + kategorier från `Kategorier::ORDNING` som
  ännu inte sparats (nya kategorier läggs sist). `storedItems()` sorterar
  efter denna (info-rader först, sedan kategori, sedan sort_order).
- **POST `{ kategori_ordning: [...] }`** sparar ny ordning. Bara kända
  kategorier tillåts (valideras mot ORDNING via `normalisera()`); kategorier
  som utelämnas kompletteras sist i ORDNING-ordning.
- **PUT med `kategori`** byter en rads kategori (valideras, 422 vid ogiltig).
- **Huvudvyn (index.html)**: `renderShopping()` är uppdelad i
  `buildInfoRow()` (varningar först), `buildKatHeader()` (dragbar rubrik per
  kategori) och `buildItemRow()` (ingrediensrader). Dra rubrik →
  `flyttaKategori()` postar ny ordning. Släpp rad på rubrik →
  `flyttaRadTillKategori()` puttar ny kategori. Rad-drag tillåts bara inom
  samma kategori.
- **Mobilvyn (mobil.html)**: statiska kategorirubriker (drag-and-drop finns
  inte på touch – ordningen ändras i huvudvyn).
- Verifierat via API: standardordning, sparad egen ordning (Mejeri först),
  avvisad påhittad kategori, kategoribyte på rad (422 vid ogiltig), samt
  node --check på båda JS-filerna.

## Ändringar 2026-12-19 (nionde passet): sparade ingredienslistor per recept

Bakgrund: recept som blockerar automatisk hämtning (botskydd) eller saknar
URL kräver att användaren klistrar in ingredienser manuellt varje gång.
Nu sparas den inklistrade texten kopplad till receptet så man slipper
klistra in igen.

### 1. Ny tabell `recept_ingredienslista`
- `recept_id` (PK, FK → recept ON DELETE CASCADE), `ingredienser` (TEXT,
  råtext max 10000 tecken), `uppdaterad` (TIMESTAMP).
- Samma migreringsfil (`add_typ_to_shopping_list.sql`) skapar den
  (IF NOT EXISTS). Init-skripten uppdaterade.

### 2. Nytt API `public/api/receptingredienser.php`
- `GET ?recept_id=N` → `{recept_id, ingredienser, finns, uppdaterad}`
- `PUT/POST {recept_id, ingredienser}` → upsert (ON DUPLICATE KEY UPDATE),
  422 vid tom text, max 10000 tecken
- `DELETE ?recept_id=N` → raderar den sparade listan

### 3. Sparad lista har företräde vid generering
- `receptSparadLista($rid)` i shoppinglist.php hämtar sparad text (cachas
  per anrop). Finns den används den I STÄLLET för webbhämtning – snabbare
  och kringgår botskydd.
- Recept utan URL men med sparad lista släpps igenom filtret (tidigare
  stoppades de med varning 'saknar_url').
- Parse-flödet ("Klistra in ingredienser" på varningsrad) sparar nu också
  texten i `recept_ingredienslista` – det är så listan "lär sig".

### 4. Gränssnitt i receptlistan (index.html)
- Ny knapp **"Ingredienslista"** på varje receptrad (visar "(sparad)" om
  det finns en sparad lista). Öppnar popup med textarea där texten kan
  ändras/klistras in på nytt.
- Popupen har **Spara** (PUT), **Radera** (DELETE med bekräftelse) och
  **Stäng**. Escape och klick på bakgrund stänger.
- Recept med sparad lista markeras INTE grått i måltidsplan-vyn (de behöver
  ingen URL) och räknas inte med i "gråa rader"-varningen.
- `recipes.php` returnerar nu `har_sparad_lista` (0/1) per recept.

### Designval: råtext sparas, AI parsar vid generering
Användarens önskemål "när man sparar så genereras nya värden kopplade till
receptet" tolkades som att RÅTEXTEN sparas kopplad till receptet – AI:n
parsar texten till strukturerade ingredienser först vid
genereringstillfället ("Skapa inköpslista"). Fördel: användaren kan redigera
texten fritt i popupen utan att behöva tänka på struktur, och AI-tolkningen
kan förbättras över tid utan att gamla sparade listor påverkas.
