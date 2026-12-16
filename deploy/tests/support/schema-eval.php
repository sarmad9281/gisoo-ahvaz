<?php

/**
 * Test-only helper: run the release schema evaluation (SchemaContract) against
 * a release directory and a SQLite database file, printing the JSON result.
 *
 * Usage: php schema-eval.php <repo-root> <release-dir> <sqlite-file>
 * Not part of the deployed application; never shipped in release artifacts.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$repo = $argv[1] ?? '';
$release = $argv[2] ?? '';
$db = $argv[3] ?? '';
if ($repo === '' || $release === '' || $db === '') {
    fwrite(STDERR, "usage: schema-eval.php <repo-root> <release-dir> <sqlite-file>\n");
    exit(2);
}
require $repo . '/deploy/lib/Util.php';
require $repo . '/deploy/lib/SchemaContract.php';

try {
    $pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $result = \GisooRelease\SchemaContract::evaluateRelease($release, $pdo);
} catch (Throwable $e) {
    $result = ['ok' => false, 'error' => $e->getMessage()];
}
echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
