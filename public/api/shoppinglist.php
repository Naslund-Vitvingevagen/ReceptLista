<?php
// public/api/shoppinglist.php
// POST { "recipes": [id, ...] } eller { "mealplan": true }
// -> hämtar recepten (namn, URL, notering, ev. sidtext), anropar Mistral
//    server-side och bygger en inköpslista: dublett-ingredienser slås ihop
//    (efter enhetskonvertering) och summeras. Sammanslagna rader får
//    merged=true och sources[] med ursprungliga värden (S+A i UI).
// Svar: 200 { "items": [ { ingrediens, mangd, enhet, merged, sources: [...] } ] }

$appRoot = dirname(__DIR__, 2);
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/webapps/receptdb';
}
require $appRoot . '/bootstrap.php';

use App\Db;

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}

/**
 * Returnerar den sparade inköpslistan (tabellen shopping_list) som JSON.
 * Detta är källan till sanning för mobilsidan (poll var 15:e sekund).
 */
function storedItems(): array
{
    $rows = Db::query(
        'SELECT id, ingrediens, mangd, enhet, plockad, plockar_client, sort_order FROM shopping_list ORDER BY sort_order ASC, id ASC'
    )->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['mangd'] = (float) $row['mangd'];
        $row['plockad'] = (int) $row['plockad'];
        $row['sort_order'] = (int) $row['sort_order'];
        $row['plockar_client'] = $row['plockar_client'] !== null ? (string) $row['plockar_client'] : null;
    }
    unset($row);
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

// POST { add: { ingrediens, mangd, enhet } } -> lägg till en rad manuellt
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
    $maxOrder = (int) (Db::query('SELECT COALESCE(MAX(sort_order), 0) AS m FROM shopping_list')->fetch()['m'] ?? 0);
    Db::query(
        'INSERT INTO shopping_list (ingrediens, mangd, enhet, plockad, sort_order) VALUES (?, ?, ?, 0, ?)',
        [$ing, $mangd, $enhet, $maxOrder + 1]
    );
    echo json_encode(['items' => storedItems()]);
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

// --- Vilka recept ska med? (generera ny lista) ---
$receptIds = array_filter(array_map('intval', (array) ($data['recipes'] ?? [])));
if (!empty($data['mealplan'])) {
    $rows = Db::query('SELECT DISTINCT recept_id FROM meal_plan')->fetchAll();
    $receptIds = array_values(array_unique(array_merge($receptIds, array_map(fn($r) => (int) $r['recept_id'], $rows))));
}
if ($receptIds === []) {
    // Tom måltidsplan -> töm listan och svara tom
    Db::query('DELETE FROM shopping_list');
    echo json_encode(['items' => []]);
    exit;
}

$ph = implode(',', array_fill(0, count($receptIds), '?'));
$recipes = Db::query(
    "SELECT receptid, Namn, URL, notering FROM recept WHERE receptid IN ($ph)",
    $receptIds
)->fetchAll();

// Filtrera bort recept utan giltig URL (t.ex. bara bokreferens eller namn).
// Dessa kan inte ge ingredienser via AI och markeras i stället gråa i
// måltidsplanen – användaren måste lägga till ingredienserna manuellt.
$recipes = array_values(array_filter($recipes, function ($r) {
    return preg_match('#^https?://#i', trim((string) $r['URL'])) === 1;
}));

// --- API-nyckel (server-side only) ---
$apiKey = env('MISTRAL_API_KEY', '');
if ($apiKey === '') {
    http_response_code(502);
    echo json_encode(['error' => 'MISTRAL_API_KEY saknas i .env']);
    exit;
}

// --- Anropa Mistral ETT recept i taget (liten kontext = pålitligare svar),
//     sedan slås alla ingredienser ihop server-side ---
$rawItems = [];
foreach ($recipes as $r) {
    $rid = (int) $r['receptid'];
    $part = 'Recept [id=' . $rid . ']: ' . $r['Namn'] . "\nNotering: " . ($r['notering'] ?: '-');
    $url = trim((string) $r['URL']);
    if (preg_match('#^https?://#i', $url)) {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        // Samma SSRF-skydd som suggest.php: blockera privata/reserverade adresser
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $pageText = fetchPageText($url);
            if ($pageText !== '') {
                $part .= "\nIngredienser från sidan:\n" . $pageText;
            }
        }
    }
    $ai = callMistral($apiKey, $part);
    if (!is_array($ai['items'] ?? null)) {
        continue; // hoppa över recept vars AI-svar är ogiltigt
    }
    foreach ($ai['items'] as $it) {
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
        // recept_id sätts alltid server-side – vi vet vilket recept anropet gällde
        $rawItems[] = [
            'ingrediens' => $ing,
            'mangd' => $mangd,
            'enhet' => $enhet ?: 'st',
            'recept_id' => $rid,
            'recept' => $r['Namn'],
        ];
    }
}

// --- Slå ihop dubletter: konvertera till basenhet per dimension, summera ---
$merged = mergeItems($rawItems);

// --- Spara listan i shopping_list (plockad-status bevaras per ingrediens) ---
$oldPlockad = [];
foreach (Db::query('SELECT ingrediens, plockad FROM shopping_list')->fetchAll() as $old) {
    $oldPlockad[mb_strtolower($old['ingrediens'])] = (int) $old['plockad'];
}
Db::query('DELETE FROM shopping_list');
foreach ($merged as $i => $it) {
    $plockad = $oldPlockad[mb_strtolower($it['ingrediens'])] ?? 0;
    Db::query(
        'INSERT INTO shopping_list (ingrediens, mangd, enhet, plockad, sort_order) VALUES (?, ?, ?, ?, ?)',
        [$it['ingrediens'], $it['mangd'], $it['enhet'], $plockad, $i]
    );
    $it['id'] = Db::lastInsertId();
    $it['plockad'] = $plockad;
    $merged[$i] = $it;
}

echo json_encode(['items' => $merged]);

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
 * Slår ihop ingredienser med samma namn (case-insensitive) om enheterna går
 * att konvertera till samma basenhet. Summerar mängder. Rader som slogs ihop
 * får merged=true och sources[] med ursprungliga värden (S+A i UI).
 */
function mergeItems(array $rawItems): array
{
    $groups = []; // nyckel: namn|basenhet
    foreach ($rawItems as $it) {
        $conv = unitToBase($it['enhet']);
        $key = $conv
            ? mb_strtolower($it['ingrediens']) . '|' . $conv[0]
            : mb_strtolower($it['ingrediens']) . '|' . $it['enhet']; // okänd enhet: bara exakt samma enhet slås ihop
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'ingrediens' => $it['ingrediens'],
                'baseEnhet' => $conv ? $conv[0] : $it['enhet'],
                'summa' => 0.0,
                'sources' => [],
            ];
        }
        // Konvertera varje rad med SIN egen enhetsfaktor till basenheten
        $groups[$key]['summa'] += $it['mangd'] * ($conv ? $conv[1] : 1.0);
        $groups[$key]['sources'][] = [
            'mangd' => $it['mangd'],
            'enhet' => $it['enhet'],
            'recept_id' => $it['recept_id'] ?? null,
            'recept' => $it['recept'] ?? '',
        ];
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
        ];
    }
    return $out;
}

/**
 * Hämtar en webbsida och extraherar titel + brödtext (max ~4000 tecken).
 * Samma SSRF-skydd och gränser som i suggest.php.
 */
function fetchPageText(string $url): string
{
    if (!function_exists('curl_init')) {
        return '';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        // Följ redirects (receptsajter redirectar ofta), men bara över
        // http/https – aldrig file:, gopher: etc. (SSRF-skydd)
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        // Hämta bara första ~100 KB (MAXFILESIZE skulle avbryta stora sidor
        // helt och ge tom kropp – Range ger ett partiellt men användbart svar)
        CURLOPT_RANGE => '0-102400',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $html = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($html) || $html === '' || $status >= 400) {
        return '';
    }
    $body = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html);
    $body = strip_tags((string) $body);
    $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5);
    $body = preg_replace('/\s+/u', ' ', $body);
    return mb_substr(trim($body), 0, 4000);
}

/**
 * Anropar Mistral och ber om ingredienslista som strikt JSON:
 * { "items": [ { "ingrediens": "...", "mangd": 2, "enhet": "dl" } ] }
 */
function callMistral(string $apiKey, string $context): ?array
{
    $system = 'Du får ett eller flera recept (varje recept börjar med "Recept [id=N]: namn", '
        . 'följt av notering och ev. text från receptsidan). Extrahera ALLE ingredienser med mängd, '
        . 'enhet och vilket recept de kommer från. Svara ENDAST med JSON på formen '
        . '{"items": [{"ingrediens": "<namn>", "mangd": <tal>, "enhet": "<enhet, t.ex. g, kg, ml, dl, l, tsk, msk, st, paket>", '
        . '"recept_id": <id:t på receptet>}]}. '
        . 'Använd alltid SI-liknande enheter (g, ml, st) där det går. Saknas mängd i receptet, sätt mangd: 1 och enhet: "st". '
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
    if (!is_string($resp) || $status !== 200) {
        return null;
    }
    $decoded = json_decode($resp, true);
    $content = $decoded['choices'][0]['message']['content'] ?? '';
    $parsed = json_decode((string) $content, true);
    return is_array($parsed) ? $parsed : null;
}
