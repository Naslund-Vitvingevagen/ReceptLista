Databasinitialisering för ReceptDB
=====================================

SQL-filer i denna mapp:
-----------------------
1. init_database.sql               - Skapar databasen ReceptDB och alla tabeller
2. init.test_database.sql          - Skapar testdatabasen ReceptDB_test (samma tabeller, för tester)
3. create_users.sql                - Skapar nödvändiga användare (med lösenord)
4. add_typ_to_shopping_list.sql    - Uppdaterar en befintlig ReceptDB med nyare kolumner
                                     och tabeller för inköpslistan, kategorier och
                                     sparade ingredienslistor
5. fix_tag_vegetariskt_julmat.sql  - Engångskorrigering av en tagg (kör inte om i onödan)
6. import_recept_vi_gillar.sql     - Engångsimport av recept från wikin (kör inte om i onödan)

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


1c. UPPDATERA EN BEFINTLIG PRODUKTIONSDATABAS (ReceptDB på NAS:en):
   Om databasen och tabellerna redan finns ska du inte skapa dem på nytt.
   Kör i stället add_typ_to_shopping_list.sql. Den lägger till de nyare
   kolumnerna och tabellerna som den aktuella koden använder, bland annat
   recept_ingredienslista för sparade ingredienslistor per recept.

   I phpMyAdmin:
   - Välj databasen ReceptDB
   - Öppna SQL-fliken
   - Klistra in hela innehållet från add_typ_to_shopping_list.sql och klicka "Kör"

   Via MySQL-klient:
   mysql -u root -p < add_typ_to_shopping_list.sql

   Scriptet innehåller USE ReceptDB och IF NOT EXISTS, så det är säkert att
   köra flera gånger. Kör migreringen innan du laddar upp uppdaterade PHP-filer.
   För en befintlig TESTdatabas måste du först ändra USE ReceptDB till
   USE ReceptDB_test, så att migreringen inte körs mot produktionsdatabasen.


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
