-- MariaDB SQL-script för att skapa nödvändiga användare för ReceptDB
-- Kan köras direkt i phpMyAdmin eller via MySQL-klient
-- Kompatibelt med MariaDB 10.11 (Synology NAS)
--
-- VIKTIGT: På Synology NAS är validate_password aktiverad med policyn STRONG.
-- Det innebär att även CREATE USER utan lösenord failar (tomt lösenord
-- uppfyller inte kraven). Därför måste lösenordet anges direkt i CREATE USER.
--
-- Lösenordskrav (validate_password STRONG):
--   - Minst 10 tecken
--   - Minst en versal och en gemen
--   - Minst en siffra
--   - Minst ett specialtecken
--   - Får inte vara ett vanligt lösenord
--
-- ⚠️  BYT UT platshållarlösenorden nedan mot riktiga starka lösenord innan du kör scriptet!
-- ⚠️  Committa ALDRIG riktiga lösenord till git.

-- ============================================
-- Användare: admin_user
-- Syfte: Användare för att administrera ReceptDB-databasen
-- (t.ex. för manuell administration via phpMyAdmin eller CLI)
-- ============================================
CREATE USER IF NOT EXISTS 'admin_user'@'localhost' IDENTIFIED BY 'BytMig#Admin2024';
GRANT ALL PRIVILEGES ON ReceptDB.* TO 'admin_user'@'localhost';

-- ============================================
-- Användare: app_user
-- Syfte: Användare för applikationen (ReceptLista)
-- Behörigheter: CRUD (SELECT, INSERT, UPDATE, DELETE) på ReceptDB
-- ============================================
CREATE USER IF NOT EXISTS 'app_user'@'localhost' IDENTIFIED BY 'BytMig#App2024';
GRANT SELECT, INSERT, UPDATE, DELETE ON ReceptDB.* TO 'app_user'@'localhost';

-- Uppdatera behörigheter
FLUSH PRIVILEGES;

-- ============================================
-- ÄNDRA LÖSENORD SENARE (om nödvändigt):
-- ============================================
-- ALTER USER 'admin_user'@'localhost' IDENTIFIED BY '[nytt_losenord]';
-- ALTER USER 'app_user'@'localhost' IDENTIFIED BY '[nytt_losenord]';
-- FLUSH PRIVILEGES;
--
-- Testa ett lösenords styrka innan du sätter det:
--   SELECT VALIDATE_PASSWORD_STRENGTH('[losenord]');
-- (100 = maximalt starkt enligt policyn)
--
-- Se aktuell lösenordspolicy:
--   SHOW VARIABLES LIKE 'validate_password%';

-- ============================================
-- OPTION: Om din applikation ansluter från en annan värd än localhost
-- (t.ex. om NAS:en använder en specifik host eller IP)
-- ============================================
-- Ersätt 'localhost' med '%' i ovanstående kommando om applikationen
-- ansluter från en annan maskin. Exempel:
--   CREATE USER IF NOT EXISTS 'app_user'@'%' IDENTIFIED BY 'BytMig#App2024';
--   GRANT SELECT, INSERT, UPDATE, DELETE ON ReceptDB.* TO 'app_user'@'%';
--   FLUSH PRIVILEGES;
--
-- ⚠️  VARNING: Använd '%' med försiktighet - det tillåter anslutningar
--     från ALLA IP-adresser. Använd endast för utveckling!
