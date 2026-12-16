<?php
/** One-shot pre-cutover check. Reads the database and artifact; never initializes or deploys. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$domain = '/home/gisooahv/domains/gisooahvaz.ir';
$dir = $domain . '/release-tool';
if (is_link(__DIR__) || realpath(__DIR__) !== $dir || ((fileperms($dir) & 0022) !== 0)) { exit(1); }
umask(0077);
$lock = @fopen($dir . '/.precutover-once.lock', 'x');
if ($lock === false) { exit(0); }
fclose($lock);
$report = ['result' => 'failed', 'artifact_verified' => false, 'database_connected' => false, 'schema_ok' => false];
$tmp = null;
register_shutdown_function(static function () use ($dir, &$report, &$tmp): void {
    if (is_string($tmp) && str_starts_with($tmp, $dir . '/.schema-preflight-') && is_dir($tmp) && !is_link($tmp)) {
        @unlink($tmp . '/database/schema.sql');
        @unlink($tmp . '/database/schema-contract.json');
        @rmdir($tmp . '/database');
        @rmdir($tmp);
    }
    $last = error_get_last();
    if (is_array($last) && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $report['result'] = 'failed';
        $report['error'] = 'fatal_preflight_error';
    }
    file_put_contents($dir . '/precutover.log', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
});
try {
    $sha = '95c928bfa516d0aa269e7610b3dee81c0508c235';
    $name = 'gisoo-ahvaz-' . $sha;
    $archive = $dir . '/' . $name . '.zip';
    $source = $dir . '/' . $name;
    if (!class_exists('ZipArchive') || is_link($archive) || !is_file($archive)
        || !hash_equals('3ddd39e1d81d33a9fdbeb39e5d5ca35f075e2506f0b28aa19e177eb0b87f4193', hash_file('sha256', $archive))) {
        throw new RuntimeException('archive_integrity_failed');
    }
    foreach ([$source, $source . '/deploy', $source . '/deploy/lib'] as $path) {
        if (is_link($path) || realpath($path) !== $path || !is_dir($path) || ((fileperms($path) & 0022) !== 0)) {
            throw new RuntimeException('unsafe_tool_path');
        }
    }
    $zip = new ZipArchive();
    if ($zip->open($archive) !== true) { throw new RuntimeException('archive_open_failed'); }
    $classes = ['Util.php', 'Http.php', 'Artifact.php', 'Provenance.php', 'SchemaContract.php'];
    foreach ($classes as $file) {
        $path = $source . '/deploy/lib/' . $file;
        $bytes = $zip->getFromName($name . '/deploy/lib/' . $file);
        if (!is_string($bytes) || is_link($path) || !is_file($path) || ((fileperms($path) & 0022) !== 0)
            || !hash_equals(hash('sha256', $bytes), hash_file('sha256', $path))) {
            throw new RuntimeException('tool_integrity_failed');
        }
    }
    $schema = $zip->getFromName($name . '/database/schema.sql');
    $contract = $zip->getFromName($name . '/database/schema-contract.json');
    $zip->close();
    if (!is_string($schema) || !is_string($contract)) { throw new RuntimeException('archive_schema_missing'); }
    $tmp = $dir . '/.schema-preflight-' . bin2hex(random_bytes(8));
    if (!mkdir($tmp, 0700) || !mkdir($tmp . '/database', 0700)
        || file_put_contents($tmp . '/database/schema.sql', $schema) === false
        || file_put_contents($tmp . '/database/schema-contract.json', $contract) === false) {
        throw new RuntimeException('scratch_creation_failed');
    }
    foreach ($classes as $file) { require_once $source . '/deploy/lib/' . $file; }
    // Never allow cron environment to redirect verification to a different repository or API.
    putenv('GISOO_RELEASE_API_BASE');
    putenv('GISOO_RELEASE_REPO_SLUG');
    try {
        $provenance = \GisooRelease\Provenance::verifyArchive($archive, $sha);
    } catch (Throwable $e) {
        throw new RuntimeException('github_provenance_check_failed');
    }
    $report['artifact_verified'] = ($provenance['commit_sha'] ?? null) === $sha;
    if (!$report['artifact_verified']) { throw new RuntimeException('github_provenance_mismatch'); }
    try {
        $pdo = \GisooRelease\SchemaContract::connectFromSharedConfig($domain . '/app/config/config.local.php');
        $report['database_connected'] = true;
        $schemaResult = \GisooRelease\SchemaContract::evaluateRelease($tmp, $pdo);
    } catch (Throwable $e) {
        throw new RuntimeException('database_check_failed');
    }
    $report['schema_ok'] = ($schemaResult['ok'] ?? false) === true;
    $report['schema_checked'] = (int) ($schemaResult['checked'] ?? 0);
    if (!$report['schema_ok']) {
        // Metadata only: no row data, connection details, or credentials.
        $report['schema_missing'] = array_slice((array) ($schemaResult['missing'] ?? []), 0, 30);
        $report['schema_error'] = (string) ($schemaResult['reason'] ?? 'schema_check_failed');
        throw new RuntimeException('schema_check_failed');
    }
    $report['result'] = 'ok';
    $report['target_sha'] = $sha;
} catch (Throwable $e) {
    // Do not log exception details from DB/config or HTTP clients.
    $allowed = ['archive_integrity_failed','unsafe_tool_path','archive_open_failed','tool_integrity_failed',
        'archive_schema_missing','scratch_creation_failed','github_provenance_check_failed','github_provenance_mismatch',
        'database_check_failed','schema_check_failed'];
    $report['error'] = in_array($e->getMessage(), $allowed, true) ? $e->getMessage() : 'preflight_unexpected_error';
    exit(1);
}
