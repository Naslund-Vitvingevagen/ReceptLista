# Projektkonventioner

Stack: PHP 8.3 lokalt (8.2/8.3/8.4 tillgangligt pa produktions-NAS:en),
inget ramverk, PSR-4-autoload via Composer. MariaDB 10.11 (kors pa en
Synology NAS, inte lokalt). Vanilla JS SPA i public/.

Databas: Anvand ALLTID App\Db::query() med platshallare (?). Skriv
aldrig strang-konkatenerad SQL eller anropa PDO/mysqli direkt utanfor
src/Db.php - CI stoppar PR:ar som bryter mot detta
(scripts/check-no-raw-sql.sh).

Miljovariabler: lasta via env() (src/functions.php) - fungerar bade
med Dockers env_file och med .env inlast av bootstrap.php pa NAS:en.
Anvand aldrig getenv() direkt pa nya stallen.

KRITISKT: den riktiga databasen ReceptDB innehaller anvandarens
verkliga recept. Tester (tests/*.php) far ALDRIG kora mot nagot annat
an en databas vars namn innehaller "test" - se sakerhetssparren i
tests/DbTest.php och kopiera samma monster i nya testfiler.

API: JSON-svar fran filer i public/api/, en fil per resurs.

Kor tester lokalt (mot separat testdatabas, inte ReceptDB):
docker compose exec web sh -c "DB_HOST=test-db DB_NAME=ReceptDB_test DB_USER=app DB_PASSWORD=app vendor/bin/phpunit"
