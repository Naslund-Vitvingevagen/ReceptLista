<?php
// public/api/tags.php - GET: alla taggar (för tagg-väljare i SPA:n). Svarar JSON.

$appRoot = dirname(__DIR__, 2);
if (!file_exists($appRoot . '/bootstrap.php')) {
    $appRoot = '/volume1/mywebapps/receptdb';
}
require $appRoot . '/bootstrap.php';

use App\Db;

header('Content-Type: application/json; charset=utf-8');

$tags = Db::query(
    'SELECT tag_id, tag_name, tag_description FROM recept_tags ORDER BY tag_name'
)->fetchAll();

foreach ($tags as &$t) {
    $t['tag_id'] = (int) $t['tag_id'];
}
unset($t);

echo json_encode(['tags' => $tags]);
