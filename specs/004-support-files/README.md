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
require __DIR__ . '/../../bootstrap.php';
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

### Steg 1: Installera nödvändiga paket i DSM
1. Öppna **Paketcentral** i DSM.
2. Installera **Web Station** (om inte redan installerat).
3. Installera en **PHP-version** (8.2, 8.3 eller 8.4) – välj den i Web Station.
4. Installera **MariaDB 10.11** (databasen).
5. Installera **Composer** om det finns som paket; annars via Terminal (se nedan).

### Steg 2: Ladda upp projektet till NAS:en
1. Packa projektmappen `ReceptLista` (utan `.git` och utan `vendor/`).
2. Ladda upp den till en mapp på NAS:en, t.ex. via File Station till
   `/volume1/web/ReceptLista/` (web-mappen som Web Station använder).
   - Tips: högerklicka på mappen i File Station → Egenskaper → se till att
     användaren som kör PHP (t.ex. `http`) har läsrättigheter.

### Steg 3: Installera Composer-beroenden på NAS:en
Öppna **Terminal** i DSM (Kontrollpanel → Terminal och SNMP → aktivera SSH,
logga in via SSH från din dator med `ssh admin@<NAS-IP>`), kör:
```bash
cd /volume1/web/ReceptLista
composer install
```
Om Composer inte är installerat på NAS:en, installera det först:
```bash
php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
php composer-setup.php
php composer.phar install
```

### Steg 4: Skapa .env på NAS:en
```bash
cd /volume1/web/ReceptLista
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
3. Skapa en **virtuell värd** (eller använd standard):
   - Namn: ReceptLista
   - Rotmapp: `/volume1/web/ReceptLista/public`  ← viktigast: peka på `public/`, inte projektroten
4. Spara. Nu ska `http://<NAS-IP>/` (eller den virtuella värdens port) visa startsidan.

### Steg 7: Testa att det fungerar
1. Öppna `http://<NAS-IP>/` i webbläsaren – du ska se startsidan (index.html).
2. Testa API:t direkt: `http://<NAS-IP>/api/recipes.php` – ska ge JSON med recept.
3. Om det blir fel, kolla PHP-felloggen i Web Station eller kör:
   ```bash
   tail -f /var/log/php-fpm/error.log   # ungefärlig sökväg, kan variera
   ```

### Steg 8 (valfritt): Kör tester på NAS:en mot testdatabasen
```bash
cd /volume1/web/ReceptLista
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
| Startsidan är tom/vit | Web Station pekar på fel mapp | Peka rotmappen på `public/` |
| Test vägrar köra: "DB_NAME must contain test" | Du försökte köra mot ReceptDB | Sätt `DB_NAME=ReceptDB_test` |
| `vendor/` saknas efter uppdatering | `.gitignore` exkluderar den | Kör `composer install` på målmiljön |

---

## 6. Sammanfattning – minsta möjliga checklista på NAS:en

1. Web Station + PHP 8.x + MariaDB 10.11 installerat i DSM
2. Projektet upladdat till `/volume1/web/ReceptLista/`
3. `composer install` körd på NAS:en
4. `.env` skapad från `.env.example` med riktiga DB-uppgifter
5. `init_database.sql`, `init.test_database.sql` och `create_users.sql` körda i phpMyAdmin
6. Web Station virtuell värd pekar på `.../ReceptLista/public`
7. `http://<NAS-IP>/` visar startsidan och `/api/recipes.php` ger JSON
