Anslutningsanvisningar för MySQL/MariaDB (ReceptDB)
======================================================

Denna fil beskriver hur du kan köra SQL-scripten från olika platser
och vilka anslutningsmöjligheter som finns för MariaDB 10.11 på Synology NAS.

----------------------------------------------------------------------
OLIKA SÄTT ATT KÖRA SCRIPTEN
----------------------------------------------------------------------

1. Via phpMyAdmin (Rekommenderat för Synology NAS)
---------------------------------------------------
Fungerar från vilken dator som helst (så länge du kan nå NAS:en via webbläsare).

Metod:
- Öppna http://[NAS-IP]/phpMyAdmin i din webbläsare
- Logga in med root eller en användare med behörighet
- Välj databasen ReceptDB (eller skapa den först)
- Gå till SQL-fliken
- Importera SQL-filen eller klistra in innehållet

Säkerhet:   ⭐⭐⭐⭐⭐ (Säkert - phpMyAdmin hanterar autentiseringen)
Enkelhet:   ⭐⭐⭐⭐⭐ (Ingen extra konfiguration krävs)


2. Via MySQL-klient från annan dator (bash)
----------------------------------------------
För att köra:
  mysql -h [NAS-IP] -u root -p < init_database.sql

KRAVER att följande är konfigurerat på NAS:en:
- MySQL-bind-address måste vara inställt på 0.0.0.0 eller NAS:ens IP
- Port 3306 måste vara öppen i brandväggen
- Användaren måste ha behörighet att ansluta från din dator

Säkerhet:   ⭐⭐ (Mindre säkert - exponerar databasen för nätverket)
Enkelhet:   ⭐⭐⭐ (Kräver konfiguration)


3. Via MySQL-klient lokalt på NAS:en (SSH)
---------------------------------------------
För att köra:
  ssh admin@[NAS-IP]
  mysql -u root -p < /path/to/database_init/init_database.sql

Säkerhet:   ⭐⭐⭐⭐⭐ (Lokala anslutningar är säkra)
Enkelhet:   ⭐⭐⭐⭐ (Ingen extra databaskonfiguration krävs)


----------------------------------------------------------------------
KONFIGURATION FÖR EXTERN ANSLUTNING (Om nödvändigt)
----------------------------------------------------------------------

Om du vill ansluta från en annan dator än NAS:en måste du:

1. Ändra bind-address i MariaDB-konfigurationen:
   - Fil: /etc/my.cnf eller /etc/mysql/my.cnf
   - Lägg till eller ändra:
     [mysqld]
     bind-address = 0.0.0.0
   - Alternativt, för specifik IP:
     bind-address = [NAS:ens IP-adress]

2. Öppna port 3306 i Synology NAS brandvägg:
   - Kontrollpanel → Säkerhet → Brandvägg → Redigera regler
   - Lägg till en ny regel för port 3306 (TCP)
   - Tillåt anslutningar från din datorns IP eller lokala nätverket

3. Skapa en användare med extern behörighet:
   Kör följande på NAS:en (via phpMyAdmin eller MySQL-klient):
   
   -- För root-användare (om du vill ansluta som root):
   CREATE USER 'root'@'[din-dators-IP]' IDENTIFIED BY '[lösenord]';
   GRANT ALL PRIVILEGES ON *.* TO 'root'@'[din-dators-IP]' WITH GRANT OPTION;
   FLUSH PRIVILEGES;
   
   -- För admin_user:
   CREATE USER 'admin_user'@'[din-dators-IP]' IDENTIFIED BY '[lösenord]';
   GRANT ALL PRIVILEGES ON ReceptDB.* TO 'admin_user'@'[din-dators-IP]';
   FLUSH PRIVILEGES;
   
   -- För app_user:
   CREATE USER 'app_user'@'[din-dators-IP]' IDENTIFIED BY '[lösenord]';
   GRANT SELECT, INSERT, UPDATE, DELETE ON ReceptDB.* TO 'app_user'@'[din-dators-IP]';
   FLUSH PRIVILEGES;

4. Starta om MariaDB (om bind-address ändrades):
   sudo systemctl restart mariadb


----------------------------------------------------------------------
REKOMMENDATIONER FÖR SYNOLOGY NAS
----------------------------------------------------------------------

Metod          | Säkerhet | Enkelhet | Konfiguration krävs | Bäst för
--------------|----------|----------|---------------------|----------
phpMyAdmin     | ⭐⭐⭐⭐⭐ | ⭐⭐⭐⭐⭐ | ❌ Nej               | Utveckling/Administration
MySQL-klient (lokal)| ⭐⭐⭐⭐⭐ | ⭐⭐⭐⭐ | ❌ Nej               | Avancerade användare
MySQL-klient (extern)| ⭐⭐     | ⭐⭐⭐   | ✅ Ja                | Distribuerade system

Bästa praxis:
- Använd phpMyAdmin för att köra scripten från din dator (enklast och säkrast)
- Kör MySQL-klienten lokalt på NAS:en via SSH om du föredrar terminalen
- Undvik att öppna port 3306 till internet (stor säkerhetsrisk!)


----------------------------------------------------------------------
SAMMANFATTNING
----------------------------------------------------------------------

Scenario                          | Fungerar? | Hur?
---------------------------------|-----------|------------------------------------------
Kör script via phpMyAdmin        | ✅ Ja     | Öppna webbläsare, logga in på NAS:ens phpMyAdmin
Kör script via MySQL-klient från annan dator | ⚠️ Endast om MariaDB är konfigurerad för externa anslutningar
Kör script via MySQL-klient på NAS:en (SSH) | ✅ Ja | ssh admin@[NAS-IP] sedan mysql -u root -p < init_database.sql


----------------------------------------------------------------------
SAKERHETSNOTERINGAR
----------------------------------------------------------------------
1. Använd ALLTID starka lösenord för alla databasanvändare
2. För produktionsmiljö: Begränsa anslutningar till 'localhost' om möjligt
3. Om du måste öppna för externa anslutningar:
   - Använd specifika IP-adresser snarare än '%'
   - Öppna endast port 3306 för betrodda nätverk
   - Överväg att använda en VPN-anslutning istället
4. Testa alltid anslutningar i en säker miljö före produktionssättning
