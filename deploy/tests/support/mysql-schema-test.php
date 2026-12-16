<?php

/**
 * CI-only integration test: release schema requirements against a REAL
 * MySQL/MariaDB server with native PHP (pdo_mysql).
 *
 * Run by .github/workflows/deploy-tests.yml against a disposable MySQL service
 * container. Requires env:
 *   GISOO_CI_MYSQL_HOST, GISOO_CI_MYSQL_PORT (default 3306),
 *   GISOO_CI_MYSQL_DB, GISOO_CI_MYSQL_USER (root), GISOO_CI_MYSQL_PASSWORD
 *
 * It never touches production: the database is the CI service's throwaway
 * schema. It proves, on the real MySQL path of SchemaContract:
 *   A. schema.sql containment + contract against a real MySQL schema (5.7/8.0
 *      information_schema COLUMN_TYPE forms);
 *   B. the 4B-style requirement (`products.inventory_version`) fails before the
 *      column exists and passes once the additive migration is applied;
 *   C. inconsistent definitions (type / nullability / default) are reported;
 *   D. a user whose grants hide the schema metadata fails closed explicitly;
 *   E. `deploy/release.php schema-check` works end-to-end on a verified
 *      release tree (manifest digest binding + MySQL introspection);
 *   F. the real health probe (`deploy/probe/health.php release ...`) renders
 *      the application on native PHP with MySQL: ok for the baseline release,
 *      fails `schema_mismatch [products.inventory_version: column missing]`
 *      for the 4B-style release while the column is absent (the app itself
 *      still renders on this branch), and passes once the column is added.
 *
 * Not part of the deployed application; never shipped in release artifacts.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$repo = dirname(__DIR__, 3);
require $repo . '/deploy/lib/Util.php';
require $repo . '/deploy/lib/SchemaContract.php';
require $repo . '/deploy/lib/Layout.php';
require $repo . '/deploy/lib/Artifact.php';

use GisooRelease\Artifact;
use GisooRelease\SchemaContract;
use GisooRelease\Util;

$host = getenv('GISOO_CI_MYSQL_HOST') ?: '127.0.0.1';
$port = (int) (getenv('GISOO_CI_MYSQL_PORT') ?: 3306);
$name = getenv('GISOO_CI_MYSQL_DB') ?: '';
$user = getenv('GISOO_CI_MYSQL_USER') ?: 'root';
$pass = getenv('GISOO_CI_MYSQL_PASSWORD') ?: '';
if ($name === '') {
    fwrite(STDERR, "GISOO_CI_MYSQL_DB is required\n");
    exit(2);
}

$passed = 0;
$failed = 0;
$failures = [];

function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "  PASS mysql: $name\n";
    } else {
        $failed++;
        $failures[] = $name . ($detail !== '' ? ' — ' . $detail : '');
        echo "  FAIL mysql: $name" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}

function connect(string $host, int $port, string $name, string $user, string $pass): PDO
{
    return new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name),
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

/** Execute a .sql file statement by statement (comments and blank lines skipped). */
function runSqlFile(PDO $pdo, string $file): void
{
    $sql = (string) file_get_contents($file);
    $lines = preg_split('/\R/', $sql) ?: [];
    $buffer = '';
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        $buffer .= $line . "\n";
        if (str_ends_with(rtrim($line), ';')) {
            $pdo->exec(rtrim(trim($buffer), ';'));
            $buffer = '';
        }
    }
}

/** Build a verified release directory (manifest with digest binding) for tests. */
function buildReleaseDir(string $source, string $releaseDir, string $sha, ?callable $mutate = null): void
{
    Util::rrmdir($releaseDir);
    Util::ensureDir($releaseDir, 0755);
    foreach (['public', 'src', 'config', 'database', 'docs'] as $dir) {
        Util::copyTree($source . '/' . $dir, $releaseDir . '/' . $dir);
    }
    @unlink($releaseDir . '/config/config.local.php');
    @unlink($releaseDir . '/public/uploads/.htaccess');
    @unlink($releaseDir . '/public/uploads/.gitkeep');
    if (is_dir($releaseDir . '/public/uploads')) {
        Util::rrmdir($releaseDir . '/public/uploads');
    }
    if ($mutate !== null) {
        $mutate($releaseDir);
    }
    $symlinks = [];
    $files = Util::listFiles($releaseDir, $symlinks);
    $manifestFiles = [];
    foreach ($files as $relative) {
        if ($relative === 'release.json') {
            continue;
        }
        $manifestFiles[$relative] = [
            'sha256' => (string) hash_file('sha256', $releaseDir . '/' . $relative),
            'size' => (int) filesize($releaseDir . '/' . $relative),
        ];
    }
    ksort($manifestFiles, SORT_STRING);
    $contractFile = $releaseDir . '/' . SchemaContract::RELEASE_PATH;
    $contractRecord = is_file($contractFile)
        ? ['path' => SchemaContract::RELEASE_PATH, 'sha256' => (string) hash_file('sha256', $contractFile)]
        : null;
    $manifest = [
        'format' => 2,
        'sha' => $sha,
        'prepared_at' => Util::now(),
        'tree_hash' => Artifact::treeHash($manifestFiles),
        'file_count' => count($manifestFiles),
        'provenance' => [
            'source' => Artifact::PROVENANCE_SOURCE_GITHUB,
            'api_base' => 'https://api.github.com',
            'commit_sha' => $sha,
            'tree_sha' => str_repeat('a', 40),
            'verified_at' => Util::now(),
            'archive_sha256' => str_repeat('b', 64),
        ],
        'schema_contract' => $contractRecord,
        'files' => $manifestFiles,
    ];
    file_put_contents($releaseDir . '/release.json', Util::jsonPretty($manifest));
}

/** The Phase 4B mutation: schema.sql gains products.inventory_version + contract rule. */
function mutate4b(string $releaseDir): void
{
    $schemaFile = $releaseDir . '/' . SchemaContract::SCHEMA_PATH;
    $sql = (string) file_get_contents($schemaFile);
    $sql = str_replace(
        "  `stock` INT UNSIGNED NOT NULL DEFAULT 0,\n",
        "  `stock` INT UNSIGNED NOT NULL DEFAULT 0,\n  `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0,\n",
        $sql
    );
    file_put_contents($schemaFile, $sql);
    $contractFile = $releaseDir . '/' . SchemaContract::RELEASE_PATH;
    $contract = json_decode((string) file_get_contents($contractFile), true);
    $contract['release'] = 'phase4b-inventory-version';
    $contract['requires'][] = [
        'table' => 'products',
        'column' => 'inventory_version',
        'type' => 'BIGINT UNSIGNED',
        'nullable' => false,
        'default' => '0',
    ];
    file_put_contents($contractFile, json_encode($contract, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
}

$tmpRoot = sys_get_temp_dir() . '/gisoo-mysql-schema-' . bin2hex(random_bytes(4));
Util::ensureDir($tmpRoot, 0755);

try {
    $pdo = connect($host, $port, $name, $user, $pass);

    // Start from the repository schema (disposable CI database only).
    runSqlFile($pdo, $repo . '/database/schema.sql');

    // ---- A) baseline release vs real MySQL schema ----
    $base = SchemaContract::evaluateRelease($repo, $pdo);
    check(
        'baseline release schema requirements satisfied on real MySQL',
        $base['ok'] === true && $base['contract_status'] === 'present'
        && $base['schema_sql_status'] === 'ok' && $base['checked'] > 200 && $base['missing'] === [],
        json_encode($base)
    );

    // ---- B) 4B-style release without / with the column ----
    $rel4b = $tmpRoot . '/rel4b';
    buildReleaseDir($repo, $rel4b, str_repeat('1', 40), 'mutate4b');
    $missing = SchemaContract::evaluateRelease($rel4b, $pdo);
    check(
        '4B-style release fails before inventory_version exists (real MySQL metadata)',
        $missing['ok'] === false && $missing['schema_sql_status'] === 'ok'
        && in_array('products.inventory_version: column missing', $missing['missing'], true),
        json_encode($missing)
    );
    // Additive migration (disposable CI DB only): the exact 4B column definition.
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `stock`');
    $withCol = SchemaContract::evaluateRelease($rel4b, $pdo);
    check(
        '4B-style release passes once inventory_version exists (BIGINT UNSIGNED NOT NULL DEFAULT 0)',
        $withCol['ok'] === true && $withCol['missing'] === [] && $withCol['checked'] > 200,
        json_encode($withCol)
    );

    // ---- C) inconsistent definitions reported with MySQL type strings ----
    $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` INT NOT NULL DEFAULT 0');
    $wrongType = SchemaContract::evaluateRelease($rel4b, $pdo);
    $typeLine = $wrongType['missing'][0] ?? '';
    check(
        'wrong column type reported (MySQL reports int -> declared BIGINT UNSIGNED)',
        $wrongType['ok'] === false
        && preg_match('/^products\.inventory_version: type int(\(\d+\))? does not match declared BIGINT UNSIGNED$/i', $typeLine) === 1,
        json_encode($wrongType['missing'])
    );
    $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NULL DEFAULT 0');
    $nullable = SchemaContract::evaluateRelease($rel4b, $pdo);
    check(
        'nullable mismatch reported (column is NULL-able)',
        $nullable['ok'] === false
        && in_array('products.inventory_version: nullable mismatch (actual nullable)', $nullable['missing'], true),
        json_encode($nullable['missing'])
    );
    $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 5');
    $default = SchemaContract::evaluateRelease($rel4b, $pdo);
    check(
        'default mismatch reported (column default is 5)',
        $default['ok'] === false
        && in_array('products.inventory_version: default mismatch (actual 5)', $default['missing'], true),
        json_encode($default['missing'])
    );
    $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0');

    // ---- D) hidden schema metadata (user without grants) fails closed ----
    $limitedUser = 'gisoo_ci_limited';
    $limitedPass = 'ci-limited-password';
    try {
        $pdo->exec("DROP USER IF EXISTS '$limitedUser'@'%'");
        $pdo->exec("CREATE USER '$limitedUser'@'%' IDENTIFIED BY '$limitedPass'");
        // Can connect to the database and read one table, but holds no
        // privilege on the others; information_schema therefore hides their
        // columns from this account even though the tables exist.
        $pdo->exec("GRANT SELECT ON `$name`.`settings` TO '$limitedUser'@'%'");
        $limited = connect($host, $port, $name, $limitedUser, $limitedPass);
        $hidden = SchemaContract::evaluateRelease($rel4b, $limited);
        check(
            'user whose grants hide schema metadata gets an explicit failure (fail closed)',
            $hidden['ok'] === false && $hidden['error'] === null
            && in_array('products: table missing', $hidden['missing'], true),
            json_encode($hidden)
        );
    } catch (Throwable $e) {
        check('limited-privilege metadata check', false, $e->getMessage());
    } finally {
        try {
            $pdo->exec("DROP USER IF EXISTS '$limitedUser'@'%'");
        } catch (Throwable $ignored) {
        }
    }

    // ---- E) CLI schema-check on a verified release tree (MySQL) ----
    $siteRoot = $tmpRoot . '/site';
    $shaGood = str_repeat('2', 40);
    Util::ensureDir($siteRoot . '/releases', 0755);
    Util::ensureDir($siteRoot . '/shared/uploads', 0755);
    buildReleaseDir($repo, $siteRoot . '/releases/' . $shaGood, $shaGood, 'mutate4b');
    $sharedConfig = $siteRoot . '/shared/config.local.php';
    file_put_contents($sharedConfig, "<?php\nreturn " . var_export([
        'app' => ['name' => 'ci', 'base_url' => '', 'debug' => false, 'timezone' => 'Asia/Tehran'],
        'db' => ['dsn' => sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name), 'host' => $host, 'port' => $port, 'name' => $name, 'user' => $user, 'pass' => $pass, 'charset' => 'utf8mb4'],
        'owner' => ['username' => 'ci', 'password' => '', 'password_hash' => ''],
        'features' => ['zarinpal' => false, 'card_transfer' => true, 'sms' => false],
    ], true) . ";\n");
    $releaseCli = $repo . '/deploy/release.php';
    $cmd = sprintf(
        'php %s schema-check --sha=%s --root=%s --json 2>&1',
        escapeshellarg($releaseCli),
        escapeshellarg($shaGood),
        escapeshellarg($siteRoot)
    );
    exec($cmd, $out, $code);
    $json = json_decode(implode("\n", $out), true);
    check(
        'CLI schema-check ok on verified release against real MySQL (column present)',
        $code === 0 && is_array($json) && ($json['result'] ?? null) === 'ok' && ($json['schema_ok'] ?? null) === true
        && ($json['contract_status'] ?? null) === 'present' && ($json['checked'] ?? 0) > 200,
        implode("\n", $out)
    );
    $out = [];
    $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
    exec($cmd, $out, $code);
    $json = json_decode(implode("\n", $out), true);
    check(
        'CLI schema-check fails listing inventory_version when the column is absent (exit 1)',
        $code === 1 && is_array($json) && ($json['result'] ?? null) === 'failed'
        && in_array('products.inventory_version: column missing', (array) ($json['missing'] ?? []), true),
        implode("\n", $out)
    );
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0');
    $out = [];

    // ---- F) real health probe on native PHP with MySQL ----
    // Baseline release (this branch): schema.sql has no inventory_version.
    $shaBase = str_repeat('3', 40);
    buildReleaseDir($repo, $siteRoot . '/releases/' . $shaBase, $shaBase);
    $runProbe = function (string $sha) use ($repo, $siteRoot, $sharedConfig): array {
        $cmd = sprintf(
            'php %s release %s %s %s %s 2>&1',
            escapeshellarg($repo . '/deploy/probe/health.php'),
            escapeshellarg($sha),
            escapeshellarg($siteRoot . '/releases/' . $sha),
            escapeshellarg($sharedConfig),
            escapeshellarg($siteRoot . '/shared/uploads')
        );
        exec($cmd, $out, $code);
        $line = '';
        foreach ($out as $l) {
            if (str_contains($l, 'GISOO_HEALTH_RESULT:')) {
                $line = $l;
            }
        }
        $decoded = null;
        if ($line !== '') {
            $pos = strpos($line, 'GISOO_HEALTH_RESULT:');
            $decoded = json_decode(substr($line, $pos + strlen('GISOO_HEALTH_RESULT:')), true);
        }
        return ['code' => $code, 'result' => is_array($decoded) ? $decoded : null, 'raw' => implode("\n", $out)];
    };
    $healthBase = $runProbe($shaBase);
    check(
        'health probe on native PHP + MySQL passes for the baseline release (schema contract + schema.sql containment ok)',
        $healthBase['result'] !== null
        && ($healthBase['result']['ok'] ?? null) === true
        && ($healthBase['result']['http_code'] ?? null) === 200
        && ($healthBase['result']['db_connected'] ?? null) === true
        && ($healthBase['result']['schema_contract_status'] ?? null) === 'present'
        && ($healthBase['result']['schema_contract_ok'] ?? null) === true
        && ($healthBase['result']['schema_sql_status'] ?? null) === 'ok'
        && ($healthBase['result']['schema_missing'] ?? null) === [],
        $healthBase['raw']
    );
    $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
    $health4bMissing = $runProbe($shaGood);
    check(
        'health probe on native PHP + MySQL fails 4B-style release when inventory_version is absent',
        $health4bMissing['result'] !== null
        && ($health4bMissing['result']['ok'] ?? null) === false
        && ($health4bMissing['result']['error'] ?? null) === 'schema_mismatch'
        && ($health4bMissing['result']['schema_contract_ok'] ?? null) === false
        && in_array('products.inventory_version: column missing', (array) ($health4bMissing['result']['schema_missing'] ?? []), true),
        $health4bMissing['raw']
    );
    $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0');
    $health4bOk = $runProbe($shaGood);
    check(
        'health probe on native PHP + MySQL passes the 4B-style release once the column exists',
        $health4bOk['result'] !== null
        && ($health4bOk['result']['ok'] ?? null) === true
        && ($health4bOk['result']['schema_contract_ok'] ?? null) === true
        && ($health4bOk['result']['schema_missing'] ?? null) === [],
        $health4bOk['raw']
    );
} catch (Throwable $e) {
    check('mysql schema test suite completed without unexpected error', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    try {
        Util::rrmdir($tmpRoot);
    } catch (Throwable $ignored) {
    }
}

echo "\nMYSQL SCHEMA TESTS: {$passed} passed, {$failed} failed\n";
if ($failures !== []) {
    echo "FAILURES:\n";
    foreach ($failures as $f) {
        echo " - $f\n";
    }
}
exit($failed === 0 ? 0 : 1);
