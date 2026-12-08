# README – Stödfiler för ReceptLista (spec 004)

Denna fil förklarar vilka stödfiler som behövs, vad varje fil gör, hur filerna
hänger ihop och vad du måste göra på Synology NAS för att allt ska fungera.
Skriven för dig som inte är expert på kodning – steg för steg.

Specifikationen finns i `spec.md` i samma mapp. Denna README är den
praktiska guiden.

---

## 1. Översikt – hur filerna hänger ihop

Tänk dig ett flöde när någon öppnar startsidan i webbläsaren:

```
Webbläsare
   │  öppnar http://<NAS-IP>/  (public/index.html laddas)
   ▼
public/index.html          – själva webbsidan (HTML + vanlig JavaScript)
   │  när sidan laddas kör JS:n fetch('api/recipes.php?...')
   ▼
public/api/recipes.php     – ett API-endpoint som svarar med JSON
   │  börjar med: require bootstrap.php
   ▼
bootstrap.php              – laddar Composer-autoload + .env (miljövariabler)
   │
   ├── vendor/autoload.php  – gör att klasser i src/ hittas automatiskt (PSR-4)
   │
   └── src/functions.php    – innehåller env() som läser DB_HOST, DB_NAME osv.
   │
   ▼  API-filen anropar App\Db::query('SELECT ... WHERE Namn = ?', [$sok])
src/Db.php                   – enda filen som pratar direkt med databasen (PDO)
   │  bygger anslutningen från env()-variablerna och kör frågan säkert
   ▼
MariaDB på NAS:en           – databasen ReceptDB (eller ReceptDB_test för tester)
```

**Enkel tumregel:**
- `public/` = det webbläsaren ser (HTML, JS, API-filer som ger JSON).
- `src/` = PHP-kod som webbläsaren aldrig ser direkt.
- `src/Db.php` = den ENDA fil som får prata med databasen, alltid via `App\Db::query()`.
- `tests/` = tester som bara får köra mot en databas med "test" i namnet.

---

## 2. Fil för fil – vad den gör

### `composer.json`
En liten textfil som talar om för Composer (ett verktyg för PHP) att alla klasser
som börjar med `App\` ligger i mappen `src/`. T.ex. klassen `App\Db` ska då ligga
i filen `src/Db.php`. När du kör `composer install` skapas mappen `vendor/`
med en autoload-fil som gör att PHP automatiskt hittar rätt fil när kod skriver
`App\Db::query(...)`.

### `vendor/autoload.php` (skapas automatiskt av Composer)
Inte en fil du skriver själv. Alla andra PHP-filer börjar med att ladda denna,
så att alla klasser i `src/` blir tillgängliga.

### `bootstrap.php`
"Startmotorn" för varje API-fil. Gör två saker:
1. Laddar `vendor/autoload.php` (så klasserna i `src/` fungerar).
2. Läser in `.env`-filen om den finns (på NAS:en), så att miljövariablerna
   `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` finns tillgängliga.

Varje fil i `public/api/` ska börja med:
```php
require __DIR__ . '/../../bootstrap.php';
```

### `.env.example` och `.env`
`.env.example` är en mall som visar vilka variabler som behövs:
```
DB_HOST=localhost
DB_NAME=ReceptDB
DB_USER=app_user
DB_PASSWORD=ditt_losenord_har
```
Kopiera den till `.env` och fyll i riktiga värden. `.env` ska ALDRIG committas
till git (den ligger i `.gitignore`) eftersom den innehåller lösenord.

### `src/functions.php`
Innehåller funktionen `env('DB_NAME')` som hämtar ett värde från miljövariablerna.
All kod ska använda `env()` för att läsa konfiguration – aldrig `getenv()` direkt.
Fungerar både när variablerna kommer från Docker (env_file) och från `.env` på NAS:en.

### `src/Db.php`
Hjärtat i databaskopplingen. Klassen `App\Db` har en statisk metod:
```php
App\Db::query('SELECT * FROM recept WHERE Namn = ?', ['Pasta']);
```
- Metoden skapar en PDO-anslutning till MariaDB med uppgifterna från `env()`.
- Den kör alltid frågan med platshållare (`?`) – detta skyddar mot SQL-injektion.
- Ingen annan fil i projektet får använda PDO eller mysqli direkt.
- Returnerar rader som arrayer.

### `public/index.html`
Själva startsidan – och den ENDA HTML-sidan. Hela frontend är en single page
application (SPA): det finns bara denna `index.html`, och när innehållet ska
uppdateras (t.ex. efter sökning eller sortering) sker det utan sidomladdning.
Sidan innehåller HTML + vanlig JavaScript (inga ramverk). När sidan laddas kör
JS:n `fetch('api/recipes.php')` för att hämta recepten och bygger upp listan
i webbläsaren.

### `public/api/` (t.ex. `recipes.php`)
Map för API-endpoints. Varje fil är en "resurs" och svarar alltid med JSON.
Exempel `public/api/recipes.php`:
```php
<?php
// Hitta app-roten: lokalt är det projektroten, på NAS:en ligger koden
// utanför webroten i /volume1/webapps/receptdb
$appRoot = dirname(__DIR__, 2);                  // lokalt: projektroten
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/webapps/receptdb';    // NAS: kod utanför webroten
}
require $appRoot . '/bootstrap.php';

header('Content-Type: application/json');
$recept = App\Db::query('SELECT * FROM recept ORDER BY receptid DESC')->fetchAll();
echo json_encode($recept);
```

### `tests/DbTest.php` (och andra testfiler)
Tester skrivna för PHPUnit. Viktig säkerhetsregel: innan något test kör en
enda databasfråga ska det kontrollera att `env('DB_NAME')` innehåller "test".
Annars kastar testet ett fel och avbryter. Detta skyddar den riktiga databasen
ReceptDB från att råka ändras av misstag. Kopiera samma spärr till alla nya
testfiler.

### `scripts/check-no-raw-sql.sh`
Ett skript som CI kör för att kontrollera att ingen kod utanför `src/Db.php`
använder rå SQL, PDO eller mysqli direkt. Om någon bryter mot regeln stoppas
PR:en.

### `docker-compose.yml`
Beskriver två tjänster för lokal utveckling: `web` (PHP) och `test-db`
(MariaDB 10.11). Används bara lokalt på din dator – inte på NAS:en.

### `phpunit.xml`
Konfiguration för PHPUnit: var testerna ligger och vilken bootstrap som används.

---

## 3. Vad du behöver göra på Synology NAS – steg för steg

### Så ligger det på NAS:en (viktigt!)
```
/volume1/web/ReceptDB/            ← webroten för appen (motsvarar public/)
│   ├── index.html                     nås via http://<NAS-IP>/ReceptDB/
│   └── api/                           nås via http://<NAS-IP>/ReceptDB/api/...
│
/volume1/webapps/receptdb/      ← koden, utanför webroten (samma nivå som Web)
    ├── src/  (Db.php, functions.php)
    ├── vendor/  (efter composer install)
    ├── bootstrap.php, composer.json
    └── .env  (DB-uppgifter, aldrig i webroten!)
```
- Web Stations **open_basedir** måste innehålla båda mapparna
  (`/volume1/web` och `/volume1/webapps` – föräldernivå).
- Sätt behörighet för PHP-användaren (`http`) via DSM: Kontrollpanel -> Delad mapp -> webapps -> Redigera -> Behörigheter (ACL:er gäller före chmod). Komplettera gärna med `chown`/`chmod` på `/volume1/webapps/receptdb`.
- Endast innehållet i `public/` kopieras till `/volume1/web/ReceptDB/` –
  resten (`src/`, `.env`, `vendor/`) ligger kvar utanför webroten.
- Fördelen: även vid fel i PHP-konfigurationen kan ingen ladda ner kod
  eller lösenord via webbläsaren.

### Steg 1: Installera nödvändiga paket i DSM
1. Öppna **Paketcentral** i DSM.
2. Installera **Web Station** (om inte redan installerat).
3. Installera en **PHP-version** (8.2, 8.3 eller 8.4) – välj den i Web Station.
4. Installera **MariaDB 10.11** (databasen).
5. Installera **Composer** om det finns som paket; annars via Terminal (se nedan).

### Steg 2: Ladda upp projektet till NAS:en (två mappar!)
1. Packa projektmappen `ReceptLista` (utan `.git` och utan `vendor/`).
2. Ladda upp **koden** till `/volume1/webapps/receptdb/` (utanför webroten):
   `src/`, `bootstrap.php`, `composer.json`, `.env.example`, `tests/`, …
3. Ladda upp **endast innehållet i `public/`** till `/volume1/web/ReceptDB/`:
   `index.html`, `api/`
4. Sätt rättigheter på kodmappen (via SSH):
   ```bash
   sudo chown -R http:http /volume1/webapps/receptdb
   sudo chmod -R u+rX,go+rX /volume1/webapps/receptdb
   ```

### Steg 3: Installera Composer-beroenden på NAS:en
Öppna **Terminal** i DSM (Kontrollpanel → Terminal och SNMP → aktivera SSH,
logga in via SSH från din dator med `ssh admin@<NAS-IP>`), kör:
```bash
cd /volume1/webapps/receptdb
composer install
```
Om Composer inte är installerat på NAS:en, installera det först:
```bash
php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
php composer-setup.php
php composer.phar install
```

### Steg 4: Skapa .env på NAS:en (i kodmappen, utanför webroten!)
```bash
cd /volume1/webapps/receptdb
cp .env.example .env
nano .env    # eller annan editor
```
Fyll i:
```
DB_HOST=localhost
DB_NAME=ReceptDB
DB_USER=app_user
DB_PASSWORD=det_losenord_du_satte_i_create_users.sql
```

### Steg 5: Skapa databasen och användarna
1. Öppna **phpMyAdmin** på NAS:en (`http://<NAS-IP>/phpMyAdmin`).
2. Kör innehållet i `database_init/init_database.sql` (skapar ReceptDB + tabeller).
3. Kör `database_init/init.test_database.sql` (skapar ReceptDB_test för tester).
4. Öppna `database_init/create_users.sql`, byt ut platshållarlösenorden
   (`BytMig#Admin2024`, `BytMig#App2024`) mot riktiga starka lösenord, kör scriptet.

### Steg 6: Konfigurera Web Station
1. Öppna **Web Station** i DSM.
2. Gå till **Allmänna inställningar** och välj PHP 8.x.
3. Kontrollera **open_basedir** för PHP-profilen: den måste innehålla både
   `/var/services/web`, `/volume1/web` och `/volume1/webapps` (föräldern, se nedan; annars får PHP inte
   läsa kod och .env utanför webroten).
4. Appen ligger redan i webroten som undermapp: `/volume1/web/ReceptDB/` –
   ingen separat virtuell värd behövs. Den nås via `http://<NAS-IP>/ReceptDB/`
   och kan länkas från andra sidor på din sajt.

### Steg 7: Testa att det fungerar
1. Öppna `http://<NAS-IP>/ReceptDB/` i webbläsaren – du ska se startsidan (index.html).
2. Testa API:t direkt: `http://<NAS-IP>/ReceptDB/api/recipes.php` – ska ge JSON med recept.
3. Om det blir fel, kolla PHP-felloggen i Web Station eller kör:
   ```bash
   tail -f /var/log/php-fpm/error.log   # ungefärlig sökväg, kan variera
   ```

### Steg 8 (valfritt): Kör tester på NAS:en mot testdatabasen
```bash
cd /volume1/webapps/receptdb
DB_HOST=localhost DB_NAME=ReceptDB_test DB_USER=app_user DB_PASSWORD=... vendor/bin/phpunit
```
Testerna vägrar köra om DB_NAME inte innehåller "test" – det är meningen.

---

## 4. Lokal utveckling med Docker (på din egen dator)

Du behöver inte NAS:en för att utveckla – använd Docker:

```bash
# Starta lokal miljö (web + testdatabas)
docker compose up -d

# Kör tester mot testdatabasen (aldrig mot ReceptDB!)
docker compose exec web sh -c "DB_HOST=test-db DB_NAME=ReceptDB_test DB_USER=app DB_PASSWORD=app vendor/bin/phpunit"
```

Lokalt används `docker-compose.yml` med en egen MariaDB-container (`test-db`).
På NAS:en används istället den riktiga MariaDB:n och `.env`-filen – samma kod
fungerar på båda ställena tack vare `env()` och `bootstrap.php`.

---

## 5. Vanliga fel och lösningar

| Symptom | Trolig orsak | Lösning |
|---|---|---|
| `Class "App\Db" not found` | `composer install` inte körd | Kör `composer install` i projektroten |
| `Access denied for user 'app_user'` | Fel lösenord i `.env` eller användaren saknas | Kontrollera `.env`, kör `create_users.sql` i phpMyAdmin |
| Tom JSON-svar från api | Databasen/tabellerna saknas | Kör `init_database.sql` i phpMyAdmin |
| Startsidan är tom/vit | `public/` inte upladdad till `/volume1/web/ReceptDB/` | Kopiera innehållet i `public/` dit |
| `require bootstrap.php` failar på NAS:en | Kod ligger i `/volume1/webapps/receptdb`, inte i webroten | API-filerna hittar app-roten automatiskt via fallback-sökvägen – kontrollera att sökvägen stämmer |
| `open_basedir restriction` i PHP-felloggen | `/volume1/webapps` saknas i open_basedir (på föräldernivå) | Lägg till mappen i Web Station → PHP-profil → open_basedir |
| Test vägrar köra: "DB_NAME must contain test" | Du försökte köra mot ReceptDB | Sätt `DB_NAME=ReceptDB_test` |
| `vendor/` saknas efter uppdatering | `.gitignore` exkluderar den | Kör `composer install` på målmiljön |

---

## 6. Sammanfattning – minsta möjliga checklista på NAS:en

1. Web Station + PHP 8.x + MariaDB 10.11 installerat i DSM
2. Kod upladdad till `/volume1/webapps/receptdb/` (utanför webroten)
3. `public/` upladdad till `/volume1/web/ReceptDB/` (webroten)
4. `composer install` körd i `/volume1/webapps/receptdb`
5. `.env` skapad där från `.env.example` med riktiga DB-uppgifter
6. `open_basedir` i Web Station innehåller `/var/services/web`, `/volume1/web` och `/volume1/webapps` (föräldern); `chown`/`chmod` satt för `http`
7. `init_database.sql`, `init.test_database.sql` och `create_users.sql` körda i phpMyAdmin
8. `http://<NAS-IP>/ReceptDB/` visar startsidan och `http://<NAS-IP>/ReceptDB/api/recipes.php` ger JSON
