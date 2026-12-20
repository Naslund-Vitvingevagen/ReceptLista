SONARQUBE CLOUD – KOMPLETT DOKUMENTATION FÖR RECEPTLISTA
=========================================================

Denna fil beskriver HELA SonarQube-uppsättningen i repot: vad den gör,
hur den hänger ihop med CI/CD-pipelinen och säkerhetsgrinden, hur man
sätter upp den från noll, och hur man felsöker. Skapad 2026-12-20 efter
att uppsättningen driftsatts och första scannens fynd hanterats.

Övriga readme-filer som hänger ihop med detta:
  github_actions_NAS_runner_readme.txt  hela CI/CD-flödet och grinden
  nas_runner_steg_for_steg.txt          runner-containern på NAS:en

INNEHÅLL
  1. Vad SonarQube Cloud gör här (och varför)
  2. Så hänger allt ihop (flöde)
  3. Komponenter – filer och inställningar
  4. Setup steg för steg (om man börjar om från noll)
  5. Token-hantering (VIKTIGT – utgångsdatum)
  6. Var resultaten syns + vad etiketterna betyder
  7. Samspelet med säkerhetsgrinden och allowlistan
  8. Historik: första scannens fynd och hur de hanterades
  9. Felsökning
 10. Underhåll och gott att veta


----------------------------------------------------------------------
1. VAD SONARQUBE CLOUD GÖR HÄR (OCH VARFÖR)
----------------------------------------------------------------------

SonarQube Cloud (sonarcloud.io) är en statisk kodanalys som körs i
build-jobbet vid VARJE push till main. Den analyserar PHP-koden i src/
och public/api/ samt JavaScript i public/ och skickar resultatet till
ett projekt på sonarcloud.io.

VARFÖR behövs den när GitHub redan har CodeQL?
  - CodeQL stödjer INTE PHP. Den analyserar bara JavaScript-delen.
  - SonarQube analyserar PHP (och JS, Docker, shell, workflow-filer).
    PHP-sidan – som är huvuddelen av denna app – täcks alltså av
    SonarQube, inte av CodeQL.
  - SonarQube hittar också saker CodeQL missar, t.ex. SSRF-mönster
    (server-side requests), SQL-injektionsmönster och Docker-fel.

KOSTNAD: gratisnivån för PUBLIKA repon inkluderar obegränsad analys.
Repot är publikt (ett medvetet val, se github_actions_NAS_runner_
readme.txt avsnitt 1) – därför kostar detta ingenting.

VAR körs det? Helt i GitHubs moln (ubuntu-latest i build-jobbet).
NAS:en och runner-containern är INTE inblandade i scanningen.


----------------------------------------------------------------------
2. SÅ HÄNGER ALLT IHOP (FLÖDE)
----------------------------------------------------------------------

git push till main
  │
  ▼
build-jobbet (GitHubs servrar)
  ├── composer install, SQL-spärr, phpunit mot ReceptDB_test
  ├── SonarQube-scan (steget "SonarQube Cloud-analys")
  │     ├── läser sonar-project.properties i repo-roten
  │     ├── skickar analysresultat till sonarcloud.io
  │     │     └── syns på projekt-sidan (buggar, sårbarheter, code smells)
  │     └── säkerhetsfynd öppnas som CODE SCANNING-ALERTS i GitHub
  │           (repo -> Security -> Code scanning)
  │
  ▼
security-gate (scripts/check-security-gate.sh)
  ├── hämtar ÖPPNA code-scanning-alerts via GitHub:s API
  ├── alert vars NUMMER finns i .github/accepted-vulnerabilities.json
  │     → loggar "ACCEPTERAD" och kör vidare
  └── alert som INTE finns där → STOPP, deploy körs INTE
  │
  ▼
deploy-jobbet (NAS-runner) – körs bara om build OCH gate är gröna

VIKTIGT: SonarQube-steget i sig stoppar INTE deployen vid
kvalitetsgate-utslag (buggar/code smells). Det är ett medvetet val –
resultaten granskas på sonarcloud.io. Det som stoppar deploy är
säkerhetsgrinden, som läser de code scanning-alerts SonarQube öppnat.


----------------------------------------------------------------------
3. KOMPONENTER – FILER OCH INSTÄLLNINGAR
----------------------------------------------------------------------

sonar-project.properties (repo-roten)
  Inställningsfilen som scan-aktionen läser. Innehåller:
    sonar.projectKey=Naslund-Vitwingevagen_ReceptLista
    sonar.organization=naslund-vitwingevagen
    sonar.sources=src,public      (koden som analyseras)
    sonar.tests=tests             (testkod, analyseras separat)
    sonar.sourceEncoding=UTF-8
  - projectKey syns i projektets URL på sonarcloud.io
    (.../project/overview?id=Naslund-Vitwingevagen_ReceptLista) och under
    projektets Administration -> General.
  - organization syns under Administration -> General.
  - SKIFTÄLGET SPELAR ROLL – skriv exakt som det står på sonarcloud.io.
  - vendor/ analyseras inte (ligger utanför sources).

.github/workflows/build-deploy.yml – scan-steget i build-jobbet
  - name: SonarQube Cloud-analys (PHP + JavaScript)
  - uses: SonarSource/sonarqube-scan-action@df8fcbf... # v9
    Actions är PINNADE TILL COMMIT-SHA (inte bara tagg) så att en
    komprometterad tagg inte kan ändra vad som körs. Dependabot
    (github-actions, veckovis) öppnar PR:ar som uppdaterar SHA:erna –
    versionsnumret står i kommentaren efter SHA:n.
  - env: SONAR_TOKEN: ${{ secrets.SONAR_TOKEN }}
  - SONAR_HOST_URL behövs INTE – aktionen riktar sig mot SonarQube
    Cloud (sonarcloud.io) som standard.
  - checkout-steget har fetch-depth: 0 (full historik) – Sonars
    rekommendation för träffsäkrare analys.

GitHub-hemligheten SONAR_TOKEN
  Repo -> Settings -> Secrets and variables -> Actions -> SONAR_TOKEN.
  Innehåller token:en från sonarcloud.io (se avsnitt 4 och 5).

SonarCloud-sidan
  - Organisation: naslund-vitwingevagen (kopplad till GitHub-org:
    Naslund-Vitwingevagen)
  - Projekt: ReceptLista
    https://sonarcloud.io/project/overview?id=Naslund-Vitwingevagen_ReceptLista

Ingen konfiguration behövs på NAS:en – allt körs i GitHubs moln.


----------------------------------------------------------------------
4. SETUP STEG FÖR STEG (OM MAN BÖRJAR OM FRÅN NOLL)
----------------------------------------------------------------------

  1. Gå till sonarcloud.io och logga in med GitHub (kontot andrnas).
  2. Skapa/importera organisationen kopplad till GitHub-ORGANISATIONEN
     Naslund-Vitwingevagen (inte det personliga kontot – samma fälla som
     med GitHub PAT:er: välj rätt "resource owner").
  3. Create project -> importera repot ReceptLista. SonarQube genererar
     projectKey (här: Naslund-Vitwingevagen_ReceptLista).
  4. Skapa token: klicka din avatar uppe till höger -> My account ->
     Access Tokens -> fliken Personal Tokens -> Generate Tokens:
     - Name: t.ex. github-actions-receptlista
     - Expiration: välj Custom och max 1 år (se avsnitt 5)
     - Generate Token -> KOPIERA DIREKT (visas bara en gång)
  5. Lägg token på GitHub: repo -> Settings -> Secrets and variables ->
     Actions -> New repository secret
     Name: SONAR_TOKEN  (exakt så)  Value: klistra in token
  6. Skapa sonar-project.properties i repo-roten med projectKey och
     organization exakt som på sonarcloud.io (se avsnitt 3).
  7. Lägg scan-steget i build-jobbet i .github/workflows/build-deploy.yml
     (finns redan – se avsnitt 3 för exakt utformning).
  8. Committa och pusha. Första analysen körs i build-jobbet.

KRITISK ORDNING: hemligheten SONAR_TOKEN måste finnas INNAN
workflow-steget pushas. Saknas den fallerar build-jobbet – och därmed
stoppas även deployen.


----------------------------------------------------------------------
5. TOKEN-HANTERING (VIKTIGT – UTGÅNGSDATUM)
----------------------------------------------------------------------

  - Token skapas under My account -> Access Tokens på sonarcloud.io.
  - Välj UTGÅNGSDATUM (Custom, max 1 år) och lägg en KALENDERPÅMINNELSE
    om förnyelse – samma rutin som GitHub PAT:erna.
  - Token UTAN utgångsdatum raderas automatiskt efter 60 dagars
    inaktivitet.
  - NÄR TOKEN GÅR UT: SonarQube-steget fallerar -> build-jobbet blir
    rött -> deployen stoppas. Åtgärd: skapa ny token (samma väg som
    ovan), uppdatera hemligheten SONAR_TOKEN på GitHub, pusha en
    ändring (eller kör om workflow:en via Actions -> Re-run jobs).
  - Token hör till organisationens REGION. Flyttas organisationen till
    en annan region måste nya tokens skapas där.
  - Token kan återkallas när som helst: My account -> Access Tokens ->
    Revoke.
  - Steg-för-steg-instruktion för byte vid utgång (täcker även runner-
    PAT:en ACCESS_TOKEN och GH_PAT): se filen
    byt_utgången_PAT_SonarCube_GHRunnerNAS.txt i repo-roten.


----------------------------------------------------------------------
6. VAR RESULTATEN SYNS + VAD ETIKETTERNA BETYDER
----------------------------------------------------------------------

SonarCloud (projekt-sidan):
  Buggar, Vulnerabilities (sårbarheter), Code Smells, Security Hotspots
  och Quality Gate-status. Detta är huvudvyn för kodkvalitet.

GitHub (repo -> Security -> Code scanning):
  SonarQube öppnar CODE SCANNING-ALERTS här för säkerhetsrelaterade
  fynd (regel-id:n börjar på phpsecurity:, javascript:, docker:,
  shell:, githubactions:). Buggar och code smells stannar i SonarCloud
  och öppnar INTE GitHub-alerts.

"Clean Code"-etiketterna (Adaptability, Consistency, Intentionality,
Responsibility):
  Varje REGEL är kategoriserad efter vilken kodkvalitet den mäter.
  "Consistency" = regeln handlar om enhetlig stil, "Intentionality" =
  att koden tydligt uttrycker sin avsikt, osv. Etiketterna sitter
  automatiskt på alla fynd och är REN INFORMATION – de betyder INTE
  att fyndet är accepterat eller ok.

STATUS-SYNK TVÅVÄGS (ingen konfiguration behövs):
  - Sätter du ett issue till "False positive" eller "Accept" i
    SonarCloud -> motsvarande GitHub-alert uppdateras/stängs.
  - Dismissar du en alert i GitHub -> det syns i SonarCloud.
  Rekommendation: "False positive" för fynd som är felaktiga,
  "Accepted" för fynd som är sanna men medvetet accepterade (t.ex.
  designval). Grinden läser bara ÖPPNA alerts, så stängda alerts
  stoppar aldrig deploy.


----------------------------------------------------------------------
7. SAMSPELET MED SÄKERHETSGRINDEN OCH ALLOWLISTAN
----------------------------------------------------------------------

Säkerhetsgrinden (scripts/check-security-gate.sh, körs i jobbet
"security-gate") hämtar ÖPPNA code-scanning-alerts via GitHub:s API
och stoppar deployen för varje alert som INTE är accepterad.

TVÅ sätt att acceptera en code-scanning-alert:
  A. .github/accepted-vulnerabilities.json (allowlistan):
       { "type": "code-scanning", "number": 14, "reason": "...",
         "accepted_by": "andreas", "date": "2026-12-20" }
     - Matchar på alertens NUMMER (sista siffran i alertens URL på
       GitHub), inte på regeln. Nytt fynd = nytt nummer = stopp.
     - Versionshanterad i git med skriven motivering – spårbart.
  B. Status i SonarCloud (eller Dismiss i GitHub:s UI):
       Stänger alerten via den tvåvägssynk som beskrivs i avsnitt 6.
       Allowlist-posten blir då overksam (skadar inte att ha kvar som
       skyddsnät om alerten öppnas igen med samma nummer).

Grinden är FAIL CLOSED: den stoppar hellre en deploy än släpper
igenom något okänt. Samma allowlist används också för CodeQL- och
Dependabot-alerts.


----------------------------------------------------------------------
8. HISTORIK: FÖRSTA SCANNENS FYND OCH HUR DE HANTERADES (2026-12-20)
----------------------------------------------------------------------

Första scannen öppnade 13 alerts i GitHub; efter kodändringar tillkom
#14. Så här hanterades de:

  #    Regel                Fynd                                      Åtgärd
  ---  -------------------  ----------------------------------------  ------------------------------
  #1   docker:S8482         "curl | php" för Composer i               ÅTGÄRDAD: COPY --from=composer:2
                            root-Dockerfilen                          (officiella imagen)
  #2   phpsecurity:S3649    Dynamisk SQL i recipes.php/               ALLOWLISTAD: falskt positivt –
                            shoppinglist.php                          byggs av whitelistade delar,
                                                                      all data via plattshållare (?)
  #3   docker:S6470         "COPY . /app" i root-Dockerfilen          ÅTGÄRDAD: explicita COPY:r
  #4-6 githubactions:S7637  Actions pinnade på tagg                   ÅTGÄRDADE: alla pinnade till
                                                                      commit-SHA (Dependabot
                                                                      uppdaterar via PR)
  #7-10 shell:S6506         curl -fsSL utan HTTPS-spärr i             ÅTGÄRDADE: --proto '=https'
                            entrypoint.sh (4 st)                      --proto-redir '=https'
  #11  javascript:S2245     Math.random() för client-id i             ÅTGÄRDAD: crypto.getRandomValues
                            mobil.html
  #12  phpsecurity:S5144    SSRF: redirects följdes utan              ÅTGÄRDAD: manuell redirect-loop,
                            validering av målet                       varje hopp valideras med
                                                                      isAllowedUrl() – issuet
                                                                      stängdes, se #14
  #13  docker:S6471         Dockerfile utan USER (root)               ALLOWLISTAD: medvetet designval
                                                                      (gosu-drop före jobbkod;
                                                                      root-Dockerfilen endast dev)
  #14  phpsecurity:S5144    SSRF – samma mönster kvar efter           ALLOWLISTAD: validering finns per
                            omskrivningen                             hopp men Sonars taint-analys
                                                                      känner inte igen egna
                                                                      valideringsfunktioner

LÄRDOM #12 -> #14: när koden i en flaggd funktion ändras stänger SonarQube
det gamla issuet och öppnar ett NYTT med nytt nummer på den nya koden.
Därför kan allowlistan behöva ett nytt nummer efter kodändringar i just
de funktionerna – det är normalt, inte ett tecken på att något gått sönder.

LÄRDOM om Sonars taint-analys (från SonarSource:s eget forum): bara
filter_var: s RETURVÄRDE räknas som "säkert", inte variabeln som
kontrolleras. Egen valideringskod (som isAllowedUrl) kan analysen inte
följa – därför allowlistades #14 med motivering i stället för att
krångla till koden för scannerns skull.

De tre allowlist-posterna (#2, #13, #14) har utförliga motiveringar i
sina reason-fält i .github/accepted-vulnerabilities.json – läs dem där
för fullständig bakgrund.


----------------------------------------------------------------------
9. FELSÖKNING
----------------------------------------------------------------------

  Symptom                              Orsak / lösning
  -----------------------------------  --------------------------------------------
  build fallerar i SonarQube-steget    SONAR_TOKEN saknas eller har gått ut.
                                       Skapa ny token (My account -> Access
                                       Tokens) och uppdatera hemligheten
                                       SONAR_TOKEN på GitHub.
  "Project not found" / organization-  projectKey eller organization i
  fel i scan-loggen                    sonar-project.properties stämmer inte –
                                       SKIFTÄLGET spelar roll. Kolla projekt-
                                       URL:en (...?id=...) och Administration
                                       -> General på sonarcloud.io.
  Grinden stoppar på NYTT alert-       SonarQube stängde det gamla issuet och
  nummer efter kodändring              öppnade nytt på den nya koden (normalt).
                                       Åtgärda fyndet, eller lägg till det nya
                                       numret i accepted-vulnerabilities.json
                                       med motivering.
  Sonar flaggar SSRF trots att         Sonars taint-analys räknar bara
  validering finns                     filter_var: s returvärde som säkert, inte
                                       egna funktioner. Valideringen i koden
                                       (isAllowedUrl, testad 8/8) är verklig –
                                       allowlista med motivering eller sätt
                                       "False positive" i SonarCloud.
  php:S5332 "Clear-text protocols"    SonarQube flaggar http/ftp-literaler
  på test-URL:er                       även när de bara är testdata (ingen
                                       riktig kommunikation sker) – känt falskt
                                       positivt. Lösning i detta repo: test-
                                       URL:er använder https där schemat är
                                       oviktigt, och de schema-känsliga fallen
                                       ligger i JSON-datafilen
                                       tests/data/ssrf_urls.json som PHP-
                                       analysern inte scannar. Undvik http-
                                       literaler i PHP-kod (även tester).
  SonarCloud visar fynd men inga       Bara säkerhetsrelaterade regler öppnar
  alerts i GitHub                      GitHub-alerts. Buggar/code smells stannar
                                       i SonarCloud – det är normalt.
  Scan-steget verkar inte köras        Det körs bara i build-jobbet vid push
                                       till main (och manuell körning). Det
                                       körs inte på NAS:en eller i deploy.
  Quality gate är röd på               Stoppar INTE deploy (medvetet val).
  sonarcloud.io                        Granska fynden och åtgärda i koden;
                                       vill du ha en spärr: lägg ett extra steg
                                       som hämtar gate-status via SonarQube:s
                                       API (samma mönster som
                                       check-security-gate.sh).


----------------------------------------------------------------------
10. UNDERHÅLL OCH GOTT ATT VETA
----------------------------------------------------------------------

  - Dependabot (github-actions, veckovis) öppnar PR:ar som uppdaterar de
    SHA-pinnade actions (bl.a. sonarqube-scan-action). Merga dem när de
    kommer – annars blir actions:en gamla.
  - SONAR_TOKEN: kalenderpåminnelse om förnyelse (se avsnitt 5). Utgången
    token stoppar deploy.
  - SSRF-skyddet i koden: ReceptIngredienser::isAllowedUrl() i
    src/ReceptIngredienser.php validerar varje request inklusive varje
    redirect-hopp (privata/reserverade IP blockeras). Ändrar du i
    fetchPageText-funktionerna kan SonarQube öppna ett nytt alert-nummer
    (se avsnitt 8) – hantera via allowlistan eller SonarCloud-status.
  - Kvarvarande accepterad teoretisk risk: DNS rebinding (validering och
    curl:s DNS-upplösning är separata uppslag). Accepterad eftersom
    URL:er matas in av ägaren själv på en hemma-NAS. Dokumenterad i
    allowlistans reason-fält för #14.
  - SonarQube-steget stoppar inte deploy vid quality gate-utslag
    (medvetet). Säkerhetsgrinden är den spärr som stoppar.
  - Mer läsning:
    https://docs.sonarsource.com/sonarqube-cloud/
    https://docs.sonarsource.com/sonarcloud/appendices/github-code-scanning-alerts/
    Projekt-sida:
    https://sonarcloud.io/project/overview?id=Naslund-Vitwingevagen_ReceptLista
