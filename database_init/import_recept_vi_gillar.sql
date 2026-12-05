-- Importerar receptlänkar från MediaWiki-sidan "Recept vi gillar"
-- https://nas.neslund.net/mediawiki/index.php?title=Recept_vi_gillar
-- Kör i phpMyAdmin på ReceptDB (eller: mysql -u root -p < denna fil)
-- Betyg sätts till 5 ("recept vi gillar"). Namn är trunkerat till 30 tecken (kolumngräns).
USE ReceptDB;

INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Airfryer', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Airfryer');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Asiatiska recept', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Asiatiska recept');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Baka', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Baka');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Festmat', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Festmat');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Fisk', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Fisk');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Grekiskt', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Grekiskt');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Husmanskost', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Husmanskost');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Indiskt', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Indiskt');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Julmat', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Julmat');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Pasta', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Pasta');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Sås', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Sås');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Tapas', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Tapas');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'TexMex', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'TexMex');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Tillbehör', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Tillbehör');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Vegetariskt', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Vegetariskt');
INSERT INTO recept_tags (tag_name, tag_description) SELECT 'Vegetariskt Julmat', 'Från wiki-sidan Recept vi gillar' WHERE NOT EXISTS (SELECT 1 FROM recept_tags WHERE tag_name = 'Vegetariskt Julmat');

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/korvstroganoff-med-ris-533512/', '', 'korvstroganoff med ris', 5);
SET @rid_0 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_0, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.koket.se/pelle_johansson/huvudratter/kott/stekt_flask_med_loksas', '', 'Stekt fläsk med löksås', 5);
SET @rid_1 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_1, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/vasterbottenpaj/', '', 'Västerbottenpaj', 5);
SET @rid_2 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_2, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.bbcgoodfood.com/recipes/roast-dinner-one', '', 'Brittisk roast dinner', 5);
SET @rid_3 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_3, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.bbcgoodfood.com/recipes/james-martins-yorkshire-puds', '', 'Yorkshire puddings', 5);
SET @rid_4 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_4, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/klassisk-fiskgratang/', '', 'Fiskgratäng', 5);
SET @rid_5 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_5, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/aggakaka-676422/', '', 'Äggkaka (som ugnspannkaka, typ', 5);
SET @rid_6 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_6, tag_id FROM recept_tags WHERE tag_name = 'Husmanskost' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://vivavinomat.se/recept/ryggbiff-med-brynt-svamp-och-kronartskocka-samt-kapriscreme-och-salviarostad-potatis/', '', 'Ryggbiff med brynt svamp och k', 5);
SET @rid_7 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_7, tag_id FROM recept_tags WHERE tag_name = 'Festmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/laxpasta-a-la-ella-725702/', '', 'Pasta med lax och broccoli', 5);
SET @rid_8 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_8, tag_id FROM recept_tags WHERE tag_name = 'Fisk' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://alltommat.expressen.se/recept/pepparsas/', '', 'Pepparsås', 5);
SET @rid_9 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_9, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/jordnotssas/', '', 'Enkel jordnötssås', 5);
SET @rid_10 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_10, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/tomatsas-till-pizza/', '', 'Tomatsås till pizza', 5);
SET @rid_11 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_11, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/hummus-4794/', '', 'Hummus', 5);
SET @rid_12 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_12, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/tartarsas-713375/', '', 'Tartarsås', 5);
SET @rid_13 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_13, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/srirachamajonnas-721097/', '', 'Sciracha Mayo', 5);
SET @rid_14 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_14, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/goma-dare-sas/', '', 'Goma dare sås', 5);
SET @rid_15 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_15, tag_id FROM recept_tags WHERE tag_name = 'Sås' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.zeta.nu/recept/gronkalschips/', '', 'Friterad Grönkål', 5);
SET @rid_16 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_16, tag_id FROM recept_tags WHERE tag_name = 'Tillbehör' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/potatismos/', '', 'Potatismos', 5);
SET @rid_17 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_17, tag_id FROM recept_tags WHERE tag_name = 'Tillbehör' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/pad-thai/', '', 'Pad Thai', 5);
SET @rid_18 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_18, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/wokad-kyckling-broccoli-och-pak-choi/', '', 'Wokad kyckling, broccoli och p', 5);
SET @rid_19 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_19, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://tasteline.com/recept/yakiniku-3/', '', 'Yakiniku', 5);
SET @rid_20 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_20, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.justonecookbook.com/takoyaki-recipe/', '', 'Takoyaki bollar', 5);
SET @rid_21 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_21, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.koket.se/sa-gor-du-egen-sushi', '', 'Sushi', 5);
SET @rid_22 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_22, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://doobydobap.com/recipe/katsudon', '', 'Katsudon, friterad kyckling me', 5);
SET @rid_23 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_23, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/farska-varrullar-med-jordnotsdipp/', '', 'Vårrullar i rispapper och jord', 5);
SET @rid_24 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_24, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/sticky-pork/', '', 'Sticky pork', 5);
SET @rid_25 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_25, tag_id FROM recept_tags WHERE tag_name = 'Asiatiska recept' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.koket.se/gi_viktkoll/dressingar/agg_och_mejeri/indisk_myntayoghurt__raita', '', 'Raita', 5);
SET @rid_26 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_26, tag_id FROM recept_tags WHERE tag_name = 'Indiskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/gyros-729937/', '', 'Gyros', 5);
SET @rid_27 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_27, tag_id FROM recept_tags WHERE tag_name = 'Grekiskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('http://www.vinochmatguiden.se/recept/monika-osterheim/patatas-bravas-tapas-med-potatis-och-dippsas', '', 'Patatas Bravas', 5);
SET @rid_28 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_28, tag_id FROM recept_tags WHERE tag_name = 'Tapas' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.kikkoman.se/foodservice/recept/detail/tacos-fyllda-med-flaeskkoett-och-picklad-loek', '', 'Tacos med fläsk och Kikkomanså', 5);
SET @rid_29 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_29, tag_id FROM recept_tags WHERE tag_name = 'TexMex' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://alltommat.expressen.se/recept/carnitas-mexikanska-tacos/', '', 'Carnitas – mexikanska tacos', 5);
SET @rid_30 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_30, tag_id FROM recept_tags WHERE tag_name = 'TexMex' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.koket.se/mitt-kok/tommy-myllymaki/texas-chili', '', 'Texas Chili', 5);
SET @rid_31 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_31, tag_id FROM recept_tags WHERE tag_name = 'TexMex' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/vegetarisk-chiligryta/', '', 'Vegetarisk chiligryta', 5);
SET @rid_32 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_32, tag_id FROM recept_tags WHERE tag_name = 'TexMex' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/enkel-chili-con-carne/', '', 'snabb chili con carne med tort', 5);
SET @rid_33 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_33, tag_id FROM recept_tags WHERE tag_name = 'TexMex' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/kantarellpasta/', '', 'Kantarellpasta Arla', 5);
SET @rid_34 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_34, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://victoriasprovkok.se/2018/03/varldens-godaste-lasagne.html', '', 'Godaste lasagnen', 5);
SET @rid_35 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_35, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/spaghetti-alla-puttanesca-714031/#pfset=1', '', 'Spaghetti Puttanesca', 5);
SET @rid_36 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_36, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://alltommat.expressen.se/recept/spagetti-carbonara-klassiskt-recept/', '', 'Pasta Carbonara', 5);
SET @rid_37 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_37, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/one-pot-pasta-med-bonor-och-soltorkade-tomater/', '', 'One pot pasta med bönor och so', 5);
SET @rid_38 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_38, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.arla.se/recept/vegetarisk-lasagne-med-spenat-och-linser/', '', 'Vegetarisk lasagne med spenat ', 5);
SET @rid_39 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_39, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://zeinaskitchen.se/pasta-med-biff-och-champinjoner-graddsas/', '', 'Pasta med biff och champinjone', 5);
SET @rid_40 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_40, tag_id FROM recept_tags WHERE tag_name = 'Pasta' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://undertian.com/recept/snabb-tomatpasta-med-rostade-kikartor/', '', 'Snabb Tomatpasta med rostade k', 5);
SET @rid_41 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_41, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.bbcgoodfood.com/recipes/ultimate-roast-potatoes', '', 'Roast potatoes', 5);
SET @rid_42 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_42, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.cookrepublic.com/air-fryer-veg-samosa/', '', 'Samosa i airfryer', 5);
SET @rid_43 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_43, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.vinochmatguiden.se/recept/cattis-legelius/friterade-risottobollar-med-morotstzatziki', '', 'Friterade risottobollar med mo', 5);
SET @rid_44 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_44, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.koket.se/friterade-risottobollar-med-het-tomatsalsa', '', 'Friterade risottobollar med he', 5);
SET @rid_45 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_45, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.foodbylaven.se/recept/arancini/', '', 'Arancini', 5);
SET @rid_46 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_46, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.vegomagasinet.se/category/recept', '', 'Vegorecept', 5);
SET @rid_47 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_47, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.godare.se/recept/a/dwRpLX/lattlagad-gronsaksgryta-fran-mocambique', '', 'Lättlagad gryta', 5);
SET @rid_48 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_48, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://ingmar.app/blogg/friterad-blomkal-i-airfryer/', '', 'Friterad blomkål i airfryer', 5);
SET @rid_49 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_49, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/pommes-duchesse-duchessetoppar-713057/', '', 'Pommes Duchesse', 5);
SET @rid_50 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_50, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.olivemagazine.com/recipes/collection/best-vegetarian-tapas-recipes/', '', 'Bästa tapas recept', 5);
SET @rid_51 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_51, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.nestleprofessional-nordic.com/se/recept/takoyaki-vegan-balls-i-svampsas-vattenkrassesallad-torkad-karl-johan-svamp-och-sesam', '', 'Takoyaki veganbollar', 5);
SET @rid_52 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_52, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.zeta.nu/recept/3x-festliga-snittar/', '', 'Festliga snittar', 5);
SET @rid_53 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_53, tag_id FROM recept_tags WHERE tag_name = 'Julmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.landleyskok.se/recept/pastasas-pa-julens-rester', '', 'Carbonara på julskinka', 5);
SET @rid_54 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_54, tag_id FROM recept_tags WHERE tag_name = 'Julmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/solrosbollar-med-brynt-smor/', '', 'Solrosbollar med brynt smör', 5);
SET @rid_55 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_55, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt Julmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.coop.se/recept/kokt-brysselkal-med-lok/', '', 'Kokt brysselkål med lök', 5);
SET @rid_56 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_56, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt Julmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://ingmar.app/blogg/vegetarisk-kottfarslimpa-notlimpa/', '', 'Vegetarisk köttfärslimpa', 5);
SET @rid_57 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_57, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt Julmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.juligen.se/vegetarisk-frestelse/', '', 'vegetarisk frestelse', 5);
SET @rid_58 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_58, tag_id FROM recept_tags WHERE tag_name = 'Vegetariskt Julmat' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://scrummylane.com/crispy-chicken-burgers/', '', 'Airfryer, krispig kycklingburg', 5);
SET @rid_59 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_59, tag_id FROM recept_tags WHERE tag_name = 'Airfryer' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/latt-lantbrod-496980/', '', 'Lätt lantbröd', 5);
SET @rid_60 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_60, tag_id FROM recept_tags WHERE tag_name = 'Baka' LIMIT 1;

INSERT INTO recept (URL, notering, Namn, betyg) VALUES ('https://www.ica.se/recept/lussebullar-med-kvarg-4404/', '', 'Lussekatter', 5);
SET @rid_61 = LAST_INSERT_ID();
INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) SELECT @rid_61, tag_id FROM recept_tags WHERE tag_name = 'Baka' LIMIT 1;
