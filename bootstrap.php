<?php

// Delas av public/api/*.php OCH av testerna (se phpunit.xml).
// Lokalt (docker compose) kommer env-variabler redan via env_file,
// men pa NAS:en (Apache/nginx via Web Station) finns ingen sadan
// mekanism - dar maste .env lasas in har, manuellt.

require __DIR__ . '/vendor/autoload.php';

if (file_exists(__DIR__ . '/.env')) {
    Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();
}
