<?php
// tests/ReceptIngredienserTest.php
// Tester för SSRF-skyddet ReceptIngredienser::isAllowedUrl() – samma
// validering som används före VARJE hämtning (även varje redirect-hopp)
// i både ReceptIngredienser::fetchPageText och Suggest::fetchPageText.
//
// VIKTIG SÄKERHETsspärr (samma mönster som tests/DbTest.php): tester får
// ALDRIG köras mot en databas vars namn inte innehåller "test".
//
// Test-URL:er använder IP-adresser i stället för värdnamn så att testerna
// inte behöver DNS-uppslag (fungerar även offline).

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
        return [
            'publik IP (https)'        => ['https://8.8.8.8/recept', true],
            'publik IP (http)'         => ['http://1.1.1.1/recept', true],
            'privat 192.168.x'         => ['http://192.168.1.1/admin', false],
            'loopback'                 => ['http://127.0.0.1:5000/', false],
            'link-local (metadata)'    => ['http://169.254.169.254/latest/meta-data', false],
            'privat 10.x'              => ['http://10.0.0.5/', false],
            'privat 172.16.x'          => ['http://172.16.0.10/', false],
            'ftp-protokoll'            => ['ftp://8.8.8.8/fil', false],
            'file-protokoll'           => ['file:///etc/passwd', false],
            'tom sträng'               => ['', false],
            'ingen url'                => ['inte-en-url', false],
        ];
    }
}
