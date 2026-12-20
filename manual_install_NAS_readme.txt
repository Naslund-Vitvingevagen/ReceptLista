MANUAL – Installera ReceptLista på Synology NAS
================================================

Denna manual beskriver hur du lägger upp ReceptLista på din Synology NAS
(samma layout som i specs/004-support-files/README.md). Lokalt utvecklar du
fortsatt med Docker (docker compose up -d) – denna manual gäller bara NAS:en.

----------------------------------------------------------------------
1. SÅ LIGGER DET PÅ NAS:EN (viktigt!)
----------------------------------------------------------------------

/volume1/webapps/receptdb/        kod, UTANFÖR webroten (aldrig nåbar
                                    via webbläsare)
    src/  bootstrap.php  composer.json  vendor/  .env

/volume1/web/ReceptDB/              webroten – BARA innehållet i public/
    index.html  mobil.html
    api/  (recipes.php, tags.php, suggest.php, mealplan.php,
           shoppinglist.php, receptingredienser.php)

Appen nås sedan via:  http://<NAS-IP>/ReceptDB/

API-filerna hittar själva kodmappen: de letar efter bootstrap.php i
projektroten och faller tillbaka på /volume1/webapps/receptdb.

----------------------------------------------------------------------
2. PAKET I DSM (Paketcentral)
----------------------------------------------------------------------

1. Web Station
2. PHP 8.x (välj version i Web Station)
3. MariaDB 10.11 (databasen)
4. phpMyAdmin

Aktivera SSH: Kontrollpanel -> Terminal och SNMP -> aktivera SSH.

----------------------------------------------------------------------
3. LADDA UPP FILERNA
----------------------------------------------------------------------

Från din dator (i projektmappen ReceptLista), exkludera .git, vendor/ och .env:

  # Koden utanför webroten:
  scp -r src bootstrap.php composer.json .env.example \
      admin@<NAS-IP>:/volume1/webapps/receptdb/

  # Endast innehållet i public/ till webroten:
  scp -r public/index.html public/mobil.html public/api \
      admin@<NAS-IP>:/volume1/web/ReceptDB/

(Eller ladda upp samma mappar via File Station i DSM.)

----------------------------------------------------------------------
4. RÄTTIGHETER OCH open_basedir
----------------------------------------------------------------------

Sätt rättigheter helst via DSM (ACL:er gäller före chmod – därför kan chmod
verka fungera i terminalen men ändå inte för PHP):
  Kontrollpanel -> Delad mapp -> "webapps" -> Redigera -> Behörigheter ->
  lägg till "http" med Läs/Skriv (och samma för "web" om nödvändigt).

Över SSH på NAS:en som komplement:

  sudo chown -R http:http /volume1/webapps/receptdb
  sudo chmod -R u+rwX,go+rX /volume1/webapps/receptdb

I Web Station -> PHP-profil: open_basedir måste innehålla BÅDA
  /var/services/web   (samma mapp som /volume1/web, via symlink – ta med båda)
  /volume1/web
  /volume1/webapps     (FÖRÄLDERN – peka inte på /volume1/webapps/receptdb,
                       då svarar PHP-FPM ändå "open_basedir restriction")
annars får PHP inte läsa kod och .env utanför webroten. Full rad:
  /var/services/web:/volume1/web:/volume1/webapps:/tmp
Efter att du sparat profilen: starta om PHP-paketet
  (sudo synopkg restart PHP8.4)
 så FPM tömmer sin realpath-cache.

----------------------------------------------------------------------
5. COMPOSER (skapar vendor/)
----------------------------------------------------------------------

VIKTIGT på Synology: standardkommandot "php" kan vara PHP 8.1 (systemets),
men projektet kräver PHP >= 8.2. Använd därför binären för den PHP 8.x du
installerade från Paketcentral – den heter t.ex. php82 eller php83:

  ls /usr/local/bin | grep -i php       # vilka versioner finns installerade
  /usr/local/bin/php82 -v               # ska visa 8.2.x eller högre

  cd /volume1/webapps/receptdb
  /usr/local/bin/php82 composer.phar install

Om composer saknas på NAS:en (ladda ner med rätt PHP-binär):
  /usr/local/bin/php82 -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  /usr/local/bin/php82 composer-setup.php

Kontrollera också att pdo_mysql är aktiverat för CLI (Web Station-profilen
påverkar inte alltid CLI):

  /usr/local/bin/php82 -m | grep -i pdo_mysql

Om svaret är tomt/rött, gör så här:

  # 1. Se vilken ini CLI läser och var tilläggen ligger:
  /usr/local/bin/php82 --ini
  /usr/local/bin/php82 -i | grep -E 'extension_dir|Scan this dir'

  # 2. Kontrollera att själva .so-filen finns:
  ls <extension_dir från ovan> | grep -i mysql

  # 3a. Om "Scan this dir" visar en conf.d-mapp – lägg en egen fil där:
  echo 'extension=pdo_mysql.so' | sudo tee <scan-dir>/pdo_mysql.ini

  # 3b. Annars: öppna php.ini-filen från "--ini" och lägg till raden:
  #     extension=pdo_mysql.so

  # 4. Verifiera:
  /usr/local/bin/php82 -m | grep -i pdo_mysql

----------------------------------------------------------------------
6. SKAPA .env PÅ NAS:EN (i kodmappen, ALDRIG i webroten!)
----------------------------------------------------------------------

  cd /volume1/webapps/receptdb
  cp .env.example .env
  nano .env

Fyll i:

  DB_HOST=localhost
  DB_NAME=ReceptDB
  DB_USER=app_user
  DB_PASSWORD=<lösenordet du satte i create_users.sql>
  MISTRAL_API_KEY=<din nyckel från https://console.mistral.ai/>

MISTRAL_API_KEY behövs för appens AI-funktioner: namn-/taggförslag vid
URL-inmatning (/api/suggest.php) och AI-hämtning av ingredienslistor via
receptlänken (shoppinglist.php/receptingredienser.php). Utan nyckeln svarar
/api/suggest.php med 502 "MISTRAL_API_KEY saknas i .env" och formuläret visar
"Kunde inte hämta förslag"; ingredienshämtningen visar i stället ett
felmeddelande i ingredienslistan.

----------------------------------------------------------------------
7. DATABASEN (phpMyAdmin: http://<NAS-IP>/phpMyAdmin)
----------------------------------------------------------------------

1. Kör database_init/init_database.sql   (skapar ReceptDB + tabeller)
2. Redigera database_init/create_users.sql och byt platshållarlösenorden
   (BytMig#Admin2024 / BytMig#App2024) mot riktiga starka lösenord, kör sedan
   scriptet. Synologys validate_password STRONG kräver minst 10 tecken,
   versal + gemen, siffra och specialtecken.
3. Valfritt: kör database_init/import_recept_vi_gillar.sql (62 recept från wikin)
4. database_init/init.test_database.sql behövs bara om du ska köra tester
   på NAS:en (testerna vägrar köra mot en databas utan "test" i namnet).

----------------------------------------------------------------------
8. TESTA
----------------------------------------------------------------------

1. http://<NAS-IP>/ReceptDB/            -> startsidan ska synas
2. http://<NAS-IP>/ReceptDB/api/recipes.php  -> JSON med recept
3. Fyll i en URL i formuläret            -> namn + taggar föreslås automatiskt
4. Skriv en fritext i URL-fältet (t.ex. "Kokboken s. 45") -> sparas utan fel,
   visas som hänvisning bredvid namnet i listan

----------------------------------------------------------------------
9. VID SENARE UPPDATERINGAR
----------------------------------------------------------------------

Ladda bara upp de filer som ändrats:
  public/index.html, public/mobil.html, public/api/*  -> /volume1/web/ReceptDB/
  src/, bootstrap.php osv.         -> /volume1/webapps/receptdb/
Kör "composer install" igen bara om composer.json ändrats.
Ändra aldrig något i databasen ReceptDB direkt annat än via appen.

----------------------------------------------------------------------
10. VANLIGA FEL
----------------------------------------------------------------------

  Symptom                          Orsak / lösning
  -------------------------------  -----------------------------------------
  Class "App\Db" not found         kör "composer install" i kodmappen
  Access denied for user           fel lösenord i .env, eller kör create_users.sql
  Tomt JSON-svar från api          kör init_database.sql i phpMyAdmin
  Tom/vit startsida                public/ inte upladdad till /volume1/web/ReceptDB/
  open_basedir restriction även     peka open_basedir på FÖRÄLDERN /volume1/webapps
  när sökvägen står med i listan   (inte /volume1/webapps/receptdb) och starta om
                                   PHP-paketet (sudo synopkg restart PHP8.4);
                                   sätt även behörighet för "http" via DSM ACL
                                   (Kontrollpanel -> Delad mapp -> Behörigheter)
  "Kunde inte hämta förslag"       MISTRAL_API_KEY saknas/tom i .env
  Test vägrar köra                 DB_NAME måste innehålla "test" (ReceptDB_test)
  HTTP 500 från api/*.php          oftast DB-anslutning. På denna NAS gäller
                                   DB_HOST=localhost (unix-socket; 127.0.0.1
                                   fungerar INTE här om MariaDB bara lyssnar på
                                   socketen). Kolla också att .env ägs av
                                   http:http (chmod 640) och att lösenordet
                                   stämmer med create_users.sql; se PHP-felloggen
                                   för exakt fel

----------------------------------------------------------------------
11. DEBUGGA MED EN TILLFÄLLIG debug.php (ta bort den när allt fungerar!)
----------------------------------------------------------------------

Skapa en temporär felsökningssida på NAS:en över SSH (lägg INTE till den i
git – scripts/check-no-raw-sql.sh skulle stoppa CI):

  sudo tee /volume1/web/ReceptDB/api/debug.php <<'PHPEOF'
  <?php
  ini_set('display_errors', '1');
  error_reporting(E_ALL);
  header('Content-Type: text/plain; charset=utf-8');
  echo "PHP " . PHP_VERSION . "\n";
  echo "open_basedir: " . ini_get('open_basedir') . "\n";
  $appRoot = dirname(__DIR__, 2);
  if (!file_exists($appRoot . '/bootstrap.php')) {
      $appRoot = '/volume1/webapps/receptdb';
      echo "bootstrap hittades inte i webroten -> fallback: $appRoot\n";
  }
  echo "appRoot: $appRoot\n";
  echo "bootstrap.php finns: " . (file_exists($appRoot . '/bootstrap.php') ? 'JA' : 'NEJ') . "\n";
  echo "vendor/autoload.php finns: " . (file_exists($appRoot . '/vendor/autoload.php') ? 'JA' : 'NEJ (kör composer install)') . "\n";
  echo ".env finns: " . (file_exists($appRoot . '/.env') ? 'JA' : 'NEJ') . "\n";
  echo ".env läsbar: " . (is_readable($appRoot . '/.env') ? 'JA' : 'NEJ (chown http:http + chmod 640)') . "\n";
  require $appRoot . '/bootstrap.php';
  $mask = fn($k) => env($k) === '' || env($k) === null ? '(tom)' : '***';
  echo "env: DB_HOST=" . env('DB_HOST') . " DB_NAME=" . env('DB_NAME') . " DB_USER=" . env('DB_USER')
     . " DB_PASSWORD=" . $mask('DB_PASSWORD') . " MISTRAL_API_KEY=" . $mask('MISTRAL_API_KEY') . "\n";
  try {
      App\Db::query('SELECT 1 AS ok')->fetch();
      echo "DB-anslutning: OK\n";
      $n = App\Db::query('SELECT COUNT(*) AS c FROM recept')->fetch();
      echo "antal rader i recept: " . $n['c'] . "\n";
  } catch (Throwable $e) {
      echo "DB FEL: " . $e->getMessage() . "\n";
  }
  PHPEOF
  sudo chown http:http /volume1/web/ReceptDB/api/debug.php

Öppna sedan i webbläsaren:

  http://<NAS-IP>/ReceptDB/api/debug.php

Varje rad säger JA/NEJ eller visar exakt felmeddelande – t.ex. "DB FEL:
SQLSTATE[HY000] [2002] ..." eller ".env läsbar: NEJ". Ta bort filen när du
är klar:

  sudo rm /volume1/web/ReceptDB/api/debug.php

Fler detaljer finns i specs/004-support-files/README.md.
