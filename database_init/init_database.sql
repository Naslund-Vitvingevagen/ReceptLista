-- MariaDB SQL-script för att skapa ReceptDB-databasen
-- Kan köras direkt i phpMyAdmin eller via MySQL-klient
-- Kompatibelt med MariaDB 10.11 (Synology NAS)

-- Skapa databas om den inte redan finns
CREATE DATABASE IF NOT EXISTS ReceptDB
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ReceptDB;

-- Tabell för recept
CREATE TABLE IF NOT EXISTS recept (
    receptid INT NOT NULL AUTO_INCREMENT,
    URL VARCHAR(2048) NOT NULL COMMENT 'URL till recept på internet',
    notering VARCHAR(1000) COMMENT 'Fritextnotering (max 1000 tecken)',
    Namn VARCHAR(30) NOT NULL COMMENT 'Namn på receptet',
    betyg TINYINT NOT NULL DEFAULT 1 COMMENT 'Betyg (1-5)',
    PRIMARY KEY (receptid),
    CONSTRAINT chk_betyg CHECK (betyg BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabell för taggar
CREATE TABLE IF NOT EXISTS recept_tags (
    tag_id INT NOT NULL AUTO_INCREMENT,
    tag_name VARCHAR(30) NOT NULL COMMENT 'Namn på taggen',
    tag_description VARCHAR(200) COMMENT 'Beskrivning av taggen (max 200 tecken)',
    PRIMARY KEY (tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Många-till-många-kopplingstabellen mellan recept och taggar
CREATE TABLE IF NOT EXISTS recept_tag_lista (
    recept_id INT NOT NULL COMMENT 'Referens till recept.receptid',
    tag_id INT NOT NULL COMMENT 'Referens till recept_tags.tag_id',
    PRIMARY KEY (recept_id, tag_id),
    FOREIGN KEY (recept_id) REFERENCES recept(receptid) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES recept_tags(tag_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Måltidsplan: ett recept kan planeras flera dagar (spec 006)
CREATE TABLE IF NOT EXISTS meal_plan (
    recept_id INT NOT NULL COMMENT 'Referens till recept.receptid',
    plan_datum DATE NOT NULL COMMENT 'Vilken dag receptet är planerat',
    PRIMARY KEY (recept_id, plan_datum),
    FOREIGN KEY (recept_id) REFERENCES recept(receptid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inköpslista: sparade rader (spec 006, mobilsidan).
-- typ skiljer radernas ursprung åt:
--   'genererad' = skapad av "Skapa inköpslista" från måltidsplanen (skrivs om vid varje generering)
--   'manuell'   = tillagd manuellt via formuläret (bevaras vid generering)
--   'info'      = varningsrad, t.ex. "ReceptX kunde inte hämtas pga botskydd" (skrivs om vid varje generering)
CREATE TABLE IF NOT EXISTS shopping_list (
    id INT NOT NULL AUTO_INCREMENT,
    ingrediens VARCHAR(100) NOT NULL COMMENT 'Ingrediensnamn (eller varningstext för info-rader)',
    mangd DECIMAL(12,3) NOT NULL DEFAULT 1 COMMENT 'Mängd (0 för info-rader)',
    enhet VARCHAR(20) NOT NULL DEFAULT 'st' COMMENT 'Enhet (g, ml, st, ...) – tom för info-rader',
    plockad TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = plockad i butiken (mobsidan)',
    plockar_client VARCHAR(64) NULL COMMENT 'client_id för webklienten i läget "Plockar" (3-lägesknapp)',
    sort_order INT NOT NULL DEFAULT 0 COMMENT 'Sorteringsordning (drag-and-drop)',
    typ VARCHAR(20) NOT NULL DEFAULT 'manuell' COMMENT 'Radens ursprung: genererad, manuell eller info',
    recept_id INT NULL COMMENT 'Recept raden hör till (sätts på info-rader så de kan åtgärdas med knappar)',
    orsak VARCHAR(20) NULL COMMENT 'Felkategori för info-rader (timeout, botskydd, http, natverk, saknar_url, blockerad, ai_fel, tomt_resultat) – styr om "Försök igen"-knappen visas',
    kategori VARCHAR(40) NULL COMMENT 'Butikskategori (Mejeri, Bröd, Kött & chark, ...) – styr sorteringen. Se src/Kategorier.php',
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Användarens egen ordning på butikskategorierna (ändras genom att dra
-- kategorirubrikerna i inköpslistan). Kategorier som saknas här läggs sist
-- i App\Kategorier::ORDNINGs ordning.
CREATE TABLE IF NOT EXISTS kategori_ordning (
    kategori VARCHAR(40) NOT NULL COMMENT 'Kategorinamn (måste finnas i App\Kategorier::ORDNING)',
    sort_order INT NOT NULL COMMENT 'Ordning – lägre värde visas högre upp i listan',
    PRIMARY KEY (kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Användarens sparade ingredienslista per recept (råtext). Används vid
-- generering av inköpslista i stället för att hämta receptsidan.
CREATE TABLE IF NOT EXISTS recept_ingredienslista (
    recept_id INT NOT NULL COMMENT 'Referens till recept.receptid',
    ingredienser TEXT NOT NULL COMMENT 'Användarens ingredienslista som råtext',
    uppdaterad TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Senast sparad',
    PRIMARY KEY (recept_id),
    FOREIGN KEY (recept_id) REFERENCES recept(receptid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kommentarer för dokumentation
-- Det här scriptet skapar:
-- 1. Databasen ReceptDB (om den inte redan finns)
-- 2. Alla sju tabeller: recept, recept_tags, recept_tag_lista, meal_plan,
--    shopping_list, kategori_ordning och recept_ingredienslista
-- 3. Tabellernas PRIMARY KEY-, CHECK- och FOREIGN KEY-constraints
-- All text lagras med utf8mb4 för full Unicode-stöd
-- Betygskolumnen har en CHECK-constraint för att säkerställa värden 1-5
