<?php

/*
 * Hiba, ha a futó PHP régebbi, mint a composer.json extra.monitoring.minimum-php-version
 * értéke. A Composer nem auditálja magát a PHP-t, ezért a minimumot kézzel
 * kell emelni, amikor a php.net egy biztonsági kiadást közöl
 * (https://www.php.net/releases/ - "security" címkés kiadás).
 *
 * Hívja: a tests.yml security-audit jobja és a docker/production/Dockerfile
 * (utóbbi inline, mert a .github mappa nincs az image-ben).
 *
 * Használat: php check-php-version.php [composer.json útvonala]
 */

$path = $argv[1] ?? __DIR__.'/../../composer.json';
$minimum = json_decode((string) file_get_contents($path), true)['extra']['monitoring']['minimum-php-version'] ?? null;

if ($minimum === null) {
    fwrite(STDERR, "Hiányzik az extra.monitoring.minimum-php-version a composer.json-ból.\n");
    exit(2);
}

printf("PHP %s, minimum: %s\n", PHP_VERSION, $minimum);

if (version_compare(PHP_VERSION, $minimum, '<')) {
    fwrite(STDERR, "A PHP verzió a minimum alatt van (ismert biztonsági javítások hiányoznak) - frissítsd az image-et (docker compose build --pull php).\n");
    exit(1);
}
