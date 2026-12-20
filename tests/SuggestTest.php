<?php
// tests/SuggestTest.php
// Tester för App\Suggest (logiken bakom public/api/suggest.php) enligt
// spec 005:s acceptanskriterier. HTTP-anropen (sid hämtning + Mistral)
// mockas via injicerade callables – inga riktiga nätverksanrop görs,
// och inga riktiga API-nycklar behövs.
//
// VIKTIG SÄKERHETsspärr (samma mönster som tests/DbTest.php): tester får
// ALDRIG köras mot en databas vars namn inte innehåller "test".
//
// Test-URL:er använder PUBLIKA IP-adresser i stället för värdnamn, så
// testerna inte behöver DNS-uppslag (fungerar även offline). https används
// i testdata eftersom SonarQube flaggar http-literaler som "clear-text
// protocols" (php:S5332) även när de bara är testdata – de schema-känsliga
// fallen (http accepteras, ftp/file avvisas) ligger i stället i
// tests/ReceptIngredienserTest.php med data från tests/data/ssrf_urls.json.

namespace Tests;

use App\Db;
use App\Suggest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SuggestTest extends TestCase
{
    private int $tagId;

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
        // Egen testtagg – testet får INTE bero på seed-data, för i CI är
        // recept_tags tom (init.test_database.sql innehåller inga INSERT).
        Db::query(
            'INSERT INTO recept_tags (tag_name, tag_description) VALUES (?, ?)',
            ['PHPUnitTestTagg', 'Skapad av SuggestTest, tas bort i tearDown']
        );
        $this->tagId = (int) Db::query('SELECT LAST_INSERT_ID() AS id')->fetch()['id'];
    }

    protected function tearDown(): void
    {
        Db::query('DELETE FROM recept_tags WHERE tag_id = ?', [$this->tagId]);
    }

    public function testGiltigUrlMedMockadMistralGerNamnOchGiltigaTaggar(): void
    {
        $fetchPage = fn(string $url): string => 'Köttbullar med gräddsås och lingon. Serveras med potatis.';
        $callAi = function (string $apiKey, string $url, string $context, array $tagList): ?array {
            // AI:n ska få sidtexten som kontext och tagglistan från DB
            $this->assertStringContainsString('Köttbullar', $context);
            $this->assertStringContainsString((string) $this->tagId, implode(',', $tagList));
            return ['Namn' => 'Köttbullar', 'tags' => [$this->tagId]];
        };

        $result = Suggest::handle('https://93.184.216.34/kottbullar', 'test-nyckel', $fetchPage, $callAi);

        $this->assertSame(200, $result['status']);
        $this->assertSame('Köttbullar', $result['body']['Namn']);
        $this->assertSame([$this->tagId], $result['body']['tags']);
        $this->assertSame('page', $result['body']['source']);
    }

    #[DataProvider('privataIpProvider')]
    public function testPrivatIpBlockerasMed400(string $url): void
    {
        $fetchCalled = false;
        $fetchPage = function (string $u) use (&$fetchCalled): string {
            $fetchCalled = true;
            return 'borde aldrig hämtas';
        };

        $result = Suggest::handle($url, 'test-nyckel', $fetchPage, fn(): ?array => null);

        $this->assertSame(400, $result['status']);
        $this->assertStringContainsString('privat', $result['body']['error']);
        $this->assertFalse($fetchCalled, 'Ingen hämtning ska göras mot en blockerad adress');
    }

    public static function privataIpProvider(): array
    {
        return [
            'privat 192.168.x'   => ['https://192.168.1.10/recept'],
            'loopback'           => ['https://127.0.0.1:5000/'],
            'privat 10.x'        => ['https://10.0.0.5/recept'],
            'link-local (metadata)' => ['https://169.254.169.254/latest/meta-data'],
        ];
    }

    public function testSaknadApiNyckelGer502(): void
    {
        $fetchCalled = false;
        $fetchPage = function (string $u) use (&$fetchCalled): string {
            $fetchCalled = true;
            return 'borde aldrig hämtas';
        };

        // '' simulerar saknad MISTRAL_API_KEY (endpoint:en läser env i produktion)
        $result = Suggest::handle('https://93.184.216.34/recept', '', $fetchPage, fn(): ?array => null);

        $this->assertSame(502, $result['status']);
        $this->assertStringContainsString('MISTRAL_API_KEY', $result['body']['error']);
        $this->assertFalse($fetchCalled, 'Ingen hämtning ska göras när nyckeln saknas');
    }

    public function testOgiltigaTaggIdFiltrerasBort(): void
    {
        $fetchPage = fn(string $url): string => 'Sidtext';
        $callAi = fn(): ?array => [
            'Namn' => 'Testrecept',
            'tags' => [$this->tagId, 999999, -5], // bara $this->tagId finns i DB
        ];

        $result = Suggest::handle('https://93.184.216.34/recept', 'test-nyckel', $fetchPage, $callAi);

        $this->assertSame(200, $result['status']);
        $this->assertSame([$this->tagId], $result['body']['tags'], 'Ogiltiga tag_id:n ska filtreras bort server-side');
    }

    public function testTimeoutOchAiFelGerSourceNone(): void
    {
        // Spec 005: "Vid timeout/fel svarar endpoint 200 med source: none"
        $fetchPage = fn(string $url): string => ''; // hämtningen misslyckas (t.ex. timeout)
        $callAi = fn(): ?array => null;             // Mistral svarar inte

        $result = Suggest::handle('https://93.184.216.34/recept', 'test-nyckel', $fetchPage, $callAi);

        $this->assertSame(200, $result['status']);
        $this->assertSame('none', $result['body']['source']);
        $this->assertSame('', $result['body']['Namn']);
        $this->assertSame([], $result['body']['tags']);
    }

    public function testFallbackTillUrlNarSidanInteKanHamta(): void
    {
        // Fallback-kedjan: sidinnehåll -> URL-slug -> none. Här: sidan kan inte
        // hämtas men Mistral svarar – då ska AI:n få URL:en som kontext.
        $url = 'https://93.184.216.34/recept-slug';
        $fetchPage = fn(string $u): string => '';
        $callAi = function (string $apiKey, string $u, string $context, array $tagList) use ($url): ?array {
            $this->assertStringContainsString($url, $context);
            return ['Namn' => 'Gissat namn', 'tags' => [$this->tagId]];
        };

        $result = Suggest::handle($url, 'test-nyckel', $fetchPage, $callAi);

        $this->assertSame(200, $result['status']);
        $this->assertSame('url', $result['body']['source']);
        $this->assertSame('Gissat namn', $result['body']['Namn']);
    }

    public function testNamnTrunkerasTill30Tecken(): void
    {
        // Kolumngräns VARCHAR(30) – AI:n kan svara med längre namn
        $fetchPage = fn(string $url): string => 'Sidtext';
        $callAi = fn(): ?array => ['Namn' => str_repeat('A', 50), 'tags' => []];

        $result = Suggest::handle('https://93.184.216.34/recept', 'test-nyckel', $fetchPage, $callAi);

        $this->assertSame(30, mb_strlen($result['body']['Namn']));
    }

    #[DataProvider('ogiltigaUrlProvider')]
    public function testOgiltigUrlGer400(string $url): void
    {
        $result = Suggest::handle($url, 'test-nyckel', fn(): string => 'x', fn(): ?array => null);

        $this->assertSame(400, $result['status']);
        $this->assertSame('Ogiltig URL', $result['body']['error']);
    }

    public static function ogiltigaUrlProvider(): array
    {
        return [
            'tom sträng'      => [''],
            'ingen url'       => ['inte-en-url'],
            'fel protokoll'   => ['mailto:test@example.com'],
        ];
    }
}
