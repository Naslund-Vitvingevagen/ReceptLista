<?php
// src/ReceptIngredienser.php
// Delad logik för att hämta ETT recepts ingredienser via receptlänken + Mistral AI.
// Används av public/api/shoppinglist.php (generering av inköpslista samt knappen
// "Försök igen (40 s)") och public/api/receptingredienser.php (popupen
// "Ingredienslista" som hämtar med AI när ingen sparad lista finns).
//
// Funktionerna flyttades hit från shoppinglist.php för att dela logiken mellan
// endpoints – ändra alltid här, så får båda anroparna samma beteende.
// SSRF-skydd: privata/reserverade adresser blockeras före hämtning.

namespace App;

final class ReceptIngredienser
{
    /** Cache för sparade listor under ett anrop (samma recept kan slås upp flera gånger). */
    private static array $sparadCache = [];

    /**
     * SSRF-skydd: är URL:en http/https OCH pekar den på en publik IP-adress?
     * Privata/reserverade adresser (10/8, 172.16/12, 192.168/16, 127/8,
     * 169.254/16 m.fl.) blockeras. Används före VARJE hämtning – inklusive
     * varje redirect-hopp i fetchPageText – så att en publik URL inte kan
     * redirecta till t.ex. en admin-panel på det privata nätet.
     * Fail closed: kan värdnamnet inte lösas till en publik adress
     * returneras false.
     */
    public static function isAllowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return false;
        }
        $host = $parts['host'];
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Hämtar en webbsida och extraherar titel + brödtext (max ~4000 tecken).
     * Samma SSRF-skydd och gränser som i suggest.php.
     *
     * Returnerar ['text' => string, 'error' => ?string, 'orsak' => ?string]:
     * - text  : sidans text ('' om hämtningen misslyckades)
     * - error : kort svensk felorsak om hämtningen misslyckades, annars null.
     *           Felorsaken används till varningsrader (typ='info') i inköpslistan.
     * - orsak : felkategori ('timeout', 'natverk', 'botskydd', 'http', 'curl')
     *           som styr om "Försök igen (40 s)"-knappen ska visas – bara
     *           timeout kan hjälpas av längre timeout.
     *
     * $timeout: total timeout i sekunder (standard 10). "Försök igen"-knappen
     * skickar en längre timeout (t.ex. 40) för sajter som är långsamma.
     */
    public static function fetchPageText(string $url, int $timeout = 10): array
    {
        if (!function_exists('curl_init')) {
            return ['text' => '', 'error' => 'curl saknas på servern', 'orsak' => 'curl'];
        }
        // Redirects följs MANUELLT (max 3 hopp) i stället för med
        // CURLOPT_FOLLOWLOCATION – då valideras VARJE hopp med isAllowedUrl()
        // innan det hämtas. Med automatisk redirect-följning kunde en publik
        // URL redirecta till en privat adress (SSRF via redirect,
        // phpsecurity:S5144).
        $currentUrl = $url;
        $html = null;
        $status = 0;
        $curlError = '';
        for ($hop = 0; $hop <= 3; $hop++) {
            if (!self::isAllowedUrl($currentUrl)) {
                return ['text' => '', 'error' => 'adressen är blockerad (privat nätverk)', 'orsak' => 'blockerad'];
            }
            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                // Ingen FOLLOWLOCATION här – redirects hanteras i loopen ovan.
                // Standard 10 s (var 5 s – många receptsajter hann inte svara inom
                // den gamla gränsen). Connect-timeout skalas med vid längre timeout.
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout > 10 ? 10 : 6,
                // Hämta bara första ~100 KB (MAXFILESIZE skulle avbryta stora sidor
                // helt och ge tom kropp – Range ger ett partiellt men användbart svar)
                CURLOPT_RANGE => '0-102400',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $html = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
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
        if (!is_string($html) || $html === '') {
            // cURL misslyckades (t.ex. timeout) – översätt till läsbar orsak
            $isTimeout = $curlError !== '' && str_contains($curlError, 'timed out');
            return [
                'text' => '',
                'error' => $isTimeout ? 'timeout när receptsidan hämtades' : 'nätverksfel när receptsidan hämtades',
                'orsak' => $isTimeout ? 'timeout' : 'natverk',
            ];
        }
        if ($status >= 400) {
            // 401/403/429 betyder nästan alltid att sajten blockerar robotar.
            // Svaret kommer DIREKT (inte efter timeout) – längre timeout hjälper
            // alltså inte, därför får dessa orsaken 'botskydd'/'http' och
            // "Försök igen"-knappen visas inte.
            $isBot = in_array($status, [401, 403, 429], true);
            return [
                'text' => '',
                'error' => $isBot ? 'botskydd (HTTP ' . $status . ')' : 'HTTP ' . $status . ' från receptsidan',
                'orsak' => $isBot ? 'botskydd' : 'http',
            ];
        }
        $body = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html);
        $body = strip_tags((string) $body);
        $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5);
        $body = preg_replace('/\s+/u', ' ', $body);
        return ['text' => mb_substr(trim($body), 0, 4000), 'error' => null, 'orsak' => null];
    }

    /**
     * Anropar Mistral och ber om ingredienslista som strikt JSON:
     * { "items": [ { "ingrediens": "...", "mangd": 2, "enhet": "dl" } ] }
     *
     * Returnerar ['items' => ?array, 'error' => ?string]:
     * - items : ingredienslistan, eller null om anropet/tolkningen misslyckades
     * - error : kort svensk felorsak när items är null, annars null.
     *           Felorsaken används till varningsrader (typ='info') i inköpslistan.
     *
     * $systemPrompt: valfri egen systemprompt (används av "Klistra in
     * ingredienser" som ska tolka fri text i stället för att extrahera ur recept).
     */
    public static function callMistral(string $apiKey, string $context, ?string $systemPrompt = null): array
    {
        $system = $systemPrompt ?? 'Du får ett eller flera recept (varje recept börjar med "Recept [id=N]: namn", '
            . 'följt av notering och ev. text från receptsidan). Extrahera ALLE ingredienser med mängd, '
            . 'enhet och vilket recept de kommer från. Svara ENDAST med JSON på formen '
            . '{"items": [{"ingrediens": "<namn>", "mangd": <tal>, "enhet": "<enhet, t.ex. g, kg, ml, dl, l, tsk, msk, st, paket>", '
            . '"recept_id": <id:t på receptet>, "kategori": "<butikskategori>"}]}. '
            . 'Använd alltid SI-liknande enheter (g, ml, st) där det går. Saknas mängd i receptet, sätt mangd: 1 och enhet: "st". '
            . 'Sätt "kategori" på varje ingrediens – välj EXAKT ett av dessa värden (butikens avdelning): '
            . implode(', ', Kategorier::ORDNING) . '. '
            . 'Ingen förklaring, bara JSON.';
        $user = "Recept:\n\n$context";

        $payload = json_encode([
            'model' => 'mistral-small-latest',
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.1,
            'max_tokens' => 4000,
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
            CURLOPT_TIMEOUT => 30,
        ]);
        $resp = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($resp) || $resp === '') {
            return ['items' => null, 'error' => 'AI-anropet misslyckades (nätverksfel eller timeout)'];
        }
        if ($status !== 200) {
            return ['items' => null, 'error' => 'AI-anropet misslyckades (HTTP ' . $status . ')'];
        }
        $decoded = json_decode($resp, true);
        $content = $decoded['choices'][0]['message']['content'] ?? '';
        $parsed = json_decode((string) $content, true);
        if (!is_array($parsed)) {
            return ['items' => null, 'error' => 'AI-svaret kunde inte tolkas'];
        }
        if (!is_array($parsed['items'] ?? null)) {
            return ['items' => null, 'error' => 'AI-svaret saknade ingredienslista'];
        }
        return ['items' => $parsed['items'], 'error' => null];
    }

    /**
     * Hämtar användarens sparade ingredienslista för ett recept (tabellen
     * recept_ingredienslista), eller null om det inte finns någon sparad lista.
     *
     * Resultatet cachas per anrop (statisk property) eftersom funktionen kan
     * anropas flera gånger för samma recept under en generering.
     */
    public static function receptSparadLista(int $rid): ?string
    {
        if (array_key_exists($rid, self::$sparadCache)) {
            return self::$sparadCache[$rid];
        }
        $row = Db::query('SELECT ingredienser FROM recept_ingredienslista WHERE recept_id = ?', [$rid])->fetch();
        $text = $row ? trim((string) $row['ingredienser']) : '';
        return self::$sparadCache[$rid] = ($text !== '' ? $text : null);
    }

    /**
     * Hämtar ingredienser för ETT recept: bygger context (namn + notering +
     * ev. text från receptsidan), hämtar sidan (med SSRF-skydd) och anropar
     * Mistral. Används både vid generering av hela listan, av knappen
     * "Försök igen (40 s)" på en varningsrad och av popupens AI-hämtning.
     *
     * Returnerar [
     *   'items'     => normaliserade råa ingredienser (se normalizeAiItems),
     *   'pageError' => ?string – orsak om receptsidan inte kunde hämtas,
     *   'pageOrsak' => ?string – felkategori för pageError (timeout, botskydd,
     *                  http, natverk, blockerad, saknar_url, curl),
     *   'aiError'   => ?string – orsak om AI-anropet misslyckades helt,
     * ]
     * 'items' är tom array om receptet inte gav några ingredienser.
     */
    public static function fetchRecipeItems(string $apiKey, array $r, int $timeout): array
    {
        $rid = (int) $r['receptid'];
        $part = 'Recept [id=' . $rid . ']: ' . $r['Namn'] . "\nNotering: " . ($r['notering'] ?: '-');
        $url = trim((string) $r['URL']);
        $pageError = null;
        $pageOrsak = null;

        // Sparad ingredienslista (användaren har klistrat in ingredienser för
        // receptet tidigare) har FÖRETRÄDE – då behöver receptsidan inte hämtas
        // alls. Snabbare, och fungerar även när sajten har botskydd eller när
        // receptet saknar URL.
        $sparad = self::receptSparadLista($rid);
        if ($sparad !== null) {
            $part .= "\nIngredienser (användarens sparade lista):\n" . $sparad;
        } elseif (preg_match('#^https?://#i', $url) === 1) {
            // Samma SSRF-skydd som suggest.php: blockera privata/reserverade
            // adresser. fetchPageText validerar dessutom varje redirect-hopp.
            if (self::isAllowedUrl($url)) {
                $page = self::fetchPageText($url, $timeout);
                $pageError = $page['error'];
                $pageOrsak = $page['orsak'];
                if ($page['text'] !== '') {
                    $part .= "\nIngredienser från sidan:\n" . $page['text'];
                }
            } else {
                $pageError = 'adressen är blockerad (privat nätverk)';
                $pageOrsak = 'blockerad';
            }
        } else {
            // Ingen URL och ingen sparad lista – AI:n får bara namn + notering
            // att gå på (noteringen kan innehålla ingredienser).
            $pageError = 'att receptet saknar URL';
            $pageOrsak = 'saknar_url';
        }
        $ai = self::callMistral($apiKey, $part);
        if ($ai['items'] === null) {
            return ['items' => [], 'pageError' => $pageError, 'pageOrsak' => $pageOrsak, 'aiError' => $ai['error']];
        }
        return [
            'items' => self::normalizeAiItems($ai['items'], $rid, $r['Namn']),
            'pageError' => $pageError,
            'pageOrsak' => $pageOrsak,
            'aiError' => null,
        ];
    }

    /**
     * Normaliserar AI:ns råa ingredienssvar: kastar rader utan ingrediensnamn,
     * sätter standard 1 st på saknad/ogiltig mängd och liten bokstav på enhet.
     * recept_id sätts alltid server-side – vi vet vilket recept anropet gällde.
     * kategori normaliseras mot Kategorier::ORDNING (null om AI:n hittade på
     * något eget – då tar nyckelordsmappningen över vid lagring).
     */
    public static function normalizeAiItems(array $aiItems, int $rid, string $receptNamn): array
    {
        $items = [];
        foreach ($aiItems as $it) {
            $ing = trim((string) ($it['ingrediens'] ?? ''));
            if ($ing === '') {
                continue; // bara rader helt utan ingrediens kastas
            }
            // Saknas mängd/enhet (AI svarar ibland null) -> standard 1 st så raden
            // inte försvinner från inköpslistan
            $mangd = is_numeric($it['mangd'] ?? null) ? (float) $it['mangd'] : 1.0;
            if ($mangd <= 0) {
                $mangd = 1.0;
            }
            $enhet = mb_strtolower(trim((string) ($it['enhet'] ?? '')));
            $items[] = [
                'ingrediens' => $ing,
                'mangd' => $mangd,
                'enhet' => $enhet ?: 'st',
                'recept_id' => $rid,
                'recept' => $receptNamn,
                'kategori' => Kategorier::normalisera(isset($it['kategori']) ? (string) $it['kategori'] : null),
            ];
        }
        return $items;
    }
}
