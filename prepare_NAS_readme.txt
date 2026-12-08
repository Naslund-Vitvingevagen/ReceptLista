FÖRBERED NAS:EN – innan du laddar upp ReceptLista
==================================================

Denna manual täcker bara förberedelserna PÅ Synology NAS:en: paket, mappar,
SSH, rättigheter och PHP-inställningar (open_basedir). När detta är klart,
följ manual_install_NAS_readme.txt för att ladda upp filerna och sätta upp
databas och .env.

----------------------------------------------------------------------
1. PAKET I DSM (Paketcentral)
----------------------------------------------------------------------

Installera följande paket:
  1. Web Station
  2. PHP 8.x (t.ex. PHP 8.2/8.3/8.4 – välj samma version senare i Web Station)
  3. MariaDB 10.11 (databasen)
  4. phpMyAdmin

----------------------------------------------------------------------
2. AKTIVERA SSH
----------------------------------------------------------------------

Kontrollpanel -> Terminal och SNMP -> fliken "Terminal" -> kryssa i
"Aktivera SSH-tjänst" (port 22). Logga sedan in från din dator:

  ssh admin@<NAS-IP>

----------------------------------------------------------------------
3. SKAPA MAPPARNA PÅ NAS:EN
----------------------------------------------------------------------

Över SSH:

  # Kodmappen utanför webroten (ska INTE gå att nå via webbläsare):
  sudo mkdir -p /volume1/webapps/receptdb

  # Webroten för appen (innehållet i public/ läggs här senare):
  sudo mkdir -p /volume1/web/ReceptDB

  # Rättigheter: sätt dem helst via DSM (ACL:er gäller före chmod):
  #   Kontrollpanel -> Delad mapp -> "webapps" och "web" -> Redigera ->
  #   Behörigheter -> lägg till användaren "http" med Läs/Skriv.
  # Som komplement över SSH (PHP kör som användaren "http"):
  sudo chown -R http:http /volume1/webapps/receptdb /volume1/web/ReceptDB
  sudo chmod -R u+rwX,go+rX /volume1/webapps/receptdb
  sudo chmod -R u+rwX,go+rX /volume1/web/ReceptDB

  # Verifiera:
  ls -la /volume1/webapps/ /volume1/web/ReceptDB/

----------------------------------------------------------------------
4. WEB STATION – PHP-PROFIL OCH open_basedir (VIKTIGASTE STEGET)
----------------------------------------------------------------------

1. Öppna Web Station i DSM.
2. Gå till "Allmänna inställningar" (eller "Skriptspråksinställningar") och
   välj din PHP 8.x som standard.
3. Gå till "PHP" (PHP-profiler). Öppna profilen som används för /volume1/web
   (ofta heter den "Default" eller "PHP 8.x").
4. Under "Kärna"/"Core": kontrollera att följande tillägg är aktiverade:
   pdo_mysql och curl.
   Obs: json är inbyggd i PHP 8 (kan inte väljas bort, syns aldrig i listan)
   och mbstring är ofta inbyggd i Synologys PHP-paket – saknas de i listan
   är de ändå med. Verifiera allt via SSH i stället:

     /usr/local/bin/php82 -m | grep -iE 'pdo_mysql|curl|mbstring|json'
5. Sätt "open_basedir" till (båda mapparna måste med, separerade med kolon):

     /var/services/web:/volume1/web:/volume1/webapps:/tmp

   VIKTIGT (verifierat på DSM 7): peka på FÖRÄLDERN /volume1/webapps, INTE
   /volume1/webapps/receptdb. Även när undermappen stod med i listan svarade
   PHP-FPM "open_basedir restriction ... not within the allowed path(s)" för
   filer under den. Med /volume1/webapps i listan fungerar allt under den.

   Obs: Synology lägger ibland till /tmp automatiskt – behåll det i så fall.
   Utan /volume1/webapps i open_basedir får PHP felmeddelandet
   "open_basedir restriction" när den försöker läsa kod och .env.
6. Spara profilen och STARTA OM PHP-paketet (Paketcentral -> PHP 8.x ->
   Åtgärd -> Starta om, eller: sudo synopkg restart PHP8.4) så FPM tömmer
   sin realpath-cache.

----------------------------------------------------------------------
5. MARIADB – STARTA OCH SÄKERHET
----------------------------------------------------------------------

1. Öppna MariaDB 10.11-paketet – starta tjänsten.
2. Sätt ett starkt root-lösenord första gången (validate_password STRONG
   gäller på Synology: minst 10 tecken, versal+gemen, siffra, specialtecken).
3. phpMyAdmin nås via http://<NAS-IP>/phpMyAdmin – logga in med root.
   (Databasens init-script körs senare i manual_install_NAS_readme.txt.)

----------------------------------------------------------------------
6. BRANDVÄGG (valfritt men rekommenderat)
----------------------------------------------------------------------

Kontrollpanel -> Säkerhet -> Brandvägg: se till att portarna 80/443 (webb)
är öppna för ditt LAN. SSH (22) bör bara vara öppen för din egen dators IP.

----------------------------------------------------------------------
7. KLART – KONTROLLISTA
----------------------------------------------------------------------

  [ ] Web Station, PHP 8.x, MariaDB 10.11, phpMyAdmin installerade
  [ ] SSH aktiverat och inloggning fungerar (ssh admin@<NAS-IP>)
  [ ] /volume1/webapps/receptdb skapad, ägd av http:http
  [ ] /volume1/web/ReceptDB skapad, ägd av http:http
  [ ] Web Station PHP-profil: pdo_mysql + curl aktiverade (verifiera alla
      fyra via "php82 -m | grep -iE 'pdo_mysql|curl|mbstring|json'")
  [ ] open_basedir = /var/services/web:/volume1/web:/volume1/webapps:/tmp
      (föräldern webapps – inte webapps/receptdb – och PHP-paketet omstartat)
  [ ] MariaDB igång med root-lösenord satt

Nästa steg: följ manual_install_NAS_readme.txt (ladda upp filer, composer,
.env, databas).
