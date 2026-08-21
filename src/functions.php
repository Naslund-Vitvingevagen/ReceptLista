<?php

if (!function_exists('env')) {
    /**
     * Lasare som fungerar oavsett OM variabeln kom fran Dockers env_file,
     * fran en .env-fil inlast av phpdotenv, eller redan fanns i miljon
     * (t.ex. satt av GitHub Actions).
     */
    function env(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return ($value === false || $value === null || $value === '')
            ? $default
            : (string) $value;
    }
}
