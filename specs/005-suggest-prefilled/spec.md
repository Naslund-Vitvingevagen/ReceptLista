# Feature: AI-förslag vid inlänkning av recept-URL

> **Status (2026-12-20):** Implementerad – logiken ligger i src/Suggest.php
> (public/api/suggest.php är ett tunt skal) och formuläret i public/index.html
> förifylls via suggestFromUrl(). Acceptanskriteriets testpunkt är uppfylld:
> tests/SuggestTest.php (giltig URL med mockad Mistral, privat-IP-block,
> saknad API-nyckel, ogiltiga tag_id:n, fallback-kedjan, trunkering till 30
> tecken) och tests/ReceptIngredienserTest.php (SSRF-valideringen
> isAllowedUrl). Körs med vendor/bin/phpunit mot ReceptDB_test – se AGENTS.md
> för exakt kommando.

## Avsikt
När användaren klistrar in en URL i "Lägg till recept" ska appen automatiskt
föreslå **namn på receptet** och **vilka taggar som gäller**, hämtade via
Mistral API. Användaren kontrollerar bara förslagen och trycker "Spara recept".
Inget sparas någonsin automatiskt – människan godkänner alltid.

## Flöde
1. Användaren klistrar in/ändrar URL i fältet `f-url` (vid blur eller Enter).
2. SPA:n anropar `POST /api/suggest.php` med `{ "url": "..." }` (debounce ~500 ms).
3. Servern hämtar sidan, extraherar titel/text, hämtar alla taggar från DB och
   anropar Mistral API som ska svara med strikt JSON.
4. Svaret förfyller formuläret: `f-namn` får förslaget, tagg-pills för valda
   taggar markeras (gröna). Användaren kan ändra allt innan spar.

## API: `public/api/suggest.php`
- `POST { "url": "https://..." }` → `200 { "Namn": "...", "tags": [1, 5], "source": "page|url|none" }`
- `400` vid ogiltig/icke-publik URL, `502` vid fel mot Mistral/hämtning,
  `200 { "Namn": "", "tags": [], "source": "none" }` som fallback (formuläret töms inte).

## Begränsningar
- All DB-åtkomst via `App\Db::query()` med platshållare – aldrig rå SQL.
- Mistral API-nyckel (`MISTRAL_API_KEY` i `.env`, via `env()`) får bara användas
  server-side – aldrig i klient-JS. `.env` ligger i `.gitignore`.
- SSRF-skydd: URL måste vara http/https; privata/loopback/reservade IP-adresser
  blockeras (lös host och kontrollera mot 10/8, 172.16/12, 192.168/16, 127/8, 169.254/16, ::1 m.fl.).
- Hämta max ~100 KB av sidan, timeout 5 s, rimlig User-Agent.
- Endast `<title>`, meta description, og:image samt begränsad brödtext skickas till Mistral.
- Mistral-prompten kräver svar i strikt JSON: `{ "Namn": "...", "tags": [...] }`
  där `tags` bara får innehålla tag_id:n som finns i DB. Servern validerar svaret
  mot DB-listan och trunkerar Namn till 30 tecken (kolumngräns).
- Fallback-kedja: sidinnehåll → om det saknas/misslyckas, försök gissa enbart från
  URL-slug → annars `source: "none"` och formuläret lämnas orört.
- Debounce i klienten så vi inte spammar API:t; tydlig "Hämtar förslag…"-indikator.
- NAS:en behöver utgående internet och PHP-curl (eller allow_url_fopen).
- Kostnad: ett anrop per URL – håll prompten kort, max ~2000 tokens sidtext.
- Integritet: sidinnehåll skickas till Mistral – dokumentera detta i README.

## Acceptanskriterier
- POST /api/suggest.php med giltig publik URL svarar 200 med Namn + giltiga tag_id:n.
- URL till privat IP (t.ex. `http://192.168.1.10/`) svarar 400.
- Saknas `MISTRAL_API_KEY` svarar endpoint 502 med tydligt fel (ingen krasch).
- Svar från Mistral som innehåller ogiltiga tag_id:n filtreras bort server-side.
- Vid timeout/fel svarar endpoint 200 med `source: "none"` och klienten ändrar inget i formuläret.
- I SPA:n: klistra URL → efter blur visas "Hämtar förslag…" → Namn fylls i och
  tagg-pills blir gröna; användaren kan ändra allt innan "Spara recept".
- Ingen data skrivs till DB av suggest-endpointen (endast läsning).
- Tester (mot ReceptDB_test) täcker: giltig URL (mockad Mistral), privat-IP-block,
  saknad API-nyckel, ogiltiga tag_id:n i AI-svaret.
