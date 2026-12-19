-- Migration: lägg till kolumnerna "typ", "recept_id", "orsak" och "kategori"
-- i shopping_list, tabellen "kategori_ordning" (användarens egen ordning på
-- butikskategorierna) samt tabellen "recept_ingredienslista" (sparade
-- ingredienslistor per recept).
--
-- Varför "typ": inköpslistan ska kunna innehålla tre sorters rader:
--   'genererad' = ingredienser som "Skapa inköpslista" hämtat från måltidsplanen.
--                 Dessa skrivs om varje gång man skapar en ny inköpslista.
--   'manuell'   = rader man lagt till själv via formuläret (eller klistrat in
--                 på en varningsrad). Dessa bevaras vid generering.
--   'info'      = varningsrader, t.ex. "Vodkapasta kunde inte hämtas pga
--                 botskydd (HTTP 403)". Dessa skrivs om vid varje generering.
--
-- Varför "recept_id": kopplar en varningsrad (info) till sitt recept, så att
-- knapparna på raden kan fungera:
--   "Försök igen (40 s)"      = hämta om receptet med längre timeout
--   "Klistra in ingredienser" = klistra in ingredienser som AI tolkar
--
-- Varför "orsak": felkategori på varningsrader (timeout, botskydd, http,
-- natverk, saknar_url, blockerad, ai_fel, tomt_resultat). Används för att
-- bara visa "Försök igen (40 s)" när orsaken är timeout – vid t.ex. botskydd
-- (HTTP 403) svarar sajten direkt och längre timeout hjälper inte.
--
-- Varför "kategori": butikskategori på ingrediensrader (Mejeri, Bröd,
-- Kött & chark, ...) så att inköpslistan sorteras i butiksordning.
-- Kategorierna och nyckelorden finns i src/Kategorier.php – där lägger du
-- till egna kategorier. Gamla rader får NULL och kategoriseras via
-- nyckelorden när listan läses.
--
-- Varför tabellen "recept_ingredienslista": användarens inklistrade
-- ingredienstext sparas kopplad till receptet. Vid nästa generering används
-- den sparade texten i stället för att hämta receptsidan, vilket även fungerar
-- vid botskydd eller när receptet saknar URL. Texten kan ändras och raderas
-- via knappen "Ingredienslista" på receptets rad.
--
-- Gamla rader (som finns innan denna migrering) får standardvärdet 'manuell'
-- på typ och NULL på recept_id, dvs de bevaras och raderas aldrig automatiskt.
-- Vill du städa bort gamla genererade rader: kör "Radera inköpslista" i
-- webbgränssnittet efter migreringen.
--
-- SÅ HÄR KÖR DU DENNA MIGRERING PÅ NAS:EN (produktionsdatabasen ReceptDB):
--   1. Öppna phpMyAdmin på NAS:en och välj databasen ReceptDB.
--   2. Klicka på fliken "SQL".
--   3. Klistra in hela innehållet i denna fil och klicka "Kör".
--      (Eller via SSH: mysql -u root -p < add_typ_to_shopping_list.sql)
--   IF NOT EXISTS gör att skriptet är säkert att köra flera gånger, även om
--   du redan kört en äldre version av det.
--
-- Lokala testdatabasen (ReceptDB_test) uppdateras automatiskt via
-- init.test_database.sql vid ny installation; för en redan skapad
-- testdatabas kör du samma ALTER nedan med USE ReceptDB_test.

USE ReceptDB;

ALTER TABLE shopping_list
    ADD COLUMN IF NOT EXISTS typ VARCHAR(20) NOT NULL DEFAULT 'manuell'
    COMMENT 'Radens ursprung: genererad, manuell eller info'
    AFTER sort_order;

ALTER TABLE shopping_list
    ADD COLUMN IF NOT EXISTS recept_id INT NULL
    COMMENT 'Recept raden hör till (sätts på info-rader så de kan åtgärdas med knappar)'
    AFTER typ;

ALTER TABLE shopping_list
    ADD COLUMN IF NOT EXISTS orsak VARCHAR(20) NULL
    COMMENT 'Felkategori för info-rader (timeout, botskydd, http, natverk, saknar_url, blockerad, ai_fel, tomt_resultat)'
    AFTER recept_id;

ALTER TABLE shopping_list
    ADD COLUMN IF NOT EXISTS kategori VARCHAR(40) NULL
    COMMENT 'Butikskategori (Mejeri, Bröd, Kött & chark, ...) – styr sorteringen. Se src/Kategorier.php'
    AFTER orsak;

-- Ny tabell: användarens egen ordning på kategorierna. När man drar en
-- kategorirubrik i inköpslistan (huvudvyn) sparas den nya ordningen här.
-- Kategorier som saknas i tabellen läggs sist i App\Kategorier::ORDNINGs
-- ordning, så tabellen behöver inte fyllas i för hand.
CREATE TABLE IF NOT EXISTS kategori_ordning (
    kategori VARCHAR(40) NOT NULL COMMENT 'Kategorinamn (måste finnas i App\Kategorier::ORDNING)',
    sort_order INT NOT NULL COMMENT 'Ordning – lägre värde visas högre upp i listan',
    PRIMARY KEY (kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ny tabell: användarens sparade ingredienslista per recept (råtext).
-- Sparas när man klistrar in ingredienser på en varningsrad eller via
-- popupen på receptets rad ("Ingredienslista"). Används vid generering av
-- inköpslista i stället för att hämta receptsidan – då behöver man inte
-- klistra in listan igen och botskydd spelar ingen roll.
CREATE TABLE IF NOT EXISTS recept_ingredienslista (
    recept_id INT NOT NULL COMMENT 'Referens till recept.receptid',
    ingredienser TEXT NOT NULL COMMENT 'Användarens ingredienslista som råtext',
    uppdaterad TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Senast sparad',
    PRIMARY KEY (recept_id),
    FOREIGN KEY (recept_id) REFERENCES recept(receptid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
