<?php
// public/api/suggest.php
// POST { "url": "https://..." } -> { "Namn": "...", "tags": [id,...], "source": "page|url|none" }
//
// TUNT SKAL: all logik ligger i App\Suggest (src/Suggest.php) så att den kan
// enhetstestas med mockade HTTP-anrop (se tests/SuggestTest.php) – ändra
// logik DÄR, inte här.
// API-nyckeln läses server-side från env (MISTRAL_API_KEY) - aldrig i klienten.
// Detta endpoint skriver ALDRIG till databasen (endast läsning av taggar).

$appRoot = dirname(__DIR__, 2);
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/webapps/receptdb';
}
require $appRoot . '/bootstrap.php';

use App\Suggest;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}
$url = trim((string) ($data['url'] ?? ''));

$result = Suggest::handle($url);
http_response_code($result['status']);
echo json_encode($result['body']);
