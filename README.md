# PHP + MariaDB SPA-starter (kopplad mot Synology NAS)

Databasen (MariaDB 10.11, ReceptDB) och produktionsservern (Web Station,
Apache/nginx, PHP 8.2/8.3/8.4) finns pa samma Synology-NAS. Deploy kors
via en self-hosted GitHub Actions-runner som redan finns i Container
Manager pa NAS:en - ingen SSH behovs.

## Om env-filerna (kort version)

- .env.example - en MALL, incheckad i git, inga hemligheter i den.
- .env - de RIKTIGA vardena (lösenord m.m.), STAR I .gitignore,
  ska ALDRIG committas. Skapa din egen genom att kopiera exemplet:
  cp .env.example .env - och fyll i.
- Lokalt (Docker) laser Docker in .env at dig automatiskt.
- Pa NAS:en (Apache/nginx, ingen Docker) laser koden sjalv in .env
  via bootstrap.php, med hjalp av biblioteket phpdotenv.
- I GitHub Actions finns ingen .env alls - varden kommer istallet
  fran "Secrets" (hemliga) eller "Variables" (ohemliga) som du lagger
  in i repots installningar, se langre ner.

## Kom igang lokalt (kodning + tester)

1. cp .env.example .env och fyll i DB_USER/DB_PASSWORD.
2. docker compose up -d --build
3. composer install

OBS: eftersom databasen just nu bara ska nas av kod som kor PA NAS:en
(inte fran din dator), kommer appen troligen INTE kunna ansluta till
den riktiga ReceptDB fran din lokala Docker-miljo - det ar forvantat,
inte ett fel. Lokalt anvander du framforallt testerna (nasta steg) for
att jobba med kod. Det riktiga dataflodet verifierar du genom att
deploya till NAS:en.

## Kor tester lokalt

Testerna gar mot en helt separat, tillfallig databas
(test-db-containern), aldrig mot ReceptDB:

docker compose exec web sh -c \
  "DB_HOST=test-db DB_PORT=3306 DB_NAME=ReceptDB_test DB_USER=app DB_PASSWORD=app vendor/bin/phpunit"

tests/DbTest.php har dessutom en inbyggd sparr: den vagrar kora om
DB_NAME inte innehaller ordet "test".

## Forsta gangen - satt upp NAS:en

1. SSH:a in (eller anvand DSM:s filhanterare) och skapa .env for hand
   i mappen dit koden ska deployas, EN NIVA OVANFOR public/, med de
   riktiga DB_USER/DB_PASSWORD-varmena. Workflowet ror aldrig denna fil.
2. I Web Station: skapa en virtuell vard vars DOCUMENT ROOT pekar pa
   <din-deploy-mapp>/public - INTE projektroten. Da forblir src/,
   vendor/, composer.json och .env otillgangliga fran webben.
3. I Container Manager, pa containern som kor din self-hosted runner:
   lagg till en VOLYM-mappning fran den riktiga malmappen (t.ex.
   /volume1/web/ReceptDB) till samma sokvag INUTI runner-containern.
   Utan denna mappning hamnar de kopierade filerna bara inuti
   containerns eget, isolerade filsystem - inte i den mapp Web Station
   faktiskt serverar.
4. Kontrollera att din databasanvandare tillats ansluta fran
   "localhost" (eller den host NAS:ens PHP-process anvander) - annars
   nekas anslutningen aven fran PHP som kor pa samma NAS.

## Arbetsflode

1. Skriv eller uppdatera en spec i specs/<nummer>-<namn>/spec.md.
2. Be Claude Code eller Mistral Vibe (Plan-lage) ta fram en plan.
3. Implementera, granska diffarna.
4. git checkout -b feature/<namn>, committa, pusha.
5. Oppna en PR mot main - test-jobbet kor automatiskt i GitHubs moln.
6. Vid merge till main: build-jobbet paketerar appen (fortfarande i
   GitHubs moln), sedan kor deploy-jobbet PA DIN NAS via runnern och
   kopierar filerna till ratt plats.

## Installningar i GitHub (Settings > Secrets and variables > Actions)

- Fliken "Variables" (ohemligt, bara en sokvag):
  DEPLOY_PATH - t.ex. /volume1/web/ReceptDB (samma sokvag som i
  volym-mappningen ovan, sedd INIFRAN runner-containern)
- Inga secrets behovs langre for sjalva deployen - ingen SSH-nyckel,
  inget losenord - eftersom runnern redan kor lokalt pa NAS:en.

## Valfritt - krav manuellt godkannande for deploy

Settings > Environments > skapa "production" > lagg till dig sjalv
som "required reviewer". Da pausar deploy-jobbet tills du godkanner,
aven om resten ar automatiskt.

## Om runnern saknar rsync

De flesta bas-images har rsync forinstallerat. Om deploy-steget
failar med "rsync: command not found", installera det i runner-
containerns image (t.ex. apt-get install -y rsync eller
apk add rsync beroende pa vilken basimage runnern anvander).
