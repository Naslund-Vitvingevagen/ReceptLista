<?php
// public/api/mealplan.php
// GET    - lista över måltidsplanen (recept + plan_datum), senaste datum sist eller först enligt sort
// POST   - lägg till recept i måltidsplanen {recept_id, plan_datum?} -> 201 (plan_datum default: idag)
// DELETE - ta bort en planerad förekomst (?id=<recept_id>&datum=<YYYY-MM-DD>) -> 200
// DELETE utan id/datum raderar HELA måltidsplanen OCH hela inköpslistan
// (shopping_list) – inköpslistan bygger på måltidsplanen.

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

if ($method === 'GET') {
    // Lista måltidsplanen med receptinfo, sorterad på plan_datum
    $rows = Db::query(
        'SELECT mp.recept_id, mp.plan_datum, r.Namn, r.URL, r.betyg
         FROM meal_plan mp
         JOIN recept r ON r.receptid = mp.recept_id
         ORDER BY mp.plan_datum ASC, r.Namn ASC'
    )->fetchAll();
    foreach ($rows as &$row) {
        $row['recept_id'] = (int) $row['recept_id'];
        $row['betyg'] = (int) $row['betyg'];
    }
    unset($row);
    echo json_encode(['mealplan' => $rows]);
    exit;
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    $receptId = (int) ($data['recept_id'] ?? 0);
    // plan_datum är valfritt – default är dagens datum (lokal tid på servern)
    $planDatum = trim((string) ($data['plan_datum'] ?? ''));
    if ($planDatum === '') {
        $planDatum = date('Y-m-d');
    }
    // Validera datumformat strikt (YYYY-MM-DD)
    $dt = DateTime::createFromFormat('Y-m-d', $planDatum);
    if ($receptId <= 0 || !$dt || $dt->format('Y-m-d') !== $planDatum) {
        http_response_code(422);
        echo json_encode(['error' => 'Ogiltigt recept_id eller plan_datum (ska vara YYYY-MM-DD)']);
        exit;
    }
    // Receptet måste finnas
    $exists = Db::query('SELECT receptid FROM recept WHERE receptid = ?', [$receptId])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Receptet finns inte']);
        exit;
    }
    // INSERT IGNORE: samma recept + samma datum kan inte läggas två gånger
    Db::query(
        'INSERT IGNORE INTO meal_plan (recept_id, plan_datum) VALUES (?, ?)',
        [$receptId, $planDatum]
    );
    http_response_code(201);
    echo json_encode(['recept_id' => $receptId, 'plan_datum' => $planDatum]);
    exit;
}

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    $datum = trim((string) ($_GET['datum'] ?? ''));
    // Utan id/datum: radera HELA måltidsplanen (spec 006, "Radera Måltidsplan").
    // Hela inköpslistan raderas också – den bygger på måltidsplanen och ska
    // inte leva vidare utan den. (Enskilda borttagna recept påverkar däremot
    // inte listan; den uppdateras nästa gång "Skapa inköpslista" klickas.)
    if ($id <= 0 && $datum === '') {
        $stmt = Db::query('DELETE FROM meal_plan');
        Db::query('DELETE FROM shopping_list');
        echo json_encode(['deleted' => 'all', 'antal' => $stmt->rowCount(), 'shopping_list_raderad' => true]);
        exit;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $datum);
    if ($id <= 0 || !$dt || $dt->format('Y-m-d') !== $datum) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt id eller datum (ska vara YYYY-MM-DD)']);
        exit;
    }
    $exists = Db::query(
        'SELECT recept_id FROM meal_plan WHERE recept_id = ? AND plan_datum = ?',
        [$id, $datum]
    )->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Den planerade förekomsten finns inte']);
        exit;
    }
    Db::query('DELETE FROM meal_plan WHERE recept_id = ? AND plan_datum = ?', [$id, $datum]);
    echo json_encode(['deleted' => $id, 'plan_datum' => $datum]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
