<?php

/*
 * Fails the build when the tests cover too little of a folder (H12).
 *
 *   php scripts/coverage-check.php <clover.xml> <folder> <minimum %>
 *
 * Prints the folder's coverage and its least covered files, so it is
 * clear where tests help most.
 */

[$script, $report, $folder, $minimum] = array_pad($argv, 4, null);

if (! is_string($report) || ! is_file($report) || ! is_string($folder) || ! is_numeric($minimum)) {
    fwrite(STDERR, "Usage: php {$script} <clover.xml> <folder> <minimum %>\n");
    exit(2);
}

$xml = simplexml_load_file($report);

if ($xml === false) {
    fwrite(STDERR, "Can't read {$report}.\n");
    exit(2);
}

$root = rtrim(str_replace('\\', '/', (string) realpath(__DIR__.'/..')), '/').'/';
$prefix = $root.trim($folder, '/').'/';
$statements = 0;
$covered = 0;
$files = [];

foreach ($xml->xpath('//file') ?: [] as $file) {
    $path = str_replace('\\', '/', (string) $file['name']);

    if (! str_starts_with($path, $prefix)) {
        continue;
    }

    $total = (int) $file->metrics['statements'];
    $done = (int) $file->metrics['coveredstatements'];
    $statements += $total;
    $covered += $done;

    if ($total > 0) {
        $files[substr($path, strlen($root))] = [$done, $total];
    }
}

$percent = $statements > 0 ? 100 * $covered / $statements : 100.0;

printf("%s: %.1f%% of %d statements covered (minimum %s%%).\n", $folder, $percent, $statements, $minimum);

uasort($files, fn (array $a, array $b) => $a[0] / $a[1] <=> $b[0] / $b[1]);

foreach (array_slice($files, 0, 15, true) as $path => [$done, $total]) {
    printf("  %5.1f%%  %s (%d of %d)\n", 100 * $done / $total, $path, $done, $total);
}

exit($percent + 1e-9 < (float) $minimum ? 1 : 0);
