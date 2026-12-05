# Feature: Stödfiler enligt projektkonventionerna (AGENTS.md)

## Avsikt
Skapa de grundläggande stödfilerna som hela projektet vilar på, så att
applikationen (PHP 8.x, inget ramverk, PSR-4 via Composer) kan köras både
lokalt i Docker och i webbservern på Synology NAS – och så att tester alltid
körs mot en testdatabas, aldrig mot produktionsdatabasen ReceptDB.

## Bakgrund
Produktion och test kör i samma webbserver på samma NAS. Det finns alltså
ingen separat test-NAS – därför måste testerna skyddas i koden så att de
aldrig kan råka skriva till den riktiga databasen.

## Filer som ska skapas

### 1. `composer.json`
- PSR-4-autoload: namnrymd `App\` mappas till `src/`.
- Inget ramverk, bara autoload (och PHPUnit som dev-beroende för tester).
- Efter ändring körs `composer install` / `composer dump-autoload`.

### 2. `src/Db.php` – enda platsen där PDO får användas
- Klass `App\Db` med statisk metod `query(string $sql, array $params = []): PDOStatement`.
- Skapar PDO-anslutningen själv från env()-variablerna
  `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
- Sätter PDO-attribut: `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`.
- Alla anrop använder platshållare (`?`) – metoden kör `prepare()` + `execute($params)`.
- Ingen rå SQL-strängkonkatenering här heller.

### 3. `src/functions.php` – env()-hjälpare
- Funktion `env(string $key, ?string $default = null): ?string` som läser från
  `$_ENV` / `$_SERVER` (fungerar både med Dockers env_file och med .env-fil).
- Ingen kod utanför denna fil får anropa `getenv()` direkt.

### 4. `bootstrap.php`
- Laddar Composer-autoloadaren (`vendor/autoload.php`).
- På NAS:en läser även in `.env` om den finns (t.ex. via parse av filen till `$_ENV`),
  så att samma kod fungerar lokalt (Docker env_file) och i produktion (.env).
- Alla API-filer i `public/api/` ska inkludera denna fil först.

### 5. `.env.example` (och lokal `.env`)
- Mall för miljövariabler: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
- `.env` ska aldrig committas (ligger i `.gitignore`); bara `.env.example`.
- Exempel för test: `DB_NAME=ReceptDB_test`.

### 6. `public/index.html` + SPA
- Startsidan ligger i `public/index.html` (endast denna mapp exponeras via webben).
- Hela frontend är en single page application: en enda `index.html`,
  ingen sidomladdning – all uppdatering sker via `fetch` + DOM.
- Vanilla JS: ren `fetch` + DOM-manipulering, inget JS-ramverk.
- Hämtar data från `public/api/*.php`.

### 7. `public/api/` – ett JSON-endpoint per resurs
- Varje fil svarar alltid JSON (`Content-Type: application/json`).
- En fil per resurs, t.ex. `recipes.php` (lista recept, se spec 003).
- Varje API-fil laddar bootstrap först. Eftersom kod och publik del ligger på
  olika ställen på NAS:en används detta mönster:
  ```php
  $appRoot = dirname(__DIR__, 2);                  // lokalt: projektroten
  if (!file_exists($appRoot . '/bootstrap.php')) {
      $appRoot = '/volume1/mywebapps/receptdb';    // NAS: kod utanför webroten
  }
  require $appRoot . '/bootstrap.php';
  ```

### 8. `tests/DbTest.php` – testklass med säkerhetsspärr
- Alla tester (`tests/*.php`) måste innehålla en spärr som kastar fel om
  `DB_NAME` inte innehåller strängen `test` – innan någon fråga körs.
- Samma mönster ska kopieras till alla nya testfiler.
- Testerna körs mot `ReceptDB_test` (se `database_init/init.test_database.sql`).

### 9. `scripts/check-no-raw-sql.sh` – CI-spärr
- Script som söker igenom koden efter förbjudna mönster utanför `src/Db.php`:
  direkt användning av `PDO`, `mysqli`, `->query(`, `->exec(` med strängkonkatenering.
- CI ska stoppa PR:ar som bryter mot detta.

### 10. `docker-compose.yml` – lokal testmiljö
- Tjänst `web` (PHP 8.x med Composer) och tjänst `test-db` (MariaDB 10.11).
- Testerna körs enligt AGENTS.md:
  `docker compose exec web sh -c "DB_HOST=test-db DB_NAME=ReceptDB_test DB_USER=app DB_PASSWORD=app vendor/bin/phpunit"`

### 11. `phpunit.xml`
- Pekar på `tests/` och bootstrap till `bootstrap.php` eller `vendor/autoload.php`.

## Deployment på Synology NAS (faktisk layout)
- **Webrot** är `/volume1/web`. Appens publika del ligger i
  `/volume1/web/ReceptDB/` och nås via `http://<NAS-IP>/ReceptDB/`
  (så kan andra sidor på sajten länka till appen).
- **Koden ligger utanför webroten** i `/volume1/mywebapps/receptdb/`
  (samma nivå som `Web`): där finns `src/`, `vendor/`, `bootstrap.php`,
  `composer.json`, `.env`. Endast innehållet i `public/` kopieras till
  `/volume1/web/ReceptDB/`.
- Web Station måste ha båda mapparna i **open_basedir**, och `chown`/`chmod`
  ska vara satt så att PHP-användaren (`http`) får läsa `/volume1/mywebapps/receptdb`.
- Fördelen med denna uppdelning: även vid fel i PHP-konfigurationen kan ingen
  ladda ner `src/`, `vendor/` eller `.env` via webbläsaren.

## Begränsningar
- All databaskommunikation går via `App\Db::query()` med platshållare (`?`.
- `getenv()` får aldrig användas direkt – alltid via `env()`.
- Ingen rå SQL utanför `src/Db.php`.
- Tester får aldrig köras mot en databas utan "test" i namnet.
- All kod ska dokumenteras i koden; användningsinstruktioner i readme-filer
  skrivna för nybörjare.

## Acceptanskriterier
- `composer.json` med PSR-4 `App\` → `src/` finns och `vendor/autoload.php` fungerar.
- `App\Db::query('SELECT ... WHERE Namn = ?', [$namn])` returnerar rader som arrayer.
- `env('DB_NAME')` returnerar värde både från Docker env_file och från `.env`.
- `bootstrap.php` laddar autoload + .env utan fel både lokalt och på NAS:en.
- `tests/DbTest.php` vägrar köra om `DB_NAME=ReceptDB` (utan "test").
- `scripts/check-no-raw-sql.sh` hittar och rapporterar en exempelfil med rå SQL
  utanför `src/Db.php`, och passerar när koden följer reglerna.
- `docker compose up` startar `web` + `test-db`, och phpunit kör grönt mot
  `ReceptDB_test` enligt kommandot i AGENTS.md.
- `public/index.html` laddas i webbläsaren och kan nå `public/api/`-endpoints.
