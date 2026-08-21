<?php

declare(strict_types=1);

require __DIR__ . '/../../bootstrap.php';

use App\Db;

header('Content-Type: application/json; charset=utf-8');

$db = new Db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    echo json_encode($db->query('SELECT id, title, done FROM tasks ORDER BY id DESC'));
    exit;
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $title = trim((string)($body['title'] ?? ''));

    if ($title === '') {
        http_response_code(422);
        echo json_encode(['error' => 'title kravs']);
        exit;
    }

    $db->query('INSERT INTO tasks (title, done) VALUES (?, 0)', [$title]);
    http_response_code(201);
    echo json_encode(['status' => 'created']);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
