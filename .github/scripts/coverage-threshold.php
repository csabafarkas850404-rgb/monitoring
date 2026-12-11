<?php

/*
 * A PHPUnit clover-riportjából a teljes sorlefedettség (statements), és hiba,
 * ha a küszöb alatt van - a tests.yml PHPUnit jobja hívja. A PHPUnit maga nem
 * tud minimum-lefedettséget érvényesíteni.
 *
 * Használat: php coverage-threshold.php <clover.xml> <küszöb százalékban>
 */

[, $path, $threshold] = $argv + [null, null, null];

if ($path === null || $threshold === null || ! is_file($path)) {
    fwrite(STDERR, "Használat: php coverage-threshold.php <clover.xml> <küszöb>\n");
    exit(2);
}

$metrics = simplexml_load_file($path)->project->metrics;
$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percentage = $statements > 0 ? $covered / $statements * 100 : 0.0;

printf("Sorlefedettség: %.2f%% (%d / %d), küszöb: %.2f%%\n", $percentage, $covered, $statements, (float) $threshold);

if ($percentage < (float) $threshold) {
    fwrite(STDERR, "::error::A sorlefedettség a küszöb alá esett.\n");
    exit(1);
}
