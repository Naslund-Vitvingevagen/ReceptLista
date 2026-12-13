-- MariaDB SQL-script för att skapa testdatabasen ReceptDB_test
-- Kan köras direkt i phpMyAdmin eller via MySQL-klient
-- Kompatibelt med MariaDB 10.11 (Synology NAS)
--
-- Samma tabeller och kolumner som init_database.sql (ReceptDB),
-- men för en separat testdatabas. Databasnamnet innehåller "test"
-- vilket krävs enligt säkerhetsspärren i tests/DbTest.php.

-- Skapa testdatabas om den inte redan finns
CREATE DATABASE IF NOT EXISTS ReceptDB_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ReceptDB_test;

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

-- Inköpslista: senast genererade listan sparas här (spec 006, mobilsidan)
CREATE TABLE IF NOT EXISTS shopping_list (
    id INT NOT NULL AUTO_INCREMENT,
    ingrediens VARCHAR(100) NOT NULL COMMENT 'Ingrediensnamn',
    mangd DECIMAL(12,3) NOT NULL DEFAULT 1 COMMENT 'Mängd',
    enhet VARCHAR(20) NOT NULL DEFAULT 'st' COMMENT 'Enhet (g, ml, st, ...)',
    plockad TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = plockad i butiken (mobsidan)',
    plockar_client VARCHAR(64) NULL COMMENT 'client_id för webklienten i läget "Plockar" (3-lägesknapp)',
    sort_order INT NOT NULL DEFAULT 0 COMMENT 'Sorteringsordning (drag-and-drop)',
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kommentarer för dokumentation
-- Det här scriptet skapar:
-- 1. Testdatabasen ReceptDB_test (om den inte redan finns)
-- 2. Samma tre tabeller som i ReceptDB: recept, recept_tags, recept_tag_lista
-- 3. Samma constraints: PRIMARY KEY, CHECK (betyg 1-5), FOREIGN KEY med ON DELETE CASCADE
-- Används endast av tester (se AGENTS.md: testdatabas måste innehålla "test" i namnet)
