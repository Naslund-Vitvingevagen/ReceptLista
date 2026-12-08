CI/CD MED GITHUB ACTIONS + SJÄLVBYGGD RUNNER PÅ NAS:EN
=======================================================

Så sätter du upp automatisk deploy: varje push till main byggs och testas av
en GitHub Actions-workflow, och en "self-hosted runner" som kör i Container
Manager på din Synology NAS hämtar resultatet och installerar det på rätt
ställen (/volume1/webapps/receptdb och /volume1/web/ReceptDB).

Förberedelserna på NAS:en (mappar, open_basedir, rättigheter) måste redan
vara klara – se prepare_NAS_readme.txt. .env på NAS:en rörs ALDRIG av
deployen (den ligger i .gitignore och exkluderas alltid).

----------------------------------------------------------------------
1. ÖVERSIKT – FLÖDET
----------------------------------------------------------------------

  git push till main
        │
        ▼
  GitHub Actions (jobb "build", ubuntu-latest)
    ├── composer install
    ├── scripts/check-no-raw-sql.sh   (CI-spärr mot rå SQL)
    ├── phpunit mot MariaDB-tjänst (ReceptDB_test, init.test_database.sql)
    └── paketera artefakt receptlista.tar.gz (utan .git/.env/vendor)
        │  upload-artifact
        ▼
  GitHub Actions (jobb "deploy", runs-on: [self-hosted, nas])
    ├── download-artifact
    └── scripts/deploy_nas.sh  →  installerar på NAS:en
        │
        ▼
  /volume1/webapps/receptdb   ← kod (src, bootstrap.php, vendor, …)
  /volume1/web/ReceptDB         ← endast public/ (index.html, api/)

----------------------------------------------------------------------
2. SKAPA WORKFLOW-FILEN:  .github/workflows/build-deploy.yml
----------------------------------------------------------------------

Skapa mappen .github/workflows i repo:t och filen build-deploy.yml med
följande innehåll (kopiera rakt av):

  name: Bygg och deploya till NAS

  on:
    push:
      branches: [main]
    workflow_dispatch:

  jobs:
    build:
      runs-on: ubuntu-latest
      services:
        mariadb:
          image: mariadb:10.11
          env:
            MYSQL_ROOT_PASSWORD: testroot
            MYSQL_DATABASE: ReceptDB_test
          ports:
            - 3306:3306
          options: >-
            --health-cmd="healthcheck.sh --connect --innodb_initialized"
            --health-interval=10s --health-timeout=5s --health-retries=5
      steps:
        - uses: actions/checkout@v4
        - uses: shivammathur/setup-php@v2
          with:
            php-version: '8.3'
            extensions: pdo_mysql, curl, mbstring
            tools: composer
        - run: composer install --no-interaction
        - run: bash scripts/check-no-raw-sql.sh
        - name: Ladda testdatabas-schema
          run: |
            sudo apt-get update && sudo apt-get install -y mariadb-client
            mysql -h 127.0.0.1 -u root -ptestroot < database_init/init.test_database.sql
        - name: Kör tester mot ReceptDB_test
          env:
            DB_HOST: 127.0.0.1
            DB_NAME: ReceptDB_test
            DB_USER: root
            DB_PASSWORD: testroot
          run: vendor/bin/phpunit
        - name: Paketera artefakt
          run: |
            mkdir -p artifact
            tar czf artifact/receptlista.tar.gz \
              --exclude='./.git' --exclude='./.env' --exclude='./vendor' \
              --exclude='./.phpunit.cache' --exclude='./.DS_Store' \
              .
        - uses: actions/upload-artifact@v4
          with:
            name: receptlista
            path: artifact/receptlista.tar.gz

    deploy:
      needs: build
      runs-on: [self-hosted, nas]
      steps:
        - uses: actions/checkout@v4
        - uses: actions/download-artifact@v4
          with:
            name: receptlista
            path: artifact
        - name: Deploya till NAS:en
          run: bash scripts/deploy_nas.sh artifact

----------------------------------------------------------------------
3. SKAPA DEPLOY-SKRIPTET:  scripts/deploy_nas.sh
----------------------------------------------------------------------

Skapa scripts/deploy_nas.sh i repo:t (körs alltså på NAS:en av runnern):

  #!/usr/bin/env bash
  # scripts/deploy_nas.sh – installerar artefakten från GitHub Actions
  # på rätt platser på NAS:en. Körs av den självbyggda runnern.
  # .env på NAS:en rörs ALDRIG (exkluderas nedan och är skyddad mot --delete).
  set -euo pipefail

  ARTIFACT_DIR="${1:-artifact}"
  CODE_DIR=/volume1/webapps/receptdb
  WEB_DIR=/volume1/web/ReceptDB

  TMP=$(mktemp -d)
  tar xzf "$ARTIFACT_DIR"/receptlista.tar.gz -C "$TMP"

  # Kod utanför webroten (befintlig .env ligger kvar – exclude skyddar den)
  rsync -a --delete \
    --exclude='.git' --exclude='.env' --exclude='vendor' --exclude='.phpunit.cache' \
    "$TMP"/ "$CODE_DIR"/

  # Endast innehållet i public/ till webroten
  rsync -a --delete "$TMP"/public/ "$WEB_DIR"/

  # Composer-beroenden (vendor/ ingick inte i artefakten)
  cd "$CODE_DIR"
  composer install --no-dev --optimize-autoloader

  # Rättigheter (PHP kör som http)
  chown -R http:http "$CODE_DIR" "$WEB_DIR"
  chmod -R u+rwX,go+rX "$CODE_DIR" "$WEB_DIR"

  rm -rf "$TMP"
  echo "Deploy klar: $WEB_DIR och $CODE_DIR"

  chmod +x scripts/deploy_nas.sh

----------------------------------------------------------------------
4. RUNNER I CONTAINER MANAGER PÅ NAS:EN
----------------------------------------------------------------------

Skapa på NAS:en (t.ex. via SSH) mappen:

  /volume1/docker/receptlista-runner/

4a. Filen Dockerfile i den mappen (actions-runner + PHP/composer/rsync,
     så deploy-skriptet kan köras direkt i containern):

  FROM ghcr.io/actions/actions-runner:latest
  USER root
  RUN apt-get update && apt-get install -y --no-install-recommends \
      php-cli php-curl php-mbstring php-mysql php-xml composer rsync \
    && rm -rf /var/lib/apt/lists/*
  USER runner

4b. Filen docker-compose.yml i samma mapp. Hemligheterna läggs i en .env
    bredvid (ALDRIG i git – lägg till "deploy-runner/.env" i .gitignore på
    NAS:en eller håll hela mappen utanför repot):

  services:
    runner:
      build: .
      user: "0:0"                      # behövs för chown http:http vid deploy
      environment:
        REPO_URL: "https://github.com/<DITT_GITHUB_ANVANDARNAMN>/ReceptLista"
        RUNNER_NAME: "nas-receptlista"
        RUNNER_TOKEN: "${RUNNER_TOKEN}"   # från GitHub, se 4c
        RUNNER_LABELS: "nas"
        ACCESS_TOKEN: "${ACCESS_TOKEN}"   # PAT med repo-scope, se 4d
        EPHEMERAL: "true"                 # ny registrering per jobb (säkrare)
        RUNNER_WORKDIR: "/work"
      volumes:
        - /volume1/web:/volume1/web               # webrot
        - /volume1/webapps:/volume1/webapps   # kod utanför webroten
        - runner-work:/work
      restart: unless-stopped
  volumes:
    runner-work:

4c. Hämta RUNNER_TOKEN:
    GitHub -> ditt repo -> Settings -> Actions -> Runners -> "New self-hosted
    runner" -> Linux -> x64. Kopiera token från konfigurationskommandot.

4d. Skapa ACCESS_TOKEN (PAT):
    GitHub -> Settings (din profil) -> Developer settings -> Personal access
    tokens -> Fine-grained -> bara repot ReceptLista, behörighet "Contents:
    Read and write" (behövs för checkout i jobben).

4e. Lägg token i /volume1/docker/receptlista-runner/.env:

  RUNNER_TOKEN=ghh_xxxxxxxxxxxx
  ACCESS_TOKEN=github_pat_xxxxxxxxxxxx

4f. Starta i Container Manager:
    Container Manager -> Project -> Create -> välj mappen
    /volume1/docker/receptlista-runner (docker-compose.yml) -> Starta.
    Eller över SSH:
      cd /volume1/docker/receptlista-runner && sudo docker compose up -d --build

    Kontrollera att runnern syns som "Idle" under
    GitHub -> repo -> Settings -> Actions -> Runners.

----------------------------------------------------------------------
5. FÖRSTA KÖRNINGEN
----------------------------------------------------------------------

1. Committa och pusha .github/workflows/build-deploy.yml och
   scripts/deploy_nas.sh till main.
2. GitHub -> repo -> Actions: följ körningen. "build" ska bli grön
   (composer, SQL-spärr, phpunit mot ReceptDB_test, artefakt).
3. "deploy" körs på din NAS-runner och installerar filerna.
4. Verifiera på NAS:en:
     ls /volume1/web/ReceptDB/          # index.html, api/
     ls /volume1/webapps/receptdb/    # src, bootstrap.php, vendor, .env (oförändrad!)
   och öppna http://<NAS-IP>/ReceptDB/ i webbläsaren.
5. Testa AI-förslaget (URL i formuläret) – .env med MISTRAL_API_KEY ska
   fortfarande finnas kvar och fungera.

----------------------------------------------------------------------
6. SÄKERHET – VIKTIGT MED SELF-HOSTED RUNNER
----------------------------------------------------------------------

En self-hosted runner kan köra GODTYCKLIG kod från workflow-filer. Därför:
  - Ha repot PRIVAT (annars kan vem som helst pusha workflows som kör
    kod på din NAS).
  - Använd EPHEMERAL: "true" (som ovan) så registreras runnern om varje gång.
  - PAT:en ska vara fine-grained och bara ha access till detta repo.
  - .env med DB-lösenord och MISTRAL_API_KEY ligger bara på NAS:en och är
    git-ignorerad – deployen skriver aldrig över den.
  - Skydda branchen main (Settings -> Branches -> require PR eller minst
    "Require status checks" så deploy bara körs efter gröna tester).

----------------------------------------------------------------------
7. FELSÖKNING
----------------------------------------------------------------------

  Symptom                              Orsak / lösning
  -----------------------------------  -----------------------------------
  Runner syns inte som Idle            fel RUNNER_TOKEN/REPO_URL; kolla
                                       container-loggen (docker compose logs)
  build failar på phpunit              MariaDB-tjänsten inte igång än –
                                       healthcheck väntar; kör om jobbet
  deploy failar "permission denied"    runnern körs inte som root
                                       (user: "0:0" i compose)
  deploy failar "rsync not found"      bygg om bilden (docker compose up
                                       -d --build)
  .env försvann efter deploy           ska inte hända – .env är exkluderad;
                                       kontrollera att deploy_nas.sh är enligt
                                       denna manual
  Gamla filer ligger kvar i webroten   rsync --delete rensar; kontrollera
                                       att sökvägarna i skriptet är rätt
  Ändringar syns inte direkt i UI:t    PHP opcache – ladda om sidan eller
                                       starta om Web Station/PHP-FPM
  Artefakt saknas i deploy             "needs: build" måste vara grön först
