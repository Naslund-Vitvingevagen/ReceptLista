<?php
// public/api/receptingredienser.php
// Resurs: användarens SPARADE ingredienslista per recept (råtext).
//
// Bakgrund: vissa receptsajter blockerar automatisk hämtning (botskydd).
// Då kan användaren klistra in ingredienserna manuellt – texten sparas här,
// kopplad till receptet, så att den används vid nästa "Skapa inköpslista"
// i stället för att hämta receptsidan. Listan kan visas/ändras/raderas via
// popupen på receptets rad i huvudvyn ("Ingredienslista").
//
// GET    ?recept_id=N               -> 200 { recept_id, ingredienser, finns, uppdaterad }
// PUT/POST { recept_id, ingredienser } -> 200 { recept_id, sparad: true } (upsert)
//                                          422 vid tom text, max 10 000 tecken sparas
// POST { recept_id, hamta: true }   -> hämta ingredienser med Mistral AI via receptets
//                                          URL (används av popupen när ingen sparad
//                                          lista finns). 200 { recept_id, ingredienser,
//                                          hamtad: true } vid lyckad hämtning, eller
//                                          200 { ..., hamtad: false, kalla: 'sparad' }
//                                          om listan redan fanns. Vid misslyckande
//                                          422/502 { error, orsak } – klienten visar
//                                          feltexten i ingredienslistan (textfältet).
//                                          Hämtad text sparas ALDRIG automatiskt –
//                                          användaren granskar och klickar Spara.
// DELETE ?recept_id=N               -> 200 { recept_id, raderad: true }
// Ogiltigt recept_id ger 400 och ett recept som inte finns ger 404.

// Hitta app-roten: lokalt är det projektroten, på NAS:en ligger koden
// utanför webroten i /volume1/webapps/receptdb
$appRoot = dirname(__DIR__, 2);
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/webapps/receptdb';
}
require $appRoot . '/bootstrap.php';

use App\Db;
use App\ReceptIngredienser;

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

// Receptet måste finnas – annars 404
function receptMasteFinnas(int $rid): void
{
    if ($rid <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt recept_id']);
        exit;
    }
    $exists = Db::query('SELECT receptid FROM recept WHERE receptid = ?', [$rid])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Receptet finns inte']);
        exit;
    }
}

if ($method === 'GET') {
    $rid = (int) ($_GET['recept_id'] ?? 0);
    receptMasteFinnas($rid);
    $row = Db::query('SELECT ingredienser, uppdaterad FROM recept_ingredienslista WHERE recept_id = ?', [$rid])->fetch();
    echo json_encode([
        'recept_id' => $rid,
        'ingredienser' => $row ? (string) $row['ingredienser'] : '',
        'finns' => $row !== false && trim((string) $row['ingredienser']) !== '',
        'uppdaterad' => $row ? (string) $row['uppdaterad'] : null,
    ]);
    exit;
}

if ($method === 'PUT' || $method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    // --- Hämta ingredienser med AI via receptlänken (popupen, ingen sparad lista) ---
    if (!empty($data['hamta'])) {
        $rid = (int) ($data['recept_id'] ?? 0);
        receptMasteFinnas($rid);

        // Redan sparad lista? Returnera den direkt – ingen AI-kostnad i onödan.
        $sparad = ReceptIngredienser::receptSparadLista($rid);
        if ($sparad !== null) {
            echo json_encode(['recept_id' => $rid, 'ingredienser' => $sparad, 'hamtad' => false, 'kalla' => 'sparad']);
            exit;
        }

        $recipe = Db::query('SELECT receptid, Namn, URL, notering FROM recept WHERE receptid = ?', [$rid])->fetch();

        // Utan giltig URL kan inget hämtas "genom länken". Svara tidigt så att
        // AI:n inte gissar ingredienser utifrån bara receptnamnet (hallucinationsrisk).
        $url = trim((string) $recipe['URL']);
        if (preg_match('#^https?://#i', $url) !== 1) {
            http_response_code(422);
            echo json_encode([
                'error' => 'Receptet saknar URL – ingredienser kan inte hämtas automatiskt. Klistra in dem manuellt i stället.',
                'orsak' => 'saknar_url',
            ]);
            exit;
        }

        $apiKey = env('MISTRAL_API_KEY', '');
        if ($apiKey === '') {
            http_response_code(502);
            echo json_encode(['error' => 'MISTRAL_API_KEY saknas i .env – AI-hämtning är inte konfigurerad', 'orsak' => 'ai_fel']);
            exit;
        }

        $result = ReceptIngredienser::fetchRecipeItems($apiKey, $recipe, 15);

        if ($result['aiError'] !== null) {
            http_response_code(502);
            echo json_encode(['error' => $result['aiError'], 'orsak' => 'ai_fel']);
            exit;
        }
        // Receptsidan kunde inte hämtas (botskydd, timeout, HTTP-fel …): visa
        // felet i stället för att visa AI:ns gissningar utifrån bara namnet.
        if ($result['pageError'] !== null) {
            http_response_code(422);
            echo json_encode([
                'error' => 'Kunde inte hämta receptsidan: ' . $result['pageError'] . '. Klistra in ingredienserna manuellt i stället.',
                'orsak' => $result['pageOrsak'] ?? 'http',
            ]);
            exit;
        }
        if ($result['items'] === []) {
            http_response_code(422);
            echo json_encode(['error' => 'Inga ingredienser hittades i receptet', 'orsak' => 'tomt_resultat']);
            exit;
        }

        // Formatera strukturerade items till redigerbar råtext (en rad per
        // ingrediens, t.ex. "400 g rigatoni"). Mängd utan onödiga decimaler.
        $lines = [];
        foreach ($result['items'] as $it) {
            $mangd = (float) $it['mangd'];
            $mangdText = ($mangd == (int) $mangd)
                ? (string) (int) $mangd
                : rtrim(rtrim(number_format($mangd, 2, '.', ''), '0'), '.');
            $lines[] = trim($mangdText . ' ' . $it['enhet'] . ' ' . $it['ingrediens']);
        }
        echo json_encode([
            'recept_id' => $rid,
            'ingredienser' => implode("\n", $lines),
            'hamtad' => true,
            'kalla' => 'ai',
        ]);
        exit;
    }

    $rid = (int) ($data['recept_id'] ?? 0);
    receptMasteFinnas($rid);
    $text = trim((string) ($data['ingredienser'] ?? ''));
    if ($text === '') {
        http_response_code(422);
        echo json_encode(['error' => 'Ingredienslistan får inte vara tom (använd Radera för att ta bort den)']);
        exit;
    }
    // Max 10 000 tecken – TEXT-kolumnen rymmer 65 535 men vi håller det sansat
    $text = mb_substr($text, 0, 10000);
    Db::query(
        'INSERT INTO recept_ingredienslista (recept_id, ingredienser) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE ingredienser = VALUES(ingredienser)',
        [$rid, $text]
    );
    echo json_encode(['recept_id' => $rid, 'sparad' => true]);
    exit;
}

if ($method === 'DELETE') {
    $rid = (int) ($_GET['recept_id'] ?? 0);
    receptMasteFinnas($rid);
    Db::query('DELETE FROM recept_ingredienslista WHERE recept_id = ?', [$rid]);
    echo json_encode(['recept_id' => $rid, 'raderad' => true]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
