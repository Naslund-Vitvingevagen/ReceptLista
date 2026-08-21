<?php

namespace App;

use PDO;
use RuntimeException;

/**
 * Enda vagen in till databasen i det har projektet.
 * query() kraver platshallare - strang-konkatenerad SQL ar inte mojlig
 * att skriva via den har klassen.
 */
class Db
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $host = env('DB_HOST') ?? throw new RuntimeException('DB_HOST saknas - kontrollera din .env-fil');
        $name = env('DB_NAME') ?? throw new RuntimeException('DB_NAME saknas - kontrollera din .env-fil');
        $port = env('DB_PORT', '3306');

        $this->pdo = $pdo ?? new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name),
            env('DB_USER'),
            env('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    public function query(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
