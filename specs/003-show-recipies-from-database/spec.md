# Feature: Visa recept från databasen på startsidan

## Avsikt
Användaren ska kunna se alla recept från ReceptDB i en lista på startsidan,
med möjlighet att söka, filtrera på taggar och betyg samt sortera listan.

## Begränsningar
- All databaskommunikation går via App\Db::query() med platshållare (?) – aldrig rå SQL
  och aldrig PDO/mysqli direkt utanför src/Db.php.
- Inget extra JS-ramverk – ren fetch + DOM i public/ (vanilla JS SPA).
- Hela lösningen är en single page application: en enda `public/index.html`,
  ingen sidomladdning – all filtrering, sortering och uppdatering av listan
  sker via fetch + DOM.
- API: JSON-svar från filer i public/api/, en fil per resurs
  (t.ex. GET public/api/recipes.php som returnerar receptlistan).
- Sökning, filtrering och sortering ska kunna kombineras i samma anrop.
- Listan ska rendera på startsidan (public/index.html) utan sidomladdning.
- Tester får bara köras mot testdatabasen (namn innehåller "test", se tests/DbTest.php).

## Funktionella krav

### 1. Visa alla recept
- Startsidan ska vid laddning hämta alla recept från tabellen `recept`
  (kolumner: receptid, URL, notering, Namn, betyg) tillsammans med varje
  recepts taggar (via recept_tag_lista och recept_tags).
- Varje rad i listan ska visa minst: Namn, betyg, URL (som länk), notering
  och tillhörande taggar.

### 2. Fritextsökning på alla kolumner i recept
- Ett sökfält på sidan ska söka på samtliga kolumner i `recept`
  (receptid, URL, notering, Namn, betyg).
- Sökningen ska vara case-insensitive (LIKE med LOWER eller motsvarande).
- Tom söksträng ska returnera alla recept.

### 3. Taggfilter – 0, 1 eller flera taggar
- Användaren ska kunna välja 0, 1 eller flera taggar (t.ex. checkboxar eller
  multi-select fylld från recept_tags).
- 0 valda taggar = ingen taggfiltrering.
- 1 eller flera valda taggar = bara recept som har ALLA de valda taggarna
  (AND-semantik inom taggfiltret: väljer man 2 taggar krävs båda).

### 4. Betygsfilter – högre eller lägre än angivet betyg
- Användaren ska ange ett betyg (1-5) och välja riktning:
  "högre än" (>) eller "lägre än" (<).
- Ingen vald riktning = ingen betygsfiltrering.

### 5. Sortering på samtliga fält
- Listan ska kunna sorteras stigande (ASC) eller fallande (DESC) på alla
  kolumner i recept: receptid, URL, notering, Namn, betyg.
- Klick på kolumnrubrik växlar mellan ASC och DESC.
- Standard vid sidladdning: sortera på receptid DESC (nyast först).

## API
- GET public/api/recipes.php stöder följande query-parametrar (alla valfria):
  - `q`         – fritextsökning på alla kolumner i recept
  - `tags`      – kommaseparerad lista med tag_id (OR-semantik)
  - `betyg`     – numeriskt värde 1-5
  - `betyg_dir` – `gt` (högre än) eller `lt` (lägre än)
  - `sort`      – kolumn att sortera på: receptid, URL, notering, Namn, betyg
  - `dir`       – `asc` eller `desc`
- Svar: JSON med lista av recept, där varje recept inkluderar sina taggar.
  Dessutom ingår `plan_datum` (planerade datum i måltidsplanen) och
  `har_sparad_lista` (1 om receptet har en sparad ingredienslista, annars 0).
  Dessa två fält och deras användning beskrivs i spec 006.
- Felaktiga parametrar (t.ex. ogiltig sort-kolumn) ska svaras med 400,
  aldrig användas direkt i SQL (whitelist mot tillåtna kolumner).

## Acceptanskriterier
- GET /api/recipes.php utan parametrar returnerar alla recept med taggar, 200.
- `?q=pasta` returnerar recept där någon av kolumnerna innehåller "pasta"
  (case-insensitive).
- `?tags=1,3` returnerar bara recept kopplade till BÅDA tag_id 1 och 3 (AND).
- `?betyg=3&betyg_dir=gt` returnerar recept med betyg > 3;
  `?betyg=3&betyg_dir=lt` returnerar betyg < 3.
- `?sort=Namn&dir=asc` sorterar fallande på Namn; `dir=desc` stigande.
- Alla parametrar går att kombinera (sök + taggar + betyg + sortering).
- `?sort=DROP TABLE` eller annat försök till SQL-injektion svarar 400 och
  skadar inte databasen.
- Startsidan visar listan, sökfält, taggväljare, betygsfilter och sorterbara
  kolumnrubriker – allt utan sidomladdning (fetch + DOM).
- Tester för detta körs bara mot ReceptDB_test.
