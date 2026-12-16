<?php

/**
 * Test-only fixture helper: execute one SQL statement against the SQLite test
 * database used by the release health fixtures.
 *
 * Usage: php dbfix.php <sqlite-file> <sql-statement>
 * Not part of the deployed application; never shipped in release artifacts.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$dbFile = $argv[1] ?? '';
$sql = $argv[2] ?? '';
if ($dbFile === '' || $sql === '' || !is_file($dbFile)) {
    fwrite(STDERR, "usage: dbfix.php <sqlite-file> <sql>\n");
    exit(2);
}

try {
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec($sql);
} catch (Throwable $e) {
    fwrite(STDERR, 'dbfix failed: ' . $e->getMessage() . "\n");
    exit(3);
}

echo "DBFIX_OK\n";
