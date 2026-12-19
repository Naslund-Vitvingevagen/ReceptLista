<?php
// public/api/shoppinglist.php
// POST { "recipes": [id, ...] } eller { "mealplan": true }
// -> hämtar recepten (namn, URL, notering, ev. sidtext), anropar Mistral
//    server-side och bygger en inköpslista: dublett-ingredienser slås ihop
//    (efter enhetskonvertering) och summeras. Sammanslagna rader får
//    merged=true och sources[] med ursprungliga värden (S+A i UI).
//
// VIKTIGT om hur listan byggs upp (ändrat beteende):
// - "Skapa inköpslista" BYGGER PÅ den befintliga listan i stället för att
//   ersätta den. Rader med typ='genererad' och typ='info' skrivs om så att
//   de alltid speglar den AKTUELLA måltidsplanen. Rader med typ='manuell'
//   (tillagda via formuläret) rörs aldrig.
// - Recept som inte kunde läsas (botskydd, timeout, saknad URL, AI-fel)
//   får en varningsrad med typ='info', t.ex.
//   "Vodkapasta kunde inte hämtas pga botskydd (HTTP 403)".
// - Hela listan töms bara via "Radera inköpslista" (DELETE utan id) eller
//   när hela måltidsplanen raderas (se mealplan.php).
//
// Kolumnen typ i shopping_list: 'genererad' | 'manuell' | 'info'
// (migrering: database_init/add_typ_to_shopping_list.sql)
//
// Svar: 200 { "items": [ { id, ingrediens, mangd, enhet, plockad, typ,
//                    merged, sources: [...] } ] } – HELA den sparade listan

$appRoot = dirname(__DIR__, 2);
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/webapps/receptdb';
}
require $appRoot . '/bootstrap.php';

use App\Db;
use App\Kategorier;

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}

/**
 * Den effektiva kategoriordningen: användarens sparade ordning från tabellen
 * kategori_ordning (ändras genom att dra kategorirubrikerna i huvudvyn),
 * kompletterad med kategorier från Kategorier::ORDNING som ännu inte sparats
 * (nya kategorier läggs sist, i ORDNING-ordning). Cachas per anrop.
 */
function kategoriOrdning(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $ordning = array_map(
        fn($r) => (string) $r['kategori'],
        Db::query('SELECT kategori FROM kategori_ordning ORDER BY sort_order ASC, kategori ASC')->fetchAll()
    );
    foreach (Kategorier::ORDNING as $k) {
        if (!in_array($k, $ordning, true)) {
            $ordning[] = $k;
        }
    }
    return $cache = $ordning;
}

/**
 * Returnerar den sparade inköpslistan (tabellen shopping_list) som JSON.
 * Detta är källan till sanning för mobilsidan (poll var 15:e sekund).
 */
function storedItems(): array
{
    // LEFT JOIN recept ger recept_url på rader som är kopplade till ett
    // recept (info-rader) – huvudvyn använder den för receptlänken och för
    // att avgöra om "Försök igen"-knappen ska visas (inte för recept utan URL).
    // SQL:ns ORDER BY är bara grundordning – den slutliga sorteringen görs
    // i PHP nedan (varningar först, sedan butikskategori, sedan sort_order).
    $rows = Db::query(
        'SELECT s.id, s.ingrediens, s.mangd, s.enhet, s.plockad, s.plockar_client, s.sort_order, s.typ, s.recept_id, s.orsak, s.kategori, r.URL AS recept_url
         FROM shopping_list s
         LEFT JOIN recept r ON r.receptid = s.recept_id
         ORDER BY s.sort_order ASC, s.id ASC'
    )->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['mangd'] = (float) $row['mangd'];
        $row['plockad'] = (int) $row['plockad'];
        $row['sort_order'] = (int) $row['sort_order'];
        $row['plockar_client'] = $row['plockar_client'] !== null ? (string) $row['plockar_client'] : null;
        $row['typ'] = (string) $row['typ'];
        $row['recept_id'] = $row['recept_id'] !== null ? (int) $row['recept_id'] : null;
        $row['recept_url'] = $row['recept_url'] !== null ? (string) $row['recept_url'] : null;
        $row['orsak'] = $row['orsak'] !== null ? (string) $row['orsak'] : null;
        // Effektiv kategori: sparad kategori (från AI) vinner, annars
        // nyckelordsmappningen, annars "Övrigt". Gamla rader utan sparad
        // kategori får alltså sin kategori här vid läsning.
        $row['kategori'] = ($row['kategori'] !== null ? (string) $row['kategori'] : null)
            ?? Kategorier::franNyckelord($row['ingrediens'])
            ?? 'Övrigt';
    }
    unset($row);

    // Slutlig sortering:
    // 1. Varningsrader (typ='info') ALLTID högst upp så de syns tydligt
    // 2. Butiksordning enligt kategoriOrdning() (användarens egen ordning,
    //    standard är Kategorier::ORDNING)
    // 3. Sparad sort_order (drag-and-drop) inom samma kategori
    $katIndex = array_flip(kategoriOrdning());
    usort($rows, function (array $a, array $b) use ($katIndex): int {
        $ia = $a['typ'] === 'info' ? 0 : 1;
        $ib = $b['typ'] === 'info' ? 0 : 1;
        if ($ia !== $ib) {
            return $ia <=> $ib;
        }
        $ka = $katIndex[$a['kategori']] ?? count($katIndex);
        $kb = $katIndex[$b['kategori']] ?? count($katIndex);
        if ($ka !== $kb) {
            return $ka <=> $kb;
        }
        return [$a['sort_order'], $a['id']] <=> [$b['sort_order'], $b['id']];
    });
    return $rows;
}

// GET -> hämta sparad inköpslista (används av mobil.html var 15:e sekund)
if ($method === 'GET') {
    echo json_encode(['items' => storedItems()]);
    exit;
}

// PUT/PATCH ?id=N { ingrediens?, mangd?, enhet?, plockad? } -> uppdatera rad
if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt id']);
        exit;
    }
    $exists = Db::query('SELECT id, plockad, plockar_client FROM shopping_list WHERE id = ?', [$id])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Raden finns inte']);
        exit;
    }
    // 3-lägesknapp (Plocka -> Plockar -> Plockad): PATCH med client_id växlar läge
    if (isset($data['client_id'])) {
        $client = mb_substr(trim((string) $data['client_id']), 0, 64);
        if ($client === '') {
            http_response_code(422);
            echo json_encode(['error' => 'client_id saknas']);
            exit;
        }
        if ((int) $exists['plockad'] === 1) {
            // redan plockad -> ångra till viloläge
            Db::query('UPDATE shopping_list SET plockad = 0, plockar_client = NULL WHERE id = ?', [$id]);
        } elseif ($exists['plockar_client'] === null || $exists['plockar_client'] === '') {
            // första klicket -> "Plockar" av denna klient
            Db::query('UPDATE shopping_list SET plockar_client = ? WHERE id = ?', [$client, $id]);
        } else {
            // andra klicket -> "Plockad"
            Db::query('UPDATE shopping_list SET plockad = 1, plockar_client = NULL WHERE id = ?', [$id]);
        }
        echo json_encode(['items' => storedItems()]);
        exit;
    }
    $sets = [];
    $params = [];
    if (isset($data['ingrediens'])) {
        $sets[] = 'ingrediens = ?';
        $params[] = mb_substr(trim((string) $data['ingrediens']), 0, 100);
    }
    if (isset($data['mangd']) && is_numeric($data['mangd'])) {
        $sets[] = 'mangd = ?';
        $params[] = (float) $data['mangd'];
    }
    if (isset($data['enhet'])) {
        $sets[] = 'enhet = ?';
        $params[] = mb_substr(trim((string) $data['enhet']), 0, 20) ?: 'st';
    }
    if (isset($data['kategori'])) {
        // Byt butikskategori – används när man släpper en ingrediensrad på
        // en kategorirubrik. Måste vara en känd kategori.
        $kat = Kategorier::normalisera((string) $data['kategori']);
        if ($kat === null) {
            http_response_code(422);
            echo json_encode(['error' => 'Ogiltig kategori']);
            exit;
        }
        $sets[] = 'kategori = ?';
        $params[] = $kat;
    }
    if (isset($data['plockad'])) {
        $sets[] = 'plockad = ?';
        $params[] = $data['plockad'] ? 1 : 0;
    }
    if ($sets !== []) {
        $params[] = $id;
        Db::query('UPDATE shopping_list SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }
    echo json_encode(['items' => storedItems()]);
    exit;
}

// DELETE ?id=N -> ta bort en rad; DELETE utan id -> radera HELA inköpslistan
if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        // Ta bort en enskild rad
        Db::query('DELETE FROM shopping_list WHERE id = ?', [$id]);
    } else {
        // Ingen id angiven -> töm hela listan (används av "Radera inköpslista" på mobilsidan)
        Db::query('DELETE FROM shopping_list');
    }
    echo json_encode(['items' => storedItems()]);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// POST { add: { ingrediens, mangd, enhet } } -> lägg till en rad manuellt.
// Finns ingrediensen redan (samma namn + basenhet) slås mängderna ihop i
// den befintliga raden i stället – inga dubletter skapas.
if (isset($data['add']) && is_array($data['add'])) {
    $ing = mb_substr(trim((string) ($data['add']['ingrediens'] ?? '')), 0, 100);
    $mangd = is_numeric($data['add']['mangd'] ?? null) ? (float) $data['add']['mangd'] : 1.0;
    if ($mangd <= 0) {
        $mangd = 1.0;
    }
    $enhet = mb_substr(trim((string) ($data['add']['enhet'] ?? '')), 0, 20) ?: 'st';
    if ($ing === '') {
        http_response_code(422);
        echo json_encode(['error' => 'Ingrediens får inte vara tom']);
        exit;
    }
    addOrMergeItem($ing, $mangd, $enhet, 'manuell');
    sendFullList();
    exit;
}

// POST { order: [id, ...] } -> spara sorteringsordning (drag-and-drop)
if (isset($data['order']) && is_array($data['order'])) {
    foreach (array_values($data['order']) as $i => $oid) {
        Db::query('UPDATE shopping_list SET sort_order = ? WHERE id = ?', [$i, (int) $oid]);
    }
    echo json_encode(['items' => storedItems()]);
    exit;
}

// POST { kategori_ordning: ["Mejeri", "Bröd", ...] } -> spara kategoriernas
// ordning. Används när man drar en kategorirubrik i huvudvyn för att flytta
// HELA kategorin. Bara kända kategorier (Kategorier::ORDNING) tillåts;
// kategorier som inte skickas med läggs sist i ORDNING-ordning.
if (isset($data['kategori_ordning']) && is_array($data['kategori_ordning'])) {
    $nyOrdning = [];
    foreach ($data['kategori_ordning'] as $k) {
        $kanonisk = Kategorier::normalisera(is_string($k) ? $k : '');
        if ($kanonisk !== null && !in_array($kanonisk, $nyOrdning, true)) {
            $nyOrdning[] = $kanonisk;
        }
    }
    foreach (Kategorier::ORDNING as $k) {
        if (!in_array($k, $nyOrdning, true)) {
            $nyOrdning[] = $k;
        }
    }
    Db::query('DELETE FROM kategori_ordning');
    foreach ($nyOrdning as $i => $k) {
        Db::query('INSERT INTO kategori_ordning (kategori, sort_order) VALUES (?, ?)', [$k, $i]);
    }
    sendFullList();
    exit;
}

// POST { retry: { recept_id: N, timeout: 40 } } -> försök hämta om ETT recept
// med egen (längre) timeout. Används av knappen "Försök igen (40 s)" på en
// varningsrad. Lyckas det läggs ingredienserna till som genererade rader och
// varningsraden tas bort; misslyckas det uppdateras varningsradens text med
// den nya orsaken.
if (isset($data['retry']) && is_array($data['retry'])) {
    $rid = (int) ($data['retry']['recept_id'] ?? 0);
    $timeout = (int) ($data['retry']['timeout'] ?? 40);
    if ($timeout < 10 || $timeout > 120) {
        $timeout = 40; // rimligt spann – skydda mot tokiga värden från klienten
    }
    $recipe = $rid > 0
        ? Db::query('SELECT receptid, Namn, URL, notering FROM recept WHERE receptid = ?', [$rid])->fetch()
        : null;
    if (!$recipe) {
        http_response_code(404);
        echo json_encode(['error' => 'Receptet finns inte']);
        exit;
    }
    $apiKey = env('MISTRAL_API_KEY', '');
    if ($apiKey === '') {
        http_response_code(502);
        echo json_encode(['error' => 'MISTRAL_API_KEY saknas i .env']);
        exit;
    }
    $result = fetchRecipeItems($apiKey, $recipe, $timeout);
    if ($result['aiError'] !== null) {
        upsertInfoRow($rid, $recipe['Namn'] . ' kunde inte hämtas pga ' . $result['aiError'], 'ai_fel');
        sendFullList();
        exit;
    }
    if ($result['items'] === []) {
        $reason = $result['pageError'] ?? 'inga ingredienser hittades i receptet';
        upsertInfoRow($rid, $recipe['Namn'] . ' kunde inte hämtas pga ' . $reason, $result['pageOrsak'] ?? 'tomt_resultat');
        sendFullList();
        exit;
    }
    // Lyckades! Ingredienserna läggs till som genererade rader (skrivs om vid
    // nästa generering) och varningsraden för receptet tas bort. Befintliga
    // rader med samma ingrediens slås ihop med (inga dubletter).
    $generatedIds = [];
    foreach (mergeItems($result['items']) as $it) {
        $res = addOrMergeItem($it['ingrediens'], $it['mangd'], $it['enhet'], 'genererad', $it['kategori'] ?? null);
        if (!$res['merged']) {
            $generatedIds[$res['id']] = $it; // S+A-märkning bara för nya rader
        }
    }
    Db::query("DELETE FROM shopping_list WHERE typ = 'info' AND recept_id = ?", [$rid]);
    sendFullList($generatedIds);
    exit;
}

// POST { parse: { recept_id: N, text: "..." } } -> tolka inklistrad
// ingredienstext med Mistral och lägg till raderna som MANUALA rader (de
// bevaras alltså vid framtida genereringar). Används av knappen "Klistra in
// ingredienser" på en varningsrad. Varningsraden för receptet tas bort om
// tolkningen lyckas.
if (isset($data['parse']) && is_array($data['parse'])) {
    $rid = (int) ($data['parse']['recept_id'] ?? 0);
    $text = trim((string) ($data['parse']['text'] ?? ''));
    if ($rid <= 0 || $text === '') {
        http_response_code(422);
        echo json_encode(['error' => 'recept_id och text måste anges']);
        exit;
    }
    $recipe = Db::query('SELECT receptid, Namn FROM recept WHERE receptid = ?', [$rid])->fetch();
    if (!$recipe) {
        http_response_code(404);
        echo json_encode(['error' => 'Receptet finns inte']);
        exit;
    }
    $apiKey = env('MISTRAL_API_KEY', '');
    if ($apiKey === '') {
        http_response_code(502);
        echo json_encode(['error' => 'MISTRAL_API_KEY saknas i .env']);
        exit;
    }
    // Egen systemprompt: här ska AI:n tolka fri text, inte extrahera från
    // ett recept med sidtext.
    $system = 'Tolka användarens ingredienstext till en strukturerad ingredienslista. '
        . 'Svara ENDAST med JSON på formen '
        . '{"items": [{"ingrediens": "<namn>", "mangd": <tal>, "enhet": "<enhet, t.ex. g, kg, ml, dl, l, tsk, msk, st, paket>", '
        . '"kategori": "<butikskategori>"}]}. '
        . 'Använd SI-liknande enheter (g, ml, st) där det går. Saknas mängd, sätt mangd: 1 och enhet: "st". '
        . 'Sätt "kategori" på varje ingrediens – välj EXAKT ett av dessa värden (butikens avdelning): '
        . implode(', ', Kategorier::ORDNING) . '. '
        . 'Ingen förklaring, bara JSON.';
    $ai = callMistral($apiKey, $text, $system);
    if ($ai['items'] === null) {
        http_response_code(502);
        echo json_encode(['error' => 'Kunde inte tolka ingredienslistan: ' . $ai['error']]);
        exit;
    }
    $items = normalizeAiItems($ai['items'], $rid, $recipe['Namn']);
    if ($items === []) {
        http_response_code(422);
        echo json_encode(['error' => 'Inga ingredienser hittades i texten']);
        exit;
    }
    // Lägg till som manuella rader – befintliga rader med samma ingrediens
    // slås ihop med (inga dubletter). AI:ns kategori följer med.
    foreach ($items as $it) {
        addOrMergeItem($it['ingrediens'], $it['mangd'], $it['enhet'], 'manuell', $it['kategori'] ?? null);
    }
    // Spara den inklistrade texten kopplad till receptet – nästa gång behöver
    // man inte klistra in den igen; den används då vid generering i stället
    // för att hämta receptsidan.
    Db::query(
        'INSERT INTO recept_ingredienslista (recept_id, ingredienser) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE ingredienser = VALUES(ingredienser)',
        [$rid, mb_substr($text, 0, 10000)]
    );
    Db::query("DELETE FROM shopping_list WHERE typ = 'info' AND recept_id = ?", [$rid]);
    sendFullList();
    exit;
}

// --- Vilka recept ska med? (generera/komplettera listan) ---
$receptIds = array_filter(array_map('intval', (array) ($data['recipes'] ?? [])));
if (!empty($data['mealplan'])) {
    $rows = Db::query('SELECT DISTINCT recept_id FROM meal_plan')->fetchAll();
    $receptIds = array_values(array_unique(array_merge($receptIds, array_map(fn($r) => (int) $r['recept_id'], $rows))));
}

// Varningsrader för recept som inte kunde läsas. De sparas som rader med
// typ='info' i shopping_list och visas i både huvudvyn och mobilvyn.
// Varje varning har text + recept_id så att knapparna på raden ("Försök igen",
// "Klistra in ingredienser") vet vilket recept de gäller.
$warnings = [];

if ($receptIds === []) {
    // Tom måltidsplan -> skriv om genererade rader och inforader till
    // ingenting, men BEHÅLL manuellt tillagda rader (typ='manuell').
    Db::query("DELETE FROM shopping_list WHERE typ IN ('genererad', 'info')");
    sendFullList();
    exit;
}

$ph = implode(',', array_fill(0, count($receptIds), '?'));
$recipes = Db::query(
    "SELECT receptid, Namn, URL, notering FROM recept WHERE receptid IN ($ph)",
    $receptIds
)->fetchAll();

// Recept utan giltig URL (t.ex. bara bokreferens eller namn) kan normalt inte
// ge ingredienser via AI – MEN har receptet en SPARAD ingredienslista
// (användaren har klistrat in ingredienser tidigare) används den i stället.
// Resten markeras gråa i måltidsplanen och får en varningsrad här.
$recipesMedKalla = [];
foreach ($recipes as $r) {
    $rid = (int) $r['receptid'];
    $harUrl = preg_match('#^https?://#i', trim((string) $r['URL'])) === 1;
    if ($harUrl || receptSparadLista($rid) !== null) {
        $recipesMedKalla[] = $r;
    } else {
        $warnings[] = [
            'text' => $r['Namn'] . ' kunde inte hämtas pga att receptet saknar URL',
            'recept_id' => $rid,
            'orsak' => 'saknar_url',
        ];
    }
}
$recipes = $recipesMedKalla;

// --- API-nyckel (server-side only) ---
$apiKey = env('MISTRAL_API_KEY', '');
if ($apiKey === '') {
    http_response_code(502);
    echo json_encode(['error' => 'MISTRAL_API_KEY saknas i .env']);
    exit;
}

// --- Anropa Mistral ETT recept i taget (liten kontext = pålitligare svar),
//     sedan slås alla ingredienser ihop server-side ---
// fetchRecipeItems() innehåller all logik för att hämta ETT recepts
// ingredienser – samma funktion används av "Försök igen (40 s)"-knappen.
$rawItems = [];
foreach ($recipes as $r) {
    $rid = (int) $r['receptid'];
    $result = fetchRecipeItems($apiKey, $r, 10);
    if ($result['aiError'] !== null) {
        // AI-anropet misslyckades helt – varna i stället för att tiga
        $warnings[] = ['text' => $r['Namn'] . ' kunde inte hämtas pga ' . $result['aiError'], 'recept_id' => $rid, 'orsak' => 'ai_fel'];
        continue;
    }
    foreach ($result['items'] as $it) {
        $rawItems[] = $it;
    }
    if ($result['items'] === []) {
        // Receptet gav noll ingredienser – förklara varför i en varningsrad.
        // Har sid hämtningen misslyckats (t.ex. botskydd) är det den troliga
        // orsaken; annars hittade AI:n helt enkelt inga ingredienser.
        $reason = $result['pageError'] ?? 'inga ingredienser hittades i receptet';
        $warnings[] = [
            'text' => $r['Namn'] . ' kunde inte hämtas pga ' . $reason,
            'recept_id' => $rid,
            'orsak' => $result['pageOrsak'] ?? 'tomt_resultat',
        ];
    }
}

// --- Slå ihop dubletter: konvertera till basenhet per dimension, summera ---
$merged = mergeItems($rawItems);

// --- Spara listan i shopping_list ---
// Gamla genererade rader och inforader skrivs om (speglar aktuell måltidsplan),
// manuella rader behålls orörda. Plockad-status bevaras per ingrediensnamn.
// (Plockad-mappen måste läsas INNAN de gamla raderna raderas.)
$oldPlockad = [];
foreach (Db::query('SELECT ingrediens, plockad FROM shopping_list')->fetchAll() as $old) {
    $oldPlockad[mb_strtolower($old['ingrediens'])] = (int) $old['plockad'];
}
Db::query("DELETE FROM shopping_list WHERE typ IN ('genererad', 'info')");

// Städa bort eventuella dubletter bland manuella rader (gamla rader som
// skapades innan dubletthanteringen fanns)
consolidateManualDupes();

// Nya genererade rader läggs sist i listan (efter ev. manuella rader).
// Ingredienser som redan finns som manuell rad hoppas över – användarens
// manuella rad gäller, och mängden växer inte vid omgenerering.
$generatedIds = appendItems($merged, 'genererad', $oldPlockad, true);

// Varningsrader sist (typ='info', mängd 0 och tom enhet – de är text, inte varor)
$sortOrder = (int) (Db::query('SELECT COALESCE(MAX(sort_order), 0) AS m FROM shopping_list')->fetch()['m'] ?? 0);
foreach ($warnings as $w) {
    $sortOrder++;
    Db::query(
        "INSERT INTO shopping_list (ingrediens, mangd, enhet, plockad, sort_order, typ, recept_id, orsak) VALUES (?, 0, '', 0, ?, 'info', ?, ?)",
        [mb_substr($w['text'], 0, 100), $sortOrder, $w['recept_id'], $w['orsak']]
    );
}

// Svara med HELA den sparade listan (manuella + genererade + info)
sendFullList($generatedIds);

/**
 * Enhetskonvertering till basenhet per "dimension".
 * Returnerar [basenhet, faktor] eller null om enheten är okänd/okonverterbar.
 */
function unitToBase(string $enhet): ?array
{
    $map = [
        // vikt -> gram
        'g' => ['g', 1.0], 'gram' => ['g', 1.0],
        'hg' => ['g', 100.0], 'hekto' => ['g', 100.0],
        'kg' => ['g', 1000.0], 'kilo' => ['g', 1000.0],
        'mg' => ['g', 0.001],
        // volym -> ml
        'ml' => ['ml', 1.0], 'milliliter' => ['ml', 1.0],
        'cl' => ['ml', 10.0], 'centiliter' => ['ml', 10.0],
        'dl' => ['ml', 100.0], 'deciliter' => ['ml', 100.0],
        'l' => ['ml', 1000.0], 'liter' => ['ml', 1000.0],
        'tsk' => ['ml', 5.0], 'tesked' => ['ml', 5.0],
        'msk' => ['ml', 15.0], 'matsked' => ['ml', 15.0],
        // antal -> st
        'st' => ['st', 1.0], 'styck' => ['st', 1.0], 'pcs' => ['st', 1.0],
        'paket' => ['st', 1.0], 'burk' => ['st', 1.0], 'påse' => ['st', 1.0], 'förp' => ['st', 1.0],
    ];
    return $map[$enhet] ?? null;
}

/**
 * Matchnyckel för dubletthantering: ingrediensnamn (gemener, trimmad) +
 * basenhet. Samma regel överallt – kända enheter konverteras till sin
 * basenhet (g/ml/st), okända enheter matchar bara exakt samma enhet.
 *
 * Returnerar [nyckel, basenhet, faktor] där faktor konverterar en mängd
 * i given enhet till basenheten (t.ex. 2 dl -> faktor 100 -> 200 ml).
 */
function itemKey(string $ingrediens, string $enhet): array
{
    $conv = unitToBase(mb_strtolower(trim($enhet)));
    $base = $conv ? $conv[0] : mb_strtolower(trim($enhet));
    return [mb_strtolower(trim($ingrediens)) . '|' . $base, $base, $conv ? $conv[1] : 1.0];
}

/**
 * Slår ihop ingredienser med samma namn (case-insensitive) om enheterna går
 * att konvertera till samma basenhet. Summerar mängder. Rader som slogs ihop
 * får merged=true och sources[] med ursprungliga värden (S+A i UI).
 */
function mergeItems(array $rawItems): array
{
    // En rad per ingrediensNAMN (gemener). Mängder summeras när enheterna går
    // att konvertera till samma basenhet; vid oförenliga enheter (t.ex. st mot
    // ml) behålls den första radens mängd – hellre det än en dubblett.
    $groups = [];
    foreach ($rawItems as $it) {
        $namn = mb_strtolower(trim($it['ingrediens']));
        [, $base, $faktor] = itemKey($it['ingrediens'], $it['enhet']);
        if (!isset($groups[$namn])) {
            $groups[$namn] = [
                'ingrediens' => $it['ingrediens'],
                'baseEnhet' => $base,
                'summa' => 0.0,
                'sources' => [],
                'kategori' => $it['kategori'] ?? null, // första radens AI-kategori
            ];
        }
        if ($base === $groups[$namn]['baseEnhet']) {
            // Konvertera varje rad med SIN egen enhetsfaktor till basenheten
            $groups[$namn]['summa'] += $it['mangd'] * $faktor;
            $groups[$namn]['sources'][] = [
                'mangd' => $it['mangd'],
                'enhet' => $it['enhet'],
                'recept_id' => $it['recept_id'] ?? null,
                'recept' => $it['recept'] ?? '',
            ];
        }
    }
    $out = [];
    foreach ($groups as $g) {
        $antal = count($g['sources']);
        $out[] = [
            'ingrediens' => $g['ingrediens'],
            'mangd' => round($g['summa'], 3),
            'enhet' => $g['baseEnhet'],
            'merged' => $antal > 1,
            'sources' => $antal > 1 ? $g['sources'] : [],
            'kategori' => $g['kategori'],
        ];
    }
    return $out;
}

/**
 * Hämtar en webbsida och extraherar titel + brödtext (max ~4000 tecken).
 * Samma SSRF-skydd och gränser som i suggest.php.
 *
 * Returnerar ['text' => string, 'error' => ?string, 'orsak' => ?string]:
 * - text  : sidans text ('' om hämtningen misslyckades)
 * - error : kort svensk felorsak om hämtningen misslyckades, annars null.
 *           Felorsaken används till varningsrader (typ='info') i inköpslistan.
 * - orsak : felkategori ('timeout', 'natverk', 'botskydd', 'http', 'curl')
 *           som styr om "Försök igen (40 s)"-knappen ska visas – bara
 *           timeout kan hjälpas av längre timeout.
 *
 * $timeout: total timeout i sekunder (standard 10). "Försök igen"-knappen
 * skickar en längre timeout (t.ex. 40) för sajter som är långsamma.
 */
function fetchPageText(string $url, int $timeout = 10): array
{
    if (!function_exists('curl_init')) {
        return ['text' => '', 'error' => 'curl saknas på servern', 'orsak' => 'curl'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        // Följ redirects (receptsajter redirectar ofta), men bara över
        // http/https – aldrig file:, gopher: etc. (SSRF-skydd)
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        // Standard 10 s (var 5 s – många receptsajter hann inte svara inom
        // den gamla gränsen). Connect-timeout skalas med vid längre timeout.
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => $timeout > 10 ? 10 : 6,
        // Hämta bara första ~100 KB (MAXFILESIZE skulle avbryta stora sidor
        // helt och ge tom kropp – Range ger ett partiellt men användbart svar)
        CURLOPT_RANGE => '0-102400',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $html = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if (!is_string($html) || $html === '') {
        // cURL misslyckades (t.ex. timeout) – översätt till läsbar orsak
        $isTimeout = $curlError !== '' && str_contains($curlError, 'timed out');
        return [
            'text' => '',
            'error' => $isTimeout ? 'timeout när receptsidan hämtades' : 'nätverksfel när receptsidan hämtades',
            'orsak' => $isTimeout ? 'timeout' : 'natverk',
        ];
    }
    if ($status >= 400) {
        // 401/403/429 betyder nästan alltid att sajten blockerar robotar.
        // Svaret kommer DIREKT (inte efter timeout) – längre timeout hjälper
        // alltså inte, därför får dessa orsaken 'botskydd'/'http' och
        // "Försök igen"-knappen visas inte.
        $isBot = in_array($status, [401, 403, 429], true);
        return [
            'text' => '',
            'error' => $isBot ? 'botskydd (HTTP ' . $status . ')' : 'HTTP ' . $status . ' från receptsidan',
            'orsak' => $isBot ? 'botskydd' : 'http',
        ];
    }
    $body = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html);
    $body = strip_tags((string) $body);
    $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5);
    $body = preg_replace('/\s+/u', ' ', $body);
    return ['text' => mb_substr(trim($body), 0, 4000), 'error' => null, 'orsak' => null];
}

/**
 * Anropar Mistral och ber om ingredienslista som strikt JSON:
 * { "items": [ { "ingrediens": "...", "mangd": 2, "enhet": "dl" } ] }
 *
 * Returnerar ['items' => ?array, 'error' => ?string]:
 * - items : ingredienslistan, eller null om anropet/tolkningen misslyckades
 * - error : kort svensk felorsak när items är null, annars null.
 *           Felorsaken används till varningsrader (typ='info') i inköpslistan.
 *
 * $systemPrompt: valfri egen systemprompt (används av "Klistra in
 * ingredienser" som ska tolka fri text i stället för att extrahera ur recept).
 */
function callMistral(string $apiKey, string $context, ?string $systemPrompt = null): array
{
    $system = $systemPrompt ?? 'Du får ett eller flera recept (varje recept börjar med "Recept [id=N]: namn", '
        . 'följt av notering och ev. text från receptsidan). Extrahera ALLE ingredienser med mängd, '
        . 'enhet och vilket recept de kommer från. Svara ENDAST med JSON på formen '
        . '{"items": [{"ingrediens": "<namn>", "mangd": <tal>, "enhet": "<enhet, t.ex. g, kg, ml, dl, l, tsk, msk, st, paket>", '
        . '"recept_id": <id:t på receptet>, "kategori": "<butikskategori>"}]}. '
        . 'Använd alltid SI-liknande enheter (g, ml, st) där det går. Saknas mängd i receptet, sätt mangd: 1 och enhet: "st". '
        . 'Sätt "kategori" på varje ingrediens – välj EXAKT ett av dessa värden (butikens avdelning): '
        . implode(', ', Kategorier::ORDNING) . '. '
        . 'Ingen förklaring, bara JSON.';
    $user = "Recept:\n\n$context";

    $payload = json_encode([
        'model' => 'mistral-small-latest',
        'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ],
        'response_format' => ['type' => 'json_object'],
        'temperature' => 0.1,
        'max_tokens' => 4000,
    ]);

    $ch = curl_init('https://api.mistral.ai/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        CURLOPT_TIMEOUT => 30,
    ]);
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($resp) || $resp === '') {
        return ['items' => null, 'error' => 'AI-anropet misslyckades (nätverksfel eller timeout)'];
    }
    if ($status !== 200) {
        return ['items' => null, 'error' => 'AI-anropet misslyckades (HTTP ' . $status . ')'];
    }
    $decoded = json_decode($resp, true);
    $content = $decoded['choices'][0]['message']['content'] ?? '';
    $parsed = json_decode((string) $content, true);
    if (!is_array($parsed)) {
        return ['items' => null, 'error' => 'AI-svaret kunde inte tolkas'];
    }
    if (!is_array($parsed['items'] ?? null)) {
        return ['items' => null, 'error' => 'AI-svaret saknade ingredienslista'];
    }
    return ['items' => $parsed['items'], 'error' => null];
}

/**
 * Hämtar ingredienser för ETT recept: bygger context (namn + notering +
 * ev. text från receptsidan), hämtar sidan (med SSRF-skydd) och anropar
 * Mistral. Används både vid generering av hela listan och av knappen
 * "Försök igen (40 s)" på en varningsrad.
 *
 * Returnerar [
 *   'items'     => normaliserade råa ingredienser (se normalizeAiItems),
 *   'pageError' => ?string – orsak om receptsidan inte kunde hämtas,
 *   'pageOrsak' => ?string – felkategori för pageError (timeout, botskydd,
 *                  http, natverk, blockerad, saknar_url, curl),
 *   'aiError'   => ?string – orsak om AI-anropet misslyckades helt,
 * ]
 * 'items' är tom array om receptet inte gav några ingredienser.
 */
/**
 * Hämtar användarens sparade ingredienslista för ett recept (tabellen
 * recept_ingredienslista), eller null om det inte finns någon sparad lista.
 *
 * Resultatet cachas per anrop (statisk variabel) eftersom funktionen kan
 * anropas flera gånger för samma recept under en generering.
 */
function receptSparadLista(int $rid): ?string
{
    static $cache = [];
    if (array_key_exists($rid, $cache)) {
        return $cache[$rid];
    }
    $row = Db::query('SELECT ingredienser FROM recept_ingredienslista WHERE recept_id = ?', [$rid])->fetch();
    $text = $row ? trim((string) $row['ingredienser']) : '';
    return $cache[$rid] = ($text !== '' ? $text : null);
}

function fetchRecipeItems(string $apiKey, array $r, int $timeout): array
{
    $rid = (int) $r['receptid'];
    $part = 'Recept [id=' . $rid . ']: ' . $r['Namn'] . "\nNotering: " . ($r['notering'] ?: '-');
    $url = trim((string) $r['URL']);
    $pageError = null;
    $pageOrsak = null;

    // Sparad ingredienslista (användaren har klistrat in ingredienser för
    // receptet tidigare) har FÖRETRÄDE – då behöver receptsidan inte hämtas
    // alls. Snabbare, och fungerar även när sajten har botskydd eller när
    // receptet saknar URL.
    $sparad = receptSparadLista($rid);
    if ($sparad !== null) {
        $part .= "\nIngredienser (användarens sparade lista):\n" . $sparad;
    } elseif (preg_match('#^https?://#i', $url) === 1) {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        // Samma SSRF-skydd som suggest.php: blockera privata/reserverade adresser
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $page = fetchPageText($url, $timeout);
            $pageError = $page['error'];
            $pageOrsak = $page['orsak'];
            if ($page['text'] !== '') {
                $part .= "\nIngredienser från sidan:\n" . $page['text'];
            }
        } else {
            $pageError = 'adressen är blockerad (privat nätverk)';
            $pageOrsak = 'blockerad';
        }
    } else {
        // Ingen URL och ingen sparad lista – AI:n får bara namn + notering
        // att gå på (noteringen kan innehålla ingredienser).
        $pageError = 'att receptet saknar URL';
        $pageOrsak = 'saknar_url';
    }
    $ai = callMistral($apiKey, $part);
    if ($ai['items'] === null) {
        return ['items' => [], 'pageError' => $pageError, 'pageOrsak' => $pageOrsak, 'aiError' => $ai['error']];
    }
    return [
        'items' => normalizeAiItems($ai['items'], $rid, $r['Namn']),
        'pageError' => $pageError,
        'pageOrsak' => $pageOrsak,
        'aiError' => null,
    ];
}

/**
 * Normaliserar AI:ns råa ingredienssvar: kastar rader utan ingrediensnamn,
 * sätter standard 1 st på saknad/ogiltig mängd och liten bokstav på enhet.
 * recept_id sätts alltid server-side – vi vet vilket recept anropet gällde.
 * kategori normaliseras mot Kategorier::ORDNING (null om AI:n hittade på
 * något eget – då tar nyckelordsmappningen över vid lagring).
 */
function normalizeAiItems(array $aiItems, int $rid, string $receptNamn): array
{
    $items = [];
    foreach ($aiItems as $it) {
        $ing = trim((string) ($it['ingrediens'] ?? ''));
        if ($ing === '') {
            continue; // bara rader helt utan ingrediens kastas
        }
        // Saknas mängd/enhet (AI svarar ibland null) -> standard 1 st så raden
        // inte försvinner från inköpslistan
        $mangd = is_numeric($it['mangd'] ?? null) ? (float) $it['mangd'] : 1.0;
        if ($mangd <= 0) {
            $mangd = 1.0;
        }
        $enhet = mb_strtolower(trim((string) ($it['enhet'] ?? '')));
        $items[] = [
            'ingrediens' => $ing,
            'mangd' => $mangd,
            'enhet' => $enhet ?: 'st',
            'recept_id' => $rid,
            'recept' => $receptNamn,
            'kategori' => Kategorier::normalisera(isset($it['kategori']) ? (string) $it['kategori'] : null),
        ];
    }
    return $items;
}

/**
 * Lägger till ingrediensrader sist i shopping_list (efter befintliga rader).
 * Plockad-status bevaras per ingrediensnamn. Returnerar [id => rad-data] för
 * de infogade raderna (används för S+A-märkningen i JSON-svaret).
 *
 * $oldPlockad: valfri färdigbyggd mapp ingrediensnamn => plockad. Måste
 * skickas in av genereringen som raderar gamla rader FÖRST (annars går
 * plockad-status förlorad).
 *
 * $skipManualMatches: vid generering – hoppa över ingredienser som redan
 * finns som MANUELL rad. Användarens manuella rad gäller då, och mängden
 * växer inte vid varje omgenerering (annars skulle AI:ns mängd läggas ovanpå
 * om och om igen).
 */
function appendItems(array $items, string $typ, ?array $oldPlockad = null, bool $skipManualMatches = false): array
{
    if ($oldPlockad === null) {
        $oldPlockad = [];
        foreach (Db::query('SELECT ingrediens, plockad FROM shopping_list')->fetchAll() as $old) {
            $oldPlockad[mb_strtolower($old['ingrediens'])] = (int) $old['plockad'];
        }
    }
    $sortOrder = (int) (Db::query('SELECT COALESCE(MAX(sort_order), 0) AS m FROM shopping_list')->fetch()['m'] ?? 0);
    $ids = [];
    foreach ($items as $it) {
        if ($skipManualMatches && manualRowExists($it['ingrediens'])) {
            continue; // finns redan som manuell rad – skapa ingen dubblett
        }
        $plockad = $oldPlockad[mb_strtolower($it['ingrediens'])] ?? 0;
        $sortOrder++;
        Db::query(
            'INSERT INTO shopping_list (ingrediens, mangd, enhet, plockad, sort_order, typ, kategori) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $it['ingrediens'], $it['mangd'], $it['enhet'], $plockad, $sortOrder, $typ,
                Kategorier::kategoriFor($it['ingrediens'], $it['kategori'] ?? null),
            ]
        );
        $ids[Db::lastInsertId()] = $it;
    }
    return $ids;
}

/**
 * Finns ingrediensen redan som manuell rad? Matchar på NAMN (gemener,
 * trimmad) – oavsett enhet – så att genererade rader aldrig skapar en
 * dubblett bredvid en manuell rad med samma namn.
 */
function manualRowExists(string $ingrediens): bool
{
    $namn = mb_strtolower(trim($ingrediens));
    foreach (Db::query("SELECT ingrediens FROM shopping_list WHERE typ = 'manuell'")->fetchAll() as $row) {
        if (mb_strtolower(trim($row['ingrediens'])) === $namn) {
            return true;
        }
    }
    return false;
}

/**
 * Lägg till EN ingrediensrad – eller slå ihop med befintlig rad om samma
 * ingrediensNAMN redan finns. Så skapas aldrig dubletter när saker läggs
 * till (manuellt formulär, inklistrad text, "Försök igen").
 *
 * Regler (samma överallt – en rad per ingrediensnamn):
 * - Samma namn + enhet som går att konvertera till samma basenhet:
 *   mängderna SUMMERAS i basenheten (t.ex. 1 msk + 0,5 msk olja = 22,5 ml).
 * - Samma namn men oförenlig enhet (t.ex. st mot ml): går inte att summera –
 *   då vinner den NYA inmatningen (radens mängd/enhet ersätts).
 * - Eventuella andra rader med samma namn städas alltid bort.
 * - "Manuell" vinner som typ: en rad som fått manuellt innehåll behåller
 *   typ='manuell' så att den inte raderas vid nästa generering.
 *
 * Returnerar ['id' => radens id, 'merged' => true om den slogs ihop med en
 * befintlig rad].
 */
function addOrMergeItem(string $ingrediens, float $mangd, string $enhet, string $typ, ?string $aiKategori = null): array
{
    [$key, $base, $faktor] = itemKey($ingrediens, $enhet);
    $namn = mb_strtolower(trim($ingrediens));

    // Hämta alla befintliga rader (ej info/varningar) med samma namn
    $summierbara = []; // samma basenhet – går att summera
    $oforenliga = [];  // samma namn men annan basenhet
    foreach (Db::query("SELECT id, ingrediens, mangd, enhet, typ, kategori FROM shopping_list WHERE typ != 'info' ORDER BY sort_order ASC, id ASC")->fetchAll() as $row) {
        if (mb_strtolower(trim($row['ingrediens'])) !== $namn) {
            continue;
        }
        [$rowKey, $rowBase, $rowFaktor] = itemKey($row['ingrediens'], $row['enhet']);
        $post = [
            'id' => (int) $row['id'],
            'summa' => (float) $row['mangd'] * $rowFaktor,
            'typ' => $row['typ'],
            'kategori' => $row['kategori'] !== null ? (string) $row['kategori'] : null,
        ];
        if ($rowKey === $key) {
            $summierbara[] = $post;
        } else {
            $oforenliga[] = $post;
        }
    }

    if ($summierbara === [] && $oforenliga === []) {
        // Ingen match – vanlig insert sist i listan
        $sortOrder = (int) (Db::query('SELECT COALESCE(MAX(sort_order), 0) AS m FROM shopping_list')->fetch()['m'] ?? 0);
        Db::query(
            'INSERT INTO shopping_list (ingrediens, mangd, enhet, plockad, sort_order, typ, kategori) VALUES (?, ?, ?, 0, ?, ?, ?)',
            [$ingrediens, $mangd, $enhet, $sortOrder + 1, $typ, Kategorier::kategoriFor($ingrediens, $aiKategori)]
        );
        return ['id' => Db::lastInsertId(), 'merged' => false];
    }

    if ($summierbara !== []) {
        // Summera alla summierbara rader + den nya mängden i den första
        $forsta = array_shift($summierbara);
        $nyMangd = round($forsta['summa'] + $mangd * $faktor, 3);
        $nyEnhet = $base;
        $overskott = array_merge($summierbara, $oforenliga);
    } else {
        // Bara oförenliga enheter finns – nya inmatningen vinner
        $forsta = array_shift($oforenliga);
        $nyMangd = $mangd;
        $nyEnhet = $enhet;
        $overskott = $oforenliga;
    }

    $nyTyp = ($typ === 'manuell' || $forsta['typ'] === 'manuell') ? 'manuell' : 'genererad';
    foreach ($overskott as $m) {
        if ($m['typ'] === 'manuell') {
            $nyTyp = 'manuell';
        }
        Db::query('DELETE FROM shopping_list WHERE id = ?', [$m['id']]);
    }

    // Kategori: behåll radens befintliga, men uppgradera om den saknas/är
    // "Övrigt" och den nya inmatningen har en bättre (AI eller nyckelord)
    $nyKategori = $forsta['kategori'];
    $incoming = Kategorier::kategoriFor($ingrediens, $aiKategori);
    if (($nyKategori === null || $nyKategori === 'Övrigt') && $incoming !== 'Övrigt') {
        $nyKategori = $incoming;
    }
    $nyKategori = $nyKategori ?? 'Övrigt';

    Db::query(
        'UPDATE shopping_list SET mangd = ?, enhet = ?, typ = ?, kategori = ? WHERE id = ?',
        [$nyMangd, $nyEnhet, $nyTyp, $nyKategori, $forsta['id']]
    );
    return ['id' => $forsta['id'], 'merged' => true];
}

/**
 * Städar bort dubletter bland MANUALA rader: rader med samma ingrediensnamn
 * slås ihop till en rad. Mängder summeras när enheterna går att jämföra;
 * vid oförenliga enheter behålls den första radens mängd. Körs vid
 * generering så att gamla dubletter (skapade innan dubletthanteringen
 * fanns) försvinner. Idempotent – efter första städningen finns inga
 * dubbletter kvar.
 */
function consolidateManualDupes(): void
{
    $groups = [];
    foreach (Db::query("SELECT id, ingrediens, mangd, enhet FROM shopping_list WHERE typ = 'manuell' ORDER BY sort_order ASC, id ASC")->fetchAll() as $row) {
        $namn = mb_strtolower(trim($row['ingrediens']));
        [, $base, $faktor] = itemKey($row['ingrediens'], $row['enhet']);
        if (!isset($groups[$namn])) {
            $groups[$namn] = ['base' => $base, 'rows' => []];
        }
        $groups[$namn]['rows'][] = ['id' => (int) $row['id'], 'base' => $base, 'summa' => (float) $row['mangd'] * $faktor];
    }
    foreach ($groups as $g) {
        if (count($g['rows']) < 2) {
            continue; // ingen dubblett
        }
        $forsta = array_shift($g['rows']);
        $summa = $forsta['summa'];
        foreach ($g['rows'] as $r) {
            if ($r['base'] === $g['base']) {
                $summa += $r['summa']; // summerbar enhet
            }
            // Oförenlig enhet: mängden kan inte summeras – raden tas ändå
            // bort så att ingen dubblett finns kvar (första raden vinner)
            Db::query('DELETE FROM shopping_list WHERE id = ?', [$r['id']]);
        }
        Db::query(
            'UPDATE shopping_list SET mangd = ?, enhet = ? WHERE id = ?',
            [round($summa, 3), $g['base'], $forsta['id']]
        );
    }
}

/**
 * Skapar eller uppdaterar varningsraden (typ='info') för ett recept.
 * Används när "Försök igen" misslyckas – raden får då den nya felorsaken
 * och felkategorin (som styr om "Försök igen"-knappen visas igen).
 */
function upsertInfoRow(int $rid, string $text, string $orsak): void
{
    $text = mb_substr($text, 0, 100);
    $existing = Db::query("SELECT id FROM shopping_list WHERE typ = 'info' AND recept_id = ?", [$rid])->fetch();
    if ($existing) {
        Db::query('UPDATE shopping_list SET ingrediens = ?, orsak = ? WHERE id = ?', [$text, $orsak, (int) $existing['id']]);
        return;
    }
    $sortOrder = (int) (Db::query('SELECT COALESCE(MAX(sort_order), 0) AS m FROM shopping_list')->fetch()['m'] ?? 0);
    Db::query(
        "INSERT INTO shopping_list (ingrediens, mangd, enhet, plockad, sort_order, typ, recept_id, orsak) VALUES (?, 0, '', 0, ?, 'info', ?, ?)",
        [$text, $sortOrder + 1, $rid, $orsak]
    );
}

/**
 * Skriver ut HELA den sparade listan som JSON-svar (manuella + genererade +
 * info-rader), så att huvudvyn visar samma sak som mobilvyn.
 * Rader vars id finns i $generatedIds får behålla sin merged/sources-
 * information (S+A-märkningen i UI).
 */
function sendFullList(array $generatedIds = []): void
{
    $items = storedItems();
    foreach ($items as &$row) {
        if (isset($generatedIds[$row['id']])) {
            $row['merged'] = $generatedIds[$row['id']]['merged'] ?? false;
            $row['sources'] = $generatedIds[$row['id']]['sources'] ?? [];
        }
    }
    unset($row);
    echo json_encode(['items' => $items]);
}
