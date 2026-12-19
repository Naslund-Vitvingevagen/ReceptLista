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
