<?php
// src/Suggest.php
// Logiken bakom public/api/suggest.php – AI-förslag av receptnamn + taggar
// för en URL. Placerad i en klass (namespace App) för att kunna enhetstestas:
// HTTP-anropen (sid hämtning + Mistral) injiceras som callables, så testerna
// kan mocka dem utan riktiga nätverksanrop.
//
// public/api/suggest.php är numera bara ett TUNT SKAL som översätter HTTP
// till ett anrop till Suggest::handle() – ändra logik HÄR, inte i endpoint-
// filen. Samma mönster som ReceptIngredienser (delad logik i src/).
//
// SSRF-skydd: URL:en valideras med ReceptIngredienser::isAllowedUrl() före
// varje hämtning, inklusive varje redirect-hopp i fetchPageText nedan.

namespace App;

final class Suggest
{
    /**
     * Huvudlogiken för suggest-endpointen.
     *
     * Returnerar ['status' => HTTP-statuskod, 'body' => svarsarray] – skalet
     * i public/api/suggest.php sätter statuskoden och echo:ar body som JSON.
     *
     * @param string      $url       URL:en som ska analyseras
     * @param string|null $apiKey    Mistral-nyckel. null = läs via
     *                               env('MISTRAL_API_KEY') (så som endpoint:en
     *                               kör i produktion). Tester skickar egen
     *                               nyckel eller '' för att simulera saknad.
     * @param callable|null $fetchPage fn(string $url): string – hämtar sidans
     *                               text, returnerar '' vid misslyckande.
     *                               null = riktiga HTTP-anrop (self::fetchPageText).
     * @param callable|null $callAi  fn(string $apiKey, string $url, string $context,
     *                               array $tagList): ?array – anropar Mistral och
     *                               returnerar dekodad JSON, eller null vid fel.
     *                               null = riktiga anrop (self::callMistral).
     */
    public static function handle(
        string $url,
        ?string $apiKey = null,
        ?callable $fetchPage = null,
        ?callable $callAi = null
    ): array {
        $fetchPage ??= fn(string $u): string => self::fetchPageText($u);
        $callAi ??= fn(string $k, string $u, string $c, array $t): ?array => self::callMistral($k, $u, $c, $t);

        // --- Validera URL: bara http/https, blockera privata/reserverade adresser (SSRF-skydd) ---
        $parts = parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return ['status' => 400, 'body' => ['error' => 'Ogiltig URL']];
        }
        if (!ReceptIngredienser::isAllowedUrl($url)) {
            return ['status' => 400, 'body' => ['error' => 'URL pekar på privat eller reserverad adress']];
        }

        // --- API-nyckel (server-side only) ---
        $apiKey ??= env('MISTRAL_API_KEY', '');
        if ($apiKey === '') {
            return ['status' => 502, 'body' => ['error' => 'MISTRAL_API_KEY saknas i .env']];
        }

        // --- Alla giltiga taggar från DB (inkl. beskrivning som ger LLM:en kontext) ---
        $tags = Db::query('SELECT tag_id, tag_name, tag_description FROM recept_tags ORDER BY tag_name')->fetchAll();
        $validIds = array_map(fn($t) => (int) $t['tag_id'], $tags);
        $tagList = array_map(
            fn($t) => $t['tag_id'] . '=' . $t['tag_name'] . (!empty($t['tag_description']) ? ' (' . $t['tag_description'] . ')' : ''),
            $tags
        );

        // --- Hämta sidan (max 100 KB, timeout 5 s) ---
        $pageText = $fetchPage($url);
        $source = $pageText !== '' ? 'page' : 'url'; // fallback: bara URL-slug
        $context = $pageText !== ''
            ? "Sidans titel och text:\n" . $pageText
            : "Kunde inte hämta sidan. Använd bara denna URL: " . $url;

        // --- Anropa Mistral ---
        $ai = $callAi($apiKey, $url, $context, $tagList);
        if ($ai === null) {
            // Mistral svarade inte -> lämna formuläret orört
            return ['status' => 200, 'body' => ['Namn' => '', 'tags' => [], 'source' => 'none']];
        }

        // --- Validera AI-svaret mot DB ---
        $namn = mb_substr(trim((string) ($ai['Namn'] ?? '')), 0, 30); // kolumngräns VARCHAR(30)
        $suggested = array_values(array_intersect(
            array_map('intval', (array) ($ai['tags'] ?? [])),
            $validIds
        ));

        return ['status' => 200, 'body' => ['Namn' => $namn, 'tags' => $suggested, 'source' => $source]];
    }

    /**
     * Hämtar en webbsida och extraherar titel + meta + brödtext (max ~4000 tecken).
     * Returnerar '' vid misslyckande (timeout, HTTP-fel, blockerad adress).
     *
     * Redirects följs manuellt (max 3 hopp) och varje hopp valideras med
     * ReceptIngredienser::isAllowedUrl() – annars kunde en publik URL
     * redirecta till en privat adress (SSRF via redirect, phpsecurity:S5144).
     */
    private static function fetchPageText(string $url): string
    {
        if (!function_exists('curl_init')) {
            return '';
        }
        $currentUrl = $url;
        $html = null;
        $status = 0;
        for ($hop = 0; $hop <= 3; $hop++) {
            if (!ReceptIngredienser::isAllowedUrl($currentUrl)) {
                return '';
            }
            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_MAXFILESIZE => 100 * 1024, // max 100 KB
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $html = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if (in_array($status, [301, 302, 303, 307, 308], true) && is_string($redirectUrl) && $redirectUrl !== '') {
                // Relativ redirect (t.ex. "/sokvag") – gör om till absolut URL.
                if (str_starts_with($redirectUrl, '/')) {
                    $p = parse_url($currentUrl);
                    $redirectUrl = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '')
                        . (isset($p['port']) ? ':' . $p['port'] : '') . $redirectUrl;
                }
                $currentUrl = $redirectUrl;
                continue;
            }
            break;
        }
        // Vid HTTP-fel (t.ex. 403 bot-skydd) eller tomt svar: behandla som misslyckad hämtning
        if (!is_string($html) || $html === '' || $status >= 400) {
            return '';
        }
        $text = '';
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $text .= trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) . "\n";
        }
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $m)) {
            $text .= trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) . "\n";
        }
        $body = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html);
        $body = strip_tags((string) $body);
        $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5);
        $body = preg_replace('/\s+/u', ' ', $body);
        return mb_substr(trim($text . ' ' . $body), 0, 4000);
    }

    /**
     * Anropar Mistral chat-completions och returnerar dekodat JSON-svar, eller null vid fel.
     */
    private static function callMistral(string $apiKey, string $url, string $context, array $tagList): ?array
    {
        $system = 'Du får innehåll från en receptsida (eller bara en URL) och en lista med giltiga taggar. '
            . 'Svara ENDAST med JSON på formen {"Namn": "<kort namn på receptet, max 30 tecken>", "tags": [<tag_id>, ...]} '
            . 'där "tags" bara får innehålla heltals-id:n från tagglistan. Ingen förklaring, bara JSON.';
        $user = "URL: $url\n\nTaggar (id=namn, beskrivning inom parentes):\n" . implode(', ', $tagList) . "\n\n$context";

        $payload = json_encode([
            'model' => 'mistral-small-latest',
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.2,
            'max_tokens' => 300,
        ]);

        $ch = curl_init('https://api.mistral.ai/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_TIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($resp) || $status !== 200) {
            return null;
        }
        $decoded = json_decode($resp, true);
        $content = $decoded['choices'][0]['message']['content'] ?? '';
        $parsed = json_decode((string) $content, true);
        return is_array($parsed) ? $parsed : null;
    }
}
