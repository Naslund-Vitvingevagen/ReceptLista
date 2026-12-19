# Feature: Databasstruktur för ReceptDB

## Avsikt
Skapa en databas i MariaDB 10.11 (Synology NAS) för att lagra recept och associerade taggar. 
Databasen ska stödja en många-till-många-relation mellan recept och taggar.

## Begränsningar
- Skriptet ska kunna köras direkt i **phpMyAdmin** eller som **fristående SQL-script**
- Måste vara kompatibelt med **MariaDB 10.11**
- Alla strängfält ska använda **utf8mb4** för full Unicode-stöd
- Tabellnamn och kolumnnamn ska följa den struktur som beskrivs nedan
- Använd **InnoDB** som lagringsmotor för alla tabeller

## Databas
- **Namn**: `ReceptDB`

## Tabeller

### 1. `recept`
Tabell för att lagra receptinformation.

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| receptid | INT | Unikt ID för varje recept | PRIMARY KEY, AUTO_INCREMENT |
| URL | VARCHAR(2048) | URL till receptet på internet | NOT NULL |
| notering | VARCHAR(1000) | Fritextnotering (max 1000 tecken) | - |
| Namn | VARCHAR(30) | Namn på receptet | NOT NULL |
| betyg | TINYINT | Betyg för receptet (1-5) | NOT NULL, DEFAULT 1, CHECK (1-5) |

### 2. `recept_tags`
Tabell för att lagra taggar som kan associeras med recept.

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| tag_id | INT | Unikt ID för varje tagg | PRIMARY KEY, AUTO_INCREMENT |
| tag_name | VARCHAR(30) | Namn på taggen | NOT NULL |
| tag_description | VARCHAR(200) | Beskrivning av taggen (max 200 tecken) | - |

### 3. `recept_tag_lista`
Kopplingstabell för många-till-många-relationen mellan `recept` och `recept_tags`.

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| recept_id | INT | Referens till recept.receptid | FOREIGN KEY, NOT NULL |
| tag_id | INT | Referens till recept_tags.tag_id | FOREIGN KEY, NOT NULL |
| PRIMARY KEY | - | - | (recept_id, tag_id) |

### 4. `meal_plan`
Tabell för måltidsplanen (spec 006): ett recept kan planeras flera olika dagar.

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| recept_id | INT | Referens till recept.receptid | FOREIGN KEY, NOT NULL |
| plan_datum | DATE | Vilken dag receptet är planerat | NOT NULL |
| PRIMARY KEY | - | - | (recept_id, plan_datum) |

### 5. `shopping_list`
Tabell för den sparade inköpslistan (spec 006, används av mobilsidan).
Innehåller tre sorters rader som skiljs åt med kolumnen `typ`:
`genererad` (från måltidsplanen via "Skapa inköpslista"), `manuell`
(tillagd via formuläret) och `info` (varningsrad om recept som inte
kunde hämtas, t.ex. pga botskydd).

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| id | INT | Unikt ID för raden | PRIMARY KEY, AUTO_INCREMENT |
| ingrediens | VARCHAR(100) | Ingrediensnamn (eller varningstext för info-rader) | NOT NULL |
| mangd | DECIMAL(12,3) | Mängd (0 för info-rader) | NOT NULL, DEFAULT 1 |
| enhet | VARCHAR(20) | Enhet (g, ml, st, ...) – tom för info-rader | NOT NULL, DEFAULT 'st' |
| plockad | TINYINT(1) | 1 = plockad i butiken (mobilsidan) | NOT NULL, DEFAULT 0 |
| plockar_client | VARCHAR(64) | client_id (cookie) för klienten i läget "Plockar" | NULL |
| sort_order | INT | Sorteringsordning (drag-and-drop) | NOT NULL, DEFAULT 0 |
| typ | VARCHAR(20) | Radens ursprung: genererad, manuell eller info | NOT NULL, DEFAULT 'manuell' |
| recept_id | INT | Recept raden hör till (sätts på info-rader så knapparna "Försök igen"/"Klistra in ingredienser" vet vilket recept de gäller) | NULL |
| orsak | VARCHAR(20) | Felkategori för info-rader: timeout, botskydd, http, natverk, saknar_url, blockerad, ai_fel, tomt_resultat. Styr om "Försök igen (40 s)"-knappen visas (bara vid timeout) | NULL |
| kategori | VARCHAR(40) | Butikskategori (Frukt & grönt, Bröd, Mejeri, Kött & chark, ...) – styr sorteringen av inköpslistan. Sätts av AI vid generering, av nyckelordslistan i src/Kategorier.php vid manuella tillägg. NULL på gamla rader = kategoriseras vid läsning | NULL |

### 6. `kategori_ordning`
Användarens egen ordning på butikskategorierna. Ändras genom att dra
kategorirubrikerna i inköpslistan (huvudvyn). Kategorier som saknas i
tabellen läggs sist i `App\Kategorier::ORDNING`s ordning, så tabellen
behöver inte fyllas i för hand.

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| kategori | VARCHAR(40) | Kategorinamn (måste finnas i App\Kategorier::ORDNING) | PRIMARY KEY |
| sort_order | INT | Ordning – lägre värde visas högre upp | NOT NULL |

### 7. `recept_ingredienslista`
Sparad ingredienslista per recept (råtext som användaren klistrat in).
Används vid "Skapa inköpslista" i stället för att hämta receptsidan –
snabbare och fungerar även när sajten har botskydd eller receptet saknar URL.
Texten redigeras via popup i receptlistan (knappen "Ingredienslista").

| Kolumn | Datatyp | Beskrivning | Constraint |
|--------|---------|-------------|------------|
| recept_id | INT | Referens till recept.receptid | PRIMARY KEY, FOREIGN KEY |
| ingredienser | TEXT | Råtext med ingredienser (max 10000 tecken vid sparning) | NOT NULL |
| uppdaterad | TIMESTAMP | Senast sparad | NOT NULL, DEFAULT CURRENT_TIMESTAMP, ON UPDATE CURRENT_TIMESTAMP |

## Foreign Key Constraints
- `recept_tag_lista.recept_id` → `recept.receptid` (ON DELETE CASCADE)
- `recept_tag_lista.tag_id` → `recept_tags.tag_id` (ON DELETE CASCADE)
- `meal_plan.recept_id` → `recept.receptid` (ON DELETE CASCADE)
- `recept_ingredienslista.recept_id` → `recept.receptid` (ON DELETE CASCADE)

## Acceptanskriterier
- Scriptet `database_init/init_database.sql` ska kunna köras utan fel i MariaDB 10.11
- Alla sju tabeller ska skapas med korrekta kolumner och datatyper
- Tabellen `recept` ska ha kolumnen `betyg` av typ TINYINT med DEFAULT 1
- Kolumnen `betyg` ska ha en CHECK-constraint som säkerställer värden mellan 1 och 5
- Försök att infoga ett betyg utanför intervallet 1-5 ska avvisas
- Foreign key-relationer ska fungera korrekt
- CASCADE-radering ska fungera (om ett recept raderas, ska kopplingarna i recept_tag_lista raderas automatiskt)
- Tabellerna ska använda utf8mb4_unicode_ci som collation
- Scriptet ska kunna köras flera gånger utan fel (IF NOT EXISTS)
- skapa sedan ytterligare ett script som ska heta 'database_init/init.test_database.sql' där samma tabeller och kollumner ska finnas.


