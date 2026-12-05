<?php
// public/api/tags.php
// GET    - alla taggar (för tagg-väljare i SPA:n)
// POST   - skapa tagg {tag_name, tag_description} -> 201
// PUT    - ändra tagg (?id=) {tag_name, tag_description} -> 200
// DELETE - ta bort tagg (?id=) -> 200 (ON DELETE CASCADE rensar recept_tag_lista)

$appRoot = dirname(__DIR__, 2);
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/mywebapps/receptdb';
}
require $appRoot . '/bootstrap.php';

use App\Db;

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $tags = Db::query(
        'SELECT tag_id, tag_name, tag_description FROM recept_tags ORDER BY tag_name'
    )->fetchAll();
    foreach ($tags as &$t) {
        $t['tag_id'] = (int) $t['tag_id'];
    }
    unset($t);
    echo json_encode(['tags' => $tags]);
    exit;
}

if ($method === 'POST' || $method === 'PUT' || $method === 'PATCH') {
    $id = $method === 'POST' ? 0 : (int) ($_GET['id'] ?? 0);

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    $name = trim((string) ($data['tag_name'] ?? ''));
    $desc = trim((string) ($data['tag_description'] ?? ''));

    if ($name === '') {
        http_response_code(422);
        echo json_encode(['error' => 'Taggnamn får inte vara tomt']);
        exit;
    }

    if ($method === 'POST') {
        $exists = Db::query('SELECT tag_id FROM recept_tags WHERE tag_name = ?', [$name])->fetch();
        if ($exists) {
            http_response_code(409);
            echo json_encode(['error' => 'Taggen finns redan']);
            exit;
        }
        Db::query('INSERT INTO recept_tags (tag_name, tag_description) VALUES (?, ?)', [$name, $desc]);
        http_response_code(201);
        echo json_encode(['tag_id' => Db::lastInsertId(), 'tag_name' => $name]);
        exit;
    }

    // PUT/PATCH
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt id']);
        exit;
    }
    $exists = Db::query('SELECT tag_id FROM recept_tags WHERE tag_id = ?', [$id])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Taggen finns inte']);
        exit;
    }
    $dup = Db::query('SELECT tag_id FROM recept_tags WHERE tag_name = ? AND tag_id <> ?', [$name, $id])->fetch();
    if ($dup) {
        http_response_code(409);
        echo json_encode(['error' => 'Taggnamnet används redan']);
        exit;
    }
    Db::query('UPDATE recept_tags SET tag_name = ?, tag_description = ? WHERE tag_id = ?', [$name, $desc, $id]);
    echo json_encode(['tag_id' => $id, 'tag_name' => $name]);
    exit;
}

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt id']);
        exit;
    }
    $exists = Db::query('SELECT tag_id FROM recept_tags WHERE tag_id = ?', [$id])->fetch();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'Taggen finns inte']);
        exit;
    }
    Db::query('DELETE FROM recept_tags WHERE tag_id = ?', [$id]);
    echo json_encode(['deleted' => $id]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
