<?php
// src/functions.php
// env() - den ENDA funktion som läser miljövariabler.
// Använd alltid env('DB_NAME') i koden - anropa aldrig getenv() direkt.

if (!function_exists('env')) {
    /**
     * Läs en miljövariabel. Fungerar både med Dockers env_file
     * och med .env-fil som laddas av bootstrap.php på NAS:en.
     */
    function env(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }
        // getenv() används bara här inne, som sista utväg - aldrig ute i koden.
        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }
        return $default;
    }
}
