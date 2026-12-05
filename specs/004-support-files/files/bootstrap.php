<?php
// bootstrap.php - "startmotorn" som alla API-filer i public/api/ laddar först.
// 1. Laddar Composer-autoloadaren (så klasser i src/ hittas, PSR-4).
// 2. Laddar src/functions.php (env()).
// 3. Läser in .env om filen finns (t.ex. på Synology NAS).

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/functions.php';

$envFile = __DIR__ . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
