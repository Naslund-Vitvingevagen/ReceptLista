<?php
// tests/DbTest.php
// VIKTIG SÄKERHETsspärr: tester får ALDRIG köras mot en databas vars namn
// inte innehåller "test". Kopiera samma spärr till alla nya testfiler.

namespace Tests;

use App\Db;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DbTest extends TestCase
{
    protected function setUp(): void
    {
        $dbName = env('DB_NAME', '');
        if (!str_contains($dbName, 'test')) {
            throw new RuntimeException(
                'Säkerhetsstopp: tester får bara köras mot en databas vars namn ' .
                'innehåller "test". Nuvarande DB_NAME=' . $dbName
            );
        }
    }

    public function testQueryReturnerarRader(): void
    {
        $rows = Db::query('SELECT 1 AS ett')->fetchAll();
        $this->assertCount(1, $rows);
        $this->assertSame('1', (string) $rows[0]['ett']);
    }

    public function testPlatshallareSkyddarMotInjektion(): void
    {
        // Om platshållaren fungerar behandlas strängen som ren text, inte som SQL.
        // Hade den körts som SQL skulle ' OR '1'='1 ge ett annat resultat.
        $row = Db::query('SELECT ? AS v', ["' OR '1'='1"])->fetch();
        $this->assertSame("' OR '1'='1", $row['v']);
    }
}
