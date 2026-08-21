<?php

namespace Tests;

use App\Db;
use PHPUnit\Framework\TestCase;

class DbTest extends TestCase
{
    private Db $db;

    protected function setUp(): void
    {
        // Sakerhetssparr: kor ALDRIG dessa tester mot en databas vars namn
        // inte innehaller "test". Skyddar den riktiga ReceptDB fran att
        // raderas av misstag, bade lokalt och i CI.
        $dbName = (string) env('DB_NAME', '');
        if (!str_contains($dbName, 'test')) {
            $this->markTestSkipped(
                "Vagrar kora mot databasen \"$dbName\" - namnet maste innehalla \"test\"."
            );
        }

        $this->db = new Db();
        $this->db->query('DELETE FROM tasks');
    }

    public function testInsertAndFetchTask(): void
    {
        $this->db->query('INSERT INTO tasks (title, done) VALUES (?, ?)', ['Skriv tester', 0]);

        $rows = $this->db->query('SELECT title, done FROM tasks WHERE title = ?', ['Skriv tester']);

        $this->assertCount(1, $rows);
        $this->assertSame('Skriv tester', $rows[0]['title']);
    }

    public function testQueryTreatsInputAsDataNotSql(): void
    {
        $malicious = "x'; DROP TABLE tasks; --";
        $rows = $this->db->query('SELECT * FROM tasks WHERE title = ?', [$malicious]);

        $this->assertSame([], $rows);

        $stillExists = $this->db->query('SHOW TABLES LIKE "tasks"');
        $this->assertNotEmpty($stillExists);
    }
}
