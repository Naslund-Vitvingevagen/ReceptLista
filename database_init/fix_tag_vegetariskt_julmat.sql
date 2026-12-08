-- Migration: ta bort taggen "Vegetariskt Julmat".
-- Recept som hade den taggen får i stället både "Vegetariskt" och "Julmat".
-- Kör i phpMyAdmin på ReceptDB (eller: mysql -u root -p < denna fil)
USE ReceptDB;

SET @veg = (SELECT tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1);
SET @jul = (SELECT tag_id FROM recept_tags WHERE tag_name = 'Julmat' LIMIT 1);
SET @vj  = (SELECT tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt Julmat' LIMIT 1);

-- Lägg till de två nya kopplingarna för alla recept som hade "Vegetariskt Julmat"
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id)
SELECT recept_id, @veg FROM recept_tag_lista WHERE tag_id = @vj;

INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id)
SELECT recept_id, @jul FROM recept_tag_lista WHERE tag_id = @vj;

-- Ta bort själva taggen (ON DELETE CASCADE rensar dess gamla kopplingar)
DELETE FROM recept_tags WHERE tag_id = @vj;
