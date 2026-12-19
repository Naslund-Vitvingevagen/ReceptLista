<?php
// public/api/recipes.php
// GET  - lista recept med sök (q), taggfilter (tags=1,2), betygsfilter
//        (betyg + betyg_dir=gt|lt) och sortering (sort, dir). Svarar JSON.
// POST - lägg till nytt recept (JSON eller form-data). 201 vid ok, 422 vid fel.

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
    $where = [];
    $params = [];

    // Fritextsökning på alla kolumner i recept (case-insensitive)
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = "(LOWER(CAST(receptid AS CHAR)) LIKE LOWER(?)"
            . " OR LOWER(URL) LIKE LOWER(?)"
            . " OR LOWER(IFNULL(notering, '')) LIKE LOWER(?)"
            . " OR LOWER(Namn) LIKE LOWER(?)"
            . " OR LOWER(CAST(betyg AS CHAR)) LIKE LOWER(?))";
        $params = array_merge($params, [$like, $like, $like, $like, $like]);
    }

    // Taggfilter: 0, 1 eller flera taggar (AND-semantik: receptet måste ha ALLA valda taggar)
    $tags = array_filter(array_map('intval', explode(',', $_GET['tags'] ?? '')));
    if ($tags !== []) {
        $ph = implode(',', array_fill(0, count($tags), '?'));
        $where[] = "receptid IN (SELECT recept_id FROM recept_tag_lista WHERE tag_id IN ($ph) GROUP BY recept_id HAVING COUNT(DISTINCT tag_id) = ?)";
        $params = array_merge($params, $tags, [count($tags)]);
    }

    // Måltidsplan: mealplan=1 -> bara recept som finns i meal_plan (spec 006),
    // och ta med vilka datum receptet är planerat (för "Ta bort från plan")
    $mealplan = ($_GET['mealplan'] ?? '') === '1';
    if ($mealplan) {
        $where[] = 'receptid IN (SELECT DISTINCT recept_id FROM meal_plan)';
    }

    // Betygsfilter: betyg utan riktning = exakt match; med riktning gt/lt = högre/lägre än
    $betyg = $_GET['betyg'] ?? '';
    $betygDir = $_GET['betyg_dir'] ?? '';
    if ($betyg !== '' && in_array((int) $betyg, [1, 2, 3, 4, 5], true)) {
        if (in_array($betygDir, ['gt', 'lt'], true)) {
            $op = $betygDir === 'gt' ? '>' : '<'; // whitelistad operator, aldrig rå input
        } else {
            $op = '=';
        }
        $where[] = "betyg $op ?";
        $params[] = (int) $betyg;
    }

    // Sortering: kolumn och riktning är whitelistade (skydd mot SQL-injektion)
    $allowedSort = ['receptid', 'URL', 'notering', 'Namn', 'betyg'];
    $sort = $_GET['sort'] ?? 'receptid';
    if (!in_array($sort, $allowedSort, true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltig sorteringskolumn']);
        exit;
    }
    $dir = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

    // plan_datum (om receptet ligger i måltidsplanen) hämtas alltid – används
    // för att växla mellan "Lägg till i måltidsplan" / "Ta bort från måltidsplan".
    // har_sparad_lista visar om receptet har en sparad ingredienslista
    // (användaren har klistrat in ingredienser tidigare) – då behövs ingen
    // URL för att skapa inköpslista.
    $sql = 'SELECT receptid, URL, notering, Namn, betyg,'
        . ' (SELECT GROUP_CONCAT(mp.plan_datum ORDER BY mp.plan_datum) FROM meal_plan mp WHERE mp.recept_id = recept.receptid) AS plan_datum,'
        . ' (SELECT COUNT(*) FROM recept_ingredienslista ril WHERE ril.recept_id = recept.receptid) AS har_sparad_lista'
        . ' FROM recept';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY $sort $dir";

    $recipes = Db::query($sql, $params)->fetchAll();

    // Hämta taggar för alla returnerade recept
    $tagsByRecipe = [];
    if ($recipes !== []) {
        $ids = array_column($recipes, 'receptid');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = Db::query(
            "SELECT rtl.recept_id, t.tag_id, t.tag_name
             FROM recept_tag_lista rtl
             JOIN recept_tags t ON t.tag_id = rtl.tag_id
             WHERE rtl.recept_id IN ($ph)",
            $ids
        )->fetchAll();
        foreach ($rows as $r) {
            $tagsByRecipe[(int) $r['recept_id']][] = [
                'tag_id' => (int) $r['tag_id'],
                'tag_name' => $r['tag_name'],
            ];
        }
    }

    foreach ($recipes as &$rec) {
        $rec['receptid'] = (int) $rec['receptid'];
        $rec['betyg'] = (int) $rec['betyg'];
        $rec['har_sparad_lista'] = (int) $rec['har_sparad_lista'];
        $rec['tags'] = $tagsByRecipe[$rec['receptid']] ?? [];
    }
    unset($rec);

    echo json_encode(['recipes' => $recipes]);
    exit;
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $namn = trim((string) ($data['Namn'] ?? ''));
    $url = trim((string) ($data['URL'] ?? ''));
    $notering = trim((string) ($data['notering'] ?? ''));
    $betyg = (int) ($data['betyg'] ?? 1);
    $tags = array_filter(array_map('intval', (array) ($data['tags'] ?? [])));

    // Validering: Namn får inte vara tomt (spec 001: 422 utan att skriva till DB)
    if ($namn === '') {
        http_response_code(422);
        echo json_encode(['error' => 'Namn får inte vara tomt']);
        exit;
    }
    if ($betyg < 1 || $betyg > 5) {
        http_response_code(422);
        echo json_encode(['error' => 'Betyg måste vara mellan 1 och 5']);
        exit;
    }

    Db::query(
        'INSERT INTO recept (URL, notering, Namn, betyg) VALUES (?, ?, ?, ?)',
        [$url, $notering, $namn, $betyg]
    );
    $id = Db::lastInsertId();

    foreach ($tags as $tagId) {
        Db::query(
            'INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) VALUES (?, ?)',
            [$id, $tagId]
        );
    }

    http_response_code(201);
    echo json_encode(['receptid' => $id, 'Namn' => $namn]);
    exit;
}

if ($method === 'PUT' || $method === 'PATCH') {
    // Uppdatera befintligt recept (?id=). Taggkopplingar ersätts helt.
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt id']);
        exit;
    }
    $exists = Db::query('SELECT receptid FROM recept WHERE receptid = ?', [$id])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Receptet finns inte']);
        exit;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    $namn = trim((string) ($data['Namn'] ?? ''));
    $url = trim((string) ($data['URL'] ?? ''));
    $notering = trim((string) ($data['notering'] ?? ''));
    $betyg = (int) ($data['betyg'] ?? 1);
    $tags = array_filter(array_map('intval', (array) ($data['tags'] ?? [])));

    if ($namn === '') {
        http_response_code(422);
        echo json_encode(['error' => 'Namn får inte vara tomt']);
        exit;
    }
    if ($betyg < 1 || $betyg > 5) {
        http_response_code(422);
        echo json_encode(['error' => 'Betyg måste vara mellan 1 och 5']);
        exit;
    }

    Db::query(
        'UPDATE recept SET URL = ?, notering = ?, Namn = ?, betyg = ? WHERE receptid = ?',
        [$url, $notering, $namn, $betyg, $id]
    );
    // Ersätt taggkopplingarna (gamla raderas, nya läggs in)
    Db::query('DELETE FROM recept_tag_lista WHERE recept_id = ?', [$id]);
    foreach ($tags as $tagId) {
        Db::query(
            'INSERT IGNORE INTO recept_tag_lista (recept_id, tag_id) VALUES (?, ?)',
            [$id, $tagId]
        );
    }

    echo json_encode(['receptid' => $id, 'Namn' => $namn]);
    exit;
}

if ($method === 'DELETE') {
    // Ta bort recept (?id=). ON DELETE CASCADE tar bort taggkopplingarna.
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt id']);
        exit;
    }
    $exists = Db::query('SELECT receptid FROM recept WHERE receptid = ?', [$id])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Receptet finns inte']);
        exit;
    }
    Db::query('DELETE FROM recept WHERE receptid = ?', [$id]);
    echo json_encode(['deleted' => $id]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
