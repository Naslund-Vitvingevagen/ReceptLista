CI/CD MED GITHUB ACTIONS, SÄKERHETSGRIND OCH RUNNER PÅ NAS:EN
==============================================================

Denna manual beskriver det som faktiskt finns i repot (alla filer som
nämns här är skapade och committade):

  .github/workflows/build-deploy.yml   huvudpipeline: build -> grind -> deploy
  .github/workflows/codeql.yml         CodeQL-kodanalys (JavaScript-delen)
  .github/dependabot.yml               Dependabot för composer + Actions
  .github/accepted-vulnerabilities.json allowlista över accepterade risker
  sonar-project.properties             SonarQube Cloud-konfiguration
  scripts/check-security-gate.sh       säkerhetsgrinden (stoppar deploy)
  scripts/deploy_nas.sh                installerar artefakten på NAS:en
  deploy-runner/                       runner-containern för Container Manager

FLÖDET vid varje push till main:

  git push till main
        │
        ▼
  job "build" (GitHubs servrar)
    ├── composer install
    ├── scripts/check-no-raw-sql.sh   (CI-spärr mot rå SQL)
    ├── phpunit mot MariaDB-tjänst (ReceptDB_test – ALDRIG ReceptDB)
    ├── SonarQube Cloud-analys (PHP + JS, kräver SONAR_TOKEN)
    └── paketera artefakt receptlista.tar.gz (utan .git/.env/vendor)
        │
        ▼
  job "security-gate" (GitHubs servrar)
    ├── Dependabot-alerts (öppna)
    ├── Code scanning-alerts / CodeQL (öppna)
    ├── Secret scanning-alerts (öppna)
    └── composer audit (kända sårbarheter i composer.lock)
        │  STOPPAR ALLT om något oaccepterat fynd finns
        ▼
  job "deploy" (DIN NAS-runner, label "nas")
    └── scripts/deploy_nas.sh
          │
          ▼
        /volume1/webapps/receptdb   ← kod (src, bootstrap.php, vendor, …)
        /volume1/web/ReceptDB       ← endast public/ (index.html, api/)

Deploy körs alltså BARA om bygget är grönt OCH säkerhetsgrinden är grön.

----------------------------------------------------------------------
1. SÄKERHETSSKANNING – VAD SOM ÄR GRATIS OCH VARFÖR REPOT ÄR PUBLIKT
----------------------------------------------------------------------

GitHub:s gratisnivå beror på om repot är publikt eller privat:

  Funktion                Publik repo   Privat repo
  ----------------------  ------------  ----------------------------
  Dependabot-alerts       Gratis        Gratis
  Dependabot-uppdateringar Gratis       Gratis
  CodeQL (code scanning)  Gratis        Kräver betald Advanced Security
  Secret scanning         Gratis        Kräver betald Advanced Security

Ditt repo är PUBLIKT (verifierat via GitHub API) – alltså gäller gratis-
nivån redan i dag. Konsekvenser att känna till:

  - All kod och hela git-historiken är synlig för alla. Historiken är
    kontrollerad: .env har ALDRIG committats och inga riktiga lösenord eller
    API-nycklar finns i historiken (verifierat – sökning efter
    MISTRAL_API_KEY/lösenord gav bara platshållartexter i dokumentation).
  - CodeQL analyserar INTE PHP (CodeQL saknar PHP-stöd). Den skannar
    JavaScript-delen i public/. PHP-sidan täcks av SonarQube Cloud
    (se nedan), composer audit, SQL-spärren och granskning via
    pull requests.
  - Publik repo + self-hosted runner är en kombination GitHub avråder ifrån.
    Mitigeringarna finns i avsnitt 6 – läs det noga.

AKTIVERA DET SOM INTE AKTIVERAS AV FILERNA (görs i GitHub:s webbgränssnitt):

  1. Secret scanning + Push protection:
       Repo -> Settings -> Code security and analysis
       -> aktivera "Secret scanning" och "Push protection" (gratis för
       publika repon). Push protection stoppar dig från att råka pusha en
       hemlighet – mycket användbart.
  2. Dependabot alerts och security updates:
       Samma sida -> aktivera "Dependabot alerts" och
       "Dependabot security updates". Versionsuppdateringar styrs av
       .github/dependabot.yml som redan finns.
  3. Branch protection för main (VIKTIGT, se avsnitt 6):
       Repo -> Settings -> Branches -> Add rule för "main":
       - Require a pull request before merging
       - Require status checks to pass before merging
         (välj "build" och "security-gate")

SONARQUBE CLOUD – PHP- OCH JS-ANALYS (tillagt 2026-12):

  build-jobbet skickar varje push till main till SonarQube Cloud via
  den officiella aktionen SonarQube-Scan-Action (SonarSource/
  sonarqube-scan-action@v9). Inställningarna ligger i
  sonar-project.properties i repo-roten: projectKey, organization och
  vilka mappar som analyseras (src, public – tester i tests).
  Gratis nivå för publika repon, obegränsad analys.

  Resultatet syns på https://sonarcloud.io (projektet ReceptLista):
  buggar, sårbarheter, code smells och kvalitetsgate. Scan-steget
  stoppar INTE deployen vid utslag – det är medvetet i början så vi
  ser resultaten några varv först. Vill du göra det till en spärr
  senare: lägg ett extra steg som hämtar kvalitetsgate-status via
  SonarQube:s API, samma mönster som scripts/check-security-gate.sh.

  KRÄVER hemligheten SONAR_TOKEN (ska redan finnas):
    Repo -> Settings -> Secrets and variables -> Actions ->
    New repository secret -> Name: SONAR_TOKEN.
    Token skapas på sonarcloud.io -> din avatar -> My account ->
    Access Tokens -> Generate Tokens (välj utgångsdatum, max 1 år).
  VIKTIGT: token har ett UTGÅNGSDATUM. När den går ut fallerar
  build-jobbet och deployen stoppas – lägg en kalenderpåminnelse och
  förnya token + uppdatera hemligheten i god tid. Token utan
  utgångsdatum raderas efter 60 dagars inaktivitet.

  SonarQube öppnar också code scanning-alerts direkt i GitHub (repo ->
  Security -> Code scanning) för fynd i koden. De fångas upp av
  säkerhetsgrinden precis som CodeQL:s alerts. Första scannen (2026-12)
  gav 13 alerts: elva åtgärdades i koden (bl.a. SSRF-skydd som validerar
  varje redirect-hopp i ReceptIngredienser.php/suggest.php, HTTPS-spärr
  på curl i entrypoint.sh, actions pinnade till commit-SHA, kryptografisk
  slumpgenerator i mobil.html, explicit COPY i root-Dockerfilen) och tre
  accepterades i .github/accepted-vulnerabilities.json (#2 dynamisk SQL
  som byggs av whitelistade delar – falskt positivt, #13 root i
  Dockerfile – medvetet designval, #14 SSRF där validering finns per
  request-hopp men Sonars statiska analys inte kan följa egna
  valideringsfunktioner; se posternas reason-fält).

  FÖR KOMPLETT DOKUMENTATION av hela SonarQube-uppsättningen (setup
  steg för steg, token-hantering, status-synk med GitHub, felsökning
  och historik över första scannens fynd): se sonarqube_readme.txt
  i repo-roten.

----------------------------------------------------------------------
2. SÄKERHETSGRINDEN – SÅ FUNGERAR "ACCEPTERAT"
----------------------------------------------------------------------

Grinden (scripts/check-security-gate.sh) hämtar ÖPPNA alerts via GitHub:s
API och kör composer audit. Allt som är öppet och INTE accepterat stoppar
deployen. Två sätt att acceptera (använd båda vid behov):

  A. Avfärda i GitHub:s UI (dismiss):
       Repo -> Security -> t.ex. Dependabot -> klicka på alerten ->
       "Dismiss" -> välj orsak ("Accepted risk" / "False positive").
     Avfärdade alerts räknas inte som öppna och stoppar alltså inte.

  B. Allowlist-filen .github/accepted-vulnerabilities.json:
     Lägg till en post, commita (gärna via pull request så acceptansen
     granskas). Exempel:

       {
         "accepted": [
           { "type": "dependabot", "number": 7,
             "reason": "Dev-beroende som aldrig körs i produktion",
             "accepted_by": "andreas", "date": "2025-01-31" },
           { "type": "composer", "advisory": "GHSA-xxxx-xxxx-xxxx",
             "reason": "Sårbarheten sitter i testkod som inte nås",
             "accepted_by": "andreas", "date": "2025-01-31" }
         ]
       }

     - "type" för GitHub-alerts: "dependabot", "code-scanning" eller
       "secret-scanning". "number" är alertens nummer (sista siffran i
       URL:en på GitHub, t.ex. .../security/dependabot/7).
     - För composer audit: "type": "composer" och "advisory" = ett av
       id:na (GHSA-/CVE-/PKSA-). Ett råd kan ha flera id:n – det räcker
       att acceptera ETT av dem.
     - Filen innehåller utförliga instruktioner i sitt _comment-fält.

Grinden fallerar SÄKERT (fail closed): om GitHub API svarar 403/404
(t.ex. för att secret scanning inte aktiverats) stoppas deployen med en
förklarande text.

VIKTIGT – GITHUB_TOKEN RÄCKER INTE FÖR ALLA API:er: endpoints för
Dependabot-alerts och Secret scanning-alerts avvisar GITHUB_TOKEN med
"Resource not accessible by integration" (403), även med security-events:
read. Därför behöver du en fine-grained PAT som hemlighet:

  1. GitHub -> din profil -> Settings -> Developer settings ->
     Personal access tokens -> Fine-grained tokens -> Generate new token
  2. Repository access: Only select repositories -> ReceptLista
  3. Permissions -> Repository permissions, sätt dessa tre till Read:
       - Dependabot alerts
       - Secret scanning alerts
       - Code scanning alerts
     (Inga andra behörigheter. Contents behövs INTE – koden hämtas av
     checkout-steget med GITHUB_TOKEN.)
  4. Generate token, kopiera den (github_pat_...)
  5. Repo -> Settings -> Secrets and variables -> Actions ->
     New repository secret -> Name: GH_PAT -> klistra in token -> Save

Grinden använder automatiskt GH_PAT när den finns, annars GITHUB_TOKEN.
Utan GH_PAT stoppar grinden deployen med 403 tills token är på plats.

----------------------------------------------------------------------
3. WORKFLOW-FILEN build-deploy.yml – JOBBEN
----------------------------------------------------------------------

  build:          Ubuntu + MariaDB 10.11-tjänst. Composer, SQL-spärr,
                  phpunit mot ReceptDB_test (init.test_database.sql),
                  SonarQube Cloud-analys (kräver SONAR_TOKEN-hemligheten),
                  paketering. Artefakten sparas 7 dagar.
  security-gate:  Kör scripts/check-security-gate.sh. Behöver
                  security-events: read på GITHUB_TOKEN (sätts i filen).
  deploy:         Körs på [self-hosted, nas]. Har en extra if-spärr så att
                  den ALDRIG körs för pull_request, även om någon lägger
                  till fler triggers i framtiden. concurrency: nas-deploy
                  ser till att två deployer aldrig kör samtidigt.

----------------------------------------------------------------------
4. DEPLOY-SKRIPTET scripts/deploy_nas.sh
----------------------------------------------------------------------

Körs av runnern på NAS:en. Packar upp artefakten och rsync:ar:

  - allt utom public/  -> /volume1/webapps/receptdb  (kod utanför webroten)
  - endast public/     -> /volume1/web/ReceptDB      (webroten)

Sedan composer install --no-dev. Rättigheter: runnern kör som http-användaren
(samma uid som "id http" visar – på DIN NAS 1023, sätts via HTTP_UID/HTTP_GID
i deploy-runner/.env), så filerna den skriver ägs direkt av http och chown
behövs inte. Skriptet chown:ar bara om det mot förmodan kör som root.

SKYDD SOM ÄR INBYGGDA:
  - .env exkluderas alltid (skrivs aldrig över, raderas aldrig av --delete)
  - vendor/ exkluderas från rsync (byggs om av composer i stället)
  - Skriptet vägrar köra om kodmappen eller webroten saknas
  - Databasen ReceptDB rörs INTE – migreringar körs manuellt via
    phpMyAdmin (se database_init/readme.txt)

----------------------------------------------------------------------
5. RUNNER I CONTAINER MANAGER PÅ NAS:EN (steg för steg)
----------------------------------------------------------------------

För en MYCKET detaljerad, granulär guide med exakta klick och
kontrollpunkter för varje steg: se nas_runner_steg_for_steg.txt.
Kortversionen följer nedan.

Förberedelserna (mappar, open_basedir, rättigheter) måste redan vara klara
– se prepare_NAS_readme.txt. Appen ska alltså redan fungera manuellt
installerad innan du sätter upp automatisk deploy.

  1. Skapa mappen på NAS:en (via SSH eller File Station):
       /volume1/docker/receptlista-runner/

  2. Kopiera INNEHÅLLET i repots deploy-runner/ dit:
       Dockerfile, entrypoint.sh, docker-compose.yml, .env.example
     (Enklast: ladda ner repot som zip på din dator, packa upp, kopiera
     mappen via File Station. Eller scp:)
       scp -r deploy-runner admin@<NAS-IP>:/volume1/docker/receptlista-runner/

  3. Skapa en fine-grained PAT (Access token) på GitHub:
       Profil -> Settings -> Developer settings -> Personal access tokens
       -> Fine-grained tokens -> Generate new token
       - Repository access: Only select repositories -> ReceptLista
       - Permissions -> Repository permissions -> Administration:
         Read and write  (krävs för att hämta registreringstokens)
       - INGA andra behörigheter.
     Kopiera token (börjar på github_pat_...).

  4. Skapa filen .env i /volume1/docker/receptlista-runner/ (kopiera
     .env.example och fyll i):
       REPO_URL=https://github.com/Naslund-Vitvingevagen/ReceptLista
       ACCESS_TOKEN=github_pat_din_token_har
       RUNNER_NAME=nas-receptlista
       RUNNER_LABELS=nas
       EPHEMERAL=true
       HTTP_UID=1023        # kolla med: ssh admin@NAS "id http" (din NAS: 1023)
       HTTP_GID=1023        # kontrollera att gid stämmer med utskriften
     .env får ALDRIG committas – den är git-ignorerad.

  5. Starta i Container Manager:
       Container Manager -> Project -> Create
       -> välj mappen /volume1/docker/receptlista-runner
       -> Next -> Start (bygger imagen första gången, tar några minuter)
     Eller via SSH:
       cd /volume1/docker/receptlista-runner && sudo docker compose up -d --build

  6. Verifiera:
       - Container Manager -> Container -> receptlista-runner ska vara "Running"
       - GitHub -> repo -> Settings -> Actions -> Runners:
         "nas-receptlista" ska synas som Idle
       - Loggar vid problem: docker compose logs -f (i projektmappen)

SÅ FUNGERAR RUNNER-CONTAINERN (deploy-runner/):
  - Dockerfile: Ubuntu 24.04 + PHP 8.3 + Composer + rsync + jq. Runner
    laddas ner vid containerstart (alltid senaste versionen, både x64 och
    arm64 – fungerar oavsett NAS-modell).
  - entrypoint.sh: hämtar en FÄRSK registreringstoken via GitHub API med
    din PAT (token från GitHub:s UI gäller bara 1 timme – därför används
    PAT i stället), registrerar runnern som EPHEMERAL (tillfällig
    registrering som tas bort efter varje jobb – säkrare) och loopar.
  - Containern startar som root ENDAST för setup (entrypoint:ens fas 1:
    skapa användare med NAS:ens http-uid, ladda ner runner). Därefter
    droppas privilegierna med gosu – runner + all jobbkod kör som
    HTTP_UID (på DIN NAS: 1023, se .env), aldrig som root. Filer som
    skrivs till NAS:en ägs därför direkt av http – ingen chown behövs
    (deploy-skriptet chown:ar bara om det faktiskt kör som root).

----------------------------------------------------------------------
6. SÄKERHET – PUBLIK REPO + RUNNER PÅ DIN NAS (LÄS NOGA)
----------------------------------------------------------------------

En self-hosted runner kör godtycklig kod från workflow-filer. Med ett
PUBLIKT repo måste du därför hålla tungan rätt i mun:

  - Workflow-filen triggas BARA av push till main och manuell körning –
    aldrig pull_request. Deploy-jobbet har dessutom en extra if-spärr.
    Ändra INTE detta.
  - Branch protection på main (avsnitt 1, punkt 3): kräv pull request +
    gröna status checks. Då kan ingen (heller du själv av misstag) pusha
    workflow-ändringar direkt till main.
  - Ge INGEN annan write-access till repot. Publika repon kan få pull
    requests från vem som helst – GitHub kräver manuellt godkännande innan
    fork-PR:ars workflows får köra på self-hosted runners, men lita inte
    blint på det: klicka ALDRIG "Approve and run" för en okänd persons PR.
  - PAT:en i deploy-runner/.env har bara Administration-behörighet på
    detta repo – inget annat. Den ligger bara på NAS:en.
  - .env med DB-lösenord och MISTRAL_API_KEY ligger bara på NAS:en och
    rörs aldrig av deployen.
  - EPHEMERAL=true: runnern registreras om för varje jobb, så inga
    filer eller hemligheter ligger kvar mellan jobb.

----------------------------------------------------------------------
7. FÖRSTA KÖRNINGEN
----------------------------------------------------------------------

  1. Repot är redan publikt. Aktivera secret scanning, push protection och
     Dependabot enligt avsnitt 1 (repo -> Settings -> Code security).
  2. Committa och pusha allt till main (via pull request om branch
     protection redan är på).
  3. GitHub -> repo -> Actions: följ körningen.
     - "build" ska bli grön.
     - "security-gate" ska bli grön (är den röd: läs loggen – den säger
       exakt vilken alert som stoppar och hur du accepterar/åtgärdar).
     - "deploy" körs på din NAS-runner.
       Första gången CodeQL körts kan codeql.yml-workflow:n behöva en
       körning innan code-scanning-alerts finns – grinden hanterar
       "inga alerts" som grönt.
  4. Verifiera på NAS:en:
       ls /volume1/web/ReceptDB/          # index.html, api/
       ls /volume1/webapps/receptdb/      # src, bootstrap.php, vendor, .env
     och öppna http://<NAS-IP>/ReceptDB/ i webbläsaren.
  5. Om ändringar inte syns direkt: starta om PHP-paketet
     (sudo synopkg restart PHP8.4) – opcache/realpath-cache.

----------------------------------------------------------------------
8. FELSÖKNING
----------------------------------------------------------------------

  Symptom                            Orsak / lösning
  ---------------------------------  ----------------------------------------
  build fallerar: "ERROR 2026 (HY000): TLS/SSL error: SSL is required..."     GitHubs nyare runners installerar MariaDB 11.8-klient som kräver TLS,
                                     medan testcontainern har TLS avstängt.
                                     Åtgärdat i workflow-filen med --skip-ssl
                                     (verifierat lokalt). Push:a bara igen.
  SonarQube-steget fallerar          SONAR_TOKEN saknas eller har gått ut –
                                     skapa ny token på sonarcloud.io (My
                                     account -> Access Tokens) och uppdatera
                                     hemligheten SONAR_TOKEN på GitHub.
                                     Kontrollera också att projectKey och
                                     organization i sonar-project.properties
                                     stämmer med projektet på sonarcloud.io
  CodeQL fallerar: "advanced configurations cannot be processed when the      Både GitHubs "Default setup" och vår egen workflow är aktiva – det
  default setup is enabled"           tillåter GitHub inte. Stäng AV Default
                                     setup: repo -> Settings -> Code security
                                     and analysis -> Code scanning -> Default
                                     setup -> Disable. Behåll vår workflow.
  CodeQL fallerar på Dependabots PR:ar Dependabots token är skrivskyddad.
                                     Workflow-filen hoppar nu över
                                     dependabot[bot]-PR:ar automatiskt.
  security-gate: "composer.lock saknas" composer.lock ska ALLTID vara committad
                                     (den genererades och committades 2026-12).
                                     Utan den kan composer audit inte köras,
                                     och grinden stoppar medvetet deployen.
  security-gate: "HTTP 403 Resource not accessible by integration" GITHUB_TOKEN räcker inte för Dependabot-/
                                     Secret scanning-API:erna. Skapa GH_PAT
                                     enligt avsnitt 2 ovan.
  security-gate röd "HTTP 403"       Funktionen inte aktiverad i Settings
                                     (avsnitt 1) eller GITHUB_TOKEN räcker
                                     inte – sätt hemligheten GH_PAT
  security-gate röd med alert-list  Åtgärda, dismiss:a i UI, eller lägg till
                                     i accepted-vulnerabilities.json (avsn 2)
  deploy når aldrig NAS:en           security-gate eller build inte grön –
                                     deploy körs bara efter båda
  Runner syns inte som Idle          Fel REPO_URL/ACCESS_TOKEN; kolla
                                     docker compose logs. PAT:en behöver
                                     Administration: read/write på repot
  deploy failar "permission denied"  HTTP_UID/HTTP_GID matchar inte
                                     "id http" på NAS:en (på DIN NAS är
                                     uid 1023 – sätt dem i .env), eller
                                     målkatalogerna ägs inte av http
  deploy failar "rsync not found"    Imagen är gammal – bygg om:
                                     docker compose up -d --build
  .env försvann efter deploy          Ska inte hända – .env är exkluderad;
                                     kontrollera deploy_nas.sh
  Ändringar syns inte i UI:t         PHP opcache – starta om PHP-paketet
  CodeQL hittar inget att analysera  Normalt: repot har ingen .js-fil,
                                     koden ligger inline i index.html.
                                     CodeQL analyserar inline-script i
                                     HTML från och med senare versioner –
                                     om inget hittas är PHP-delen ändå
                                     täckt av composer audit + SQL-spärren
