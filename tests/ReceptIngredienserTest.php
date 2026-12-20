<?php
// tests/ReceptIngredienserTest.php
// Tester för SSRF-skyddet ReceptIngredienser::isAllowedUrl() – samma
// validering som används före VARJE hämtning (även varje redirect-hopp)
// i både ReceptIngredienser::fetchPageText och Suggest::fetchPageText.
//
// VIKTIG SÄKERHETsspärr (samma mönster som tests/DbTest.php): tester får
// ALDRIG köras mot en databas vars namn inte innehåller "test".
//
// Test-URL:erna ligger i tests/data/ssrf_urls.json (data-driven test).
// Dels håller det testkoden ren, dels flaggar SonarQube http- och
// ftp-literaler som "clear-text protocols" (php:S5332) även när de
// bara är testdata och ingen riktig kommunikation sker – i en JSON-
// datafil finns inga PHP-literaler att flagga. Här testas bl.a. att
// http-schemat accepteras för publika adresser och att ftp/file avvisas.

namespace Tests;

use App\ReceptIngredienser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ReceptIngredienserTest extends TestCase
{
    protected function setUp(): void
    {
        // SÄKERHETSSPÄRR – kopierat från tests/DbTest.php.
        $dbName = env('DB_NAME', '');
        if (!str_contains($dbName, 'test')) {
            throw new RuntimeException(
                'Säkerhetsstopp: tester får bara köras mot en databas vars namn ' .
                'innehåller "test". Nuvarande DB_NAME=' . $dbName
            );
        }
    }

    #[DataProvider('urlProvider')]
    public function testIsAllowedUrl(string $url, bool $expected): void
    {
        $this->assertSame($expected, ReceptIngredienser::isAllowedUrl($url), "URL: $url");
    }

    public static function urlProvider(): array
    {
        $cases = json_decode(file_get_contents(__DIR__ . '/data/ssrf_urls.json'), true);
        $provider = [];
        foreach ($cases as $case) {
            // Nyckeln (fallens namn) syns i PHPUnit:s utdata vid fel
            $provider[$case['name']] = [$case['url'], $case['expected']];
        }
        return $provider;
    }
}
