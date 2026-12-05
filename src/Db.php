<?php
// src/Db.php
// ENDA filen i projektet som får använda PDO direkt.
// All databaskommunikation ska gå via App\Db::query() med platshållare (?).

namespace App;

use PDO;
use PDOStatement;

class Db
{
    private static ?PDO $pdo = null;

    /**
     * Kör en SQL-fråga med platshållare och returnerar statementet.
     * Exempel: App\Db::query('SELECT * FROM recept WHERE Namn = ?', ['Pasta'])
     */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * ID för senast insatta raden (används efter INSERT).
     */
    public static function lastInsertId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Skapar (en gång) PDO-anslutningen från miljövariablerna.
     */
    private static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $host = env('DB_HOST', 'localhost');
            $name = env('DB_NAME', '');
            $user = env('DB_USER', '');
            $pass = env('DB_PASSWORD', '');

            $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }
        return self::$pdo;
    }
}
