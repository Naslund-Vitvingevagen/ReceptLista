Databasinitialisering för ReceptDB
=====================================

Filer i denna mapp:
------------------
1. init_database.sql       - Skapar databasen ReceptDB och alla tabeller
2. init.test_database.sql  - Skapar testdatabasen ReceptDB_test (samma tabeller, för tester)
3. create_users.sql        - Skapar nödvändiga användare (med lösenord)

Användningsinstruktioner:
------------------------

1. SKAPA DATABASEN OCH TABELLERNA:
   I phpMyAdmin:
   - Öppna SQL-fliken
   - Importera eller kör innehållet från init_database.sql

   Via MySQL-klient:
   mysql -u root -p < init_database.sql


1b. SKAPA TESTDATABASEN (ReceptDB_test, för tester):
   Samma tabeller som ReceptDB men i en separat databas.
   Namnet innehåller "test" vilket krävs av säkerhetsspärren i testerna.

   I phpMyAdmin:
   - Öppna SQL-fliken
   - Importera eller kör innehållet från init.test_database.sql

   Via MySQL-klient:
   mysql -u root -p < init.test_database.sql


2. SKAPA ANVÄNDARE (med lösenord):
   ⚠️  Innan du kör create_users.sql MÅSTE du byta ut platshållarlösenorden
   ('BytMig#Admin2024' och 'BytMig#App2024') mot dina egna starka lösenord.

   Lösenordskrav på Synology NAS (validate_password STRONG):
   - Minst 10 tecken
   - Minst en versal och en gemen
   - Minst en siffra
   - Minst ett specialtecken
   - Får inte vara ett vanligt lösenord

   I phpMyAdmin:
   - Öppna SQL-fliken
   - Importera eller kör innehållet från create_users.sql

   Via MySQL-klient:
   mysql -u root -p < create_users.sql

   ⚠️  VIKTIGT: Committa ALDRIG filen med riktiga lösenord till git!


3. ÄNDRA LÖSENORD SENARE (vid behov):
   mysql -u root -p
   ALTER USER 'admin_user'@'localhost' IDENTIFIED BY '[nytt_losenord]';
   ALTER USER 'app_user'@'localhost' IDENTIFIED BY '[nytt_losenord]';
   FLUSH PRIVILEGES;

   Testa lösenordsstyrka innan du sätter det:
   SELECT VALIDATE_PASSWORD_STRENGTH('[lösenord]');  -- 100 = max


Användare och deras syfte:
---------------------------
- admin_user@localhost   : Full kontroll över ReceptDB (för administration)
- app_user@localhost     : CRUD-rättigheter (för applikationen ReceptLista)


Säkerhetsanmärkningar:
---------------------
- Använd ALLTID starka lösenord (se krav ovan)
- För produktionsmiljö: Begränsa anslutningar till 'localhost' om möjligt
- Om applikationen körs på samma NAS: Använd 'localhost'
- Om applikationen körs från annan maskin: Använd specifik IP eller '%' (med försiktighet)
