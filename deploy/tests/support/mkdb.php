<?php

/**
 * Test-only fixture: builds a small SQLite database from database/schema.sql so
 * the real application can run its home page and the release health probe can
 * check DB connectivity + core tables without a MySQL server.
 *
 * Usage: php mkdb.php <sqlite-file> <schema.sql>
 * Not part of the deployed application; never shipped in release artifacts.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$dbFile = $argv[1] ?? '';
$schemaFile = $argv[2] ?? '';
if ($dbFile === '' || $schemaFile === '' || !is_file($schemaFile)) {
    fwrite(STDERR, "usage: mkdb.php <sqlite-file> <schema.sql>\n");
    exit(2);
}

$schema = (string) file_get_contents($schemaFile);
// Keep only CREATE TABLE statements; drop MySQL-only clauses.
$statements = explode(";\n", $schema);
$converted = [];
foreach ($statements as $statement) {
    $statement = trim($statement);
    if (stripos($statement, 'CREATE TABLE') !== 0 && stripos($statement, "CREATE TABLE") === false) {
        continue;
    }
    if (stripos($statement, 'CREATE TABLE') !== 0) {
        $pos = stripos($statement, 'CREATE TABLE');
        if ($pos === false) {
            continue;
        }
        $statement = substr($statement, $pos);
    }
    $lines = preg_split('/\R/', $statement) ?: [];
    $kept = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (preg_match('/^(UNIQUE\s+KEY|KEY|FULLTEXT|CONSTRAINT|INDEX)\b/i', $trimmed) === 1) {
            continue;
        }
        $line = preg_replace('/\bAUTO_INCREMENT\b/i', '', $line) ?? $line;
        // Keep UNSIGNED: SQLite stores it as part of the declared type name, so
        // the fixture reports "BIGINT UNSIGNED" exactly like MySQL's COLUMN_TYPE
        // and the schema contract checks run the same comparison as production.
        $line = preg_replace('/\bENUM\s*\([^)]*\)/i', 'TEXT', $line) ?? $line;
        $line = preg_replace('/\bJSON\b/i', 'TEXT', $line) ?? $line;
        $line = preg_replace('/\bON UPDATE CURRENT_TIMESTAMP\b/i', '', $line) ?? $line;
        $line = preg_replace('/\)\s*ENGINE\s*=.*$/i', ')', $line) ?? $line;
        $kept[] = $line;
    }
    $sql = implode("\n", $kept);
    $sql = preg_replace('/,\s*\)/', "\n)", $sql) ?? $sql;
    $converted[] = rtrim($sql, " \t\n\r;,");
}

@unlink($dbFile);
$pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach ($converted as $sql) {
    try {
        $pdo->exec($sql);
    } catch (Throwable $e) {
        fwrite(STDERR, 'schema statement failed: ' . $e->getMessage() . "\n" . substr($sql, 0, 400) . "\n");
        exit(3);
    }
}

$pdo->exec("INSERT INTO settings (`key`, `value_json`) VALUES ('site_lock_enabled', 'false')");
$pdo->exec("INSERT INTO categories (id, parent_id, name, slug, description, image, sort_order, is_active) VALUES (1, NULL, 'عطر و ادکلن', 'perfume', 'عطرهای اورجینال', 'icons/3d/perfume.svg', 1, 1)");
$pdo->exec("INSERT INTO categories (id, parent_id, name, slug, description, image, sort_order, is_active) VALUES (2, NULL, 'مراقبت پوست', 'skincare', 'مراقبت پوست', 'icons/3d/skincare.svg', 2, 1)");
$pdo->exec("INSERT INTO products (id, category_id, name, slug, sku, description, short_description, price_toman, sale_price_toman, stock, brand, is_active, is_featured, created_at) VALUES (1, 1, 'ادکلن تست', 'test-perfume', 'TST-001', 'توضیح تست', 'کوتاه', 1000000, 900000, 5, 'برند', 1, 1, '2026-12-01 10:00:00')");

echo "DB_READY " . count($converted) . " tables\n";
