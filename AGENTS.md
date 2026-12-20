# Projektkonventioner


Kom ihåg, viktigt, att detta är en enkel uppsättning, både test och produktion kommer att köra i webstations webserver på samma synology nas. Det finns alltså inte distinkta test/produktions NAS. Men vill likväl kunna testa mot en testdatabas för att undvika att produktionsdatabasens integritet skadads.

All kod och alla designbeslut ska noga dokumenteras antingen direkt i koden eller i readme filer. koden ska dokumenteras i koden, olika designbeslut eller instruktioner hur man använder filer, exekverar nödvändiga kommmandon för att det ska fungera osv i readmefiler. Tänk på att den som använder detta inte är expert på kodning så skriv instruktioner som att de riktar sig till en nybörjare.

Stack: PHP 8.4 lokalt (8.2/8.3/8.4 tillgangligt pa produktions-NAS:en),
inget ramverk, PSR-4-autoload via Composer. MariaDB 10.11 (kors pa en
Synology NAS, inte lokalt). Vanilla JS SPA i public/ - hela frontend ar en single page application:
en enda index.html, all uppdatering av innehall sker via fetch + DOM
utan sidomladdning.

Responsiv design: alla sidor ska vara responsiva och renderas snyggt i
webblasare pa olika enheter (mobil, surfplatta, desktop). Anvand alltid
<meta name="viewport" content="width=device-width, initial-scale=1"> och
media queries (@media) for brytpunkter.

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

CI/CD (se github_actions_NAS_runner_readme.txt for full manual):
- Pipeline: .github/workflows/build-deploy.yml - build (composer, SQL-sparr,
  phpunit mot ReceptDB_test) -> security-gate -> deploy pa NAS-runner.
- Deploy stoppas automatiskt om scripts/check-security-gate.sh hittar
  oaccepterade sarbarheter (Dependabot, CodeQL, secret scanning, composer
  audit). Acceptera medvetna risker via dismiss i GitHub UI eller
  .github/accepted-vulnerabilities.json - lagg ALDRIG till en post utan
  "reason".
- Repot ar PUBLIKT (krav for gratis CodeQL/secret scanning). Workflow-filen
  fa ALDRIG triggas av pull_request - deploy-jobbet kor kod pa NAS:en.
- Runner-containern byggs fran deploy-runner/ och kor i Container Manager
  pa NAS:en. deploy-runner/.env (med ACCESS_TOKEN) far ALDRIG committas.
