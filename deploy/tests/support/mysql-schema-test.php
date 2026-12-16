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
 *   G. the REAL combined PR #65 + PR #66 artifact (built from git objects,
 *      never a branch merge): its schema.sql declares products.inventory_version
 *      with type/UNSIGNED/nullability/default while its shipped
 *      schema-contract.json has NO explicit rule for that column. Proves on
 *      real MySQL/MariaDB metadata that the strict schema.sql definition
 *      comparison (Finding 1) rejects: missing column, wrong type, wrong
 *      UNSIGNED, wrong nullability, wrong default — and accepts the exact
 *      PR #66 definition; plus the previous release stays valid with the extra
 *      column present and the real combined release passes the health probe.
 *      Honest SKIP (never counted as a pass) when PR #66 objects are absent;
 *      with GISOO_REQUIRE_COMBINED_FIXTURE=1 (CI) a skip becomes a failure.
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
$skipped = 0;
$failures = [];
$skips = [];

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

/**
 * Honest skip for checks that cannot run in this environment (e.g. the PR #66
 * commit objects are missing in a shallow clone). Never counted as a pass.
 * With GISOO_REQUIRE_COMBINED_FIXTURE=1 (CI) a skip is escalated to a failure.
 */
function skip(string $name, string $reason): void
{
    global $skipped, $skips;
    if (getenv('GISOO_REQUIRE_COMBINED_FIXTURE') === '1') {
        check($name . ' [REQUIRED in CI, cannot skip]', false, $reason);
        return;
    }
    $skipped++;
    $skips[] = $name . ' — ' . $reason;
    echo "  SKIP mysql: $name — $reason\n";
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

/**
 * True when text contains a git conflict marker (line-anchored at column 0).
 * Plain substring checks would match the test tooling's own marker-detection
 * source, which is part of the combined tree.
 */
function hasConflictMarkers(string $text): bool
{
    return preg_match('/^<{7} /m', $text) === 1
        || preg_match('/^={7}$/m', $text) === 1
        || preg_match('/^>{7} /m', $text) === 1;
}

/**
 * Build the REAL combined PR #65 + PR #66 source tree from git objects only
 * (test-only; never merges into any branch, never creates/updates refs).
 *
 * Returns ['ok' => bool, 'reason' => string, 'dir' => string, 'tree' => string,
 * 'files' => int]. When PR #66's commit object is not present in this checkout
 * (shallow clone without it) the caller records an honest SKIP.
 */
function buildCombinedSource(string $repo, string $outDir): array
{
    $info = ['ok' => false, 'reason' => '', 'dir' => $outDir, 'tree' => '', 'files' => 0];
    $pr66 = '69bf6dd70d859ef8f3eaee78e7b0b0da3f344efe';
    $run = static function (array $args) use ($repo): array {
        $cmd = 'git -C ' . escapeshellarg($repo) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
        $out = [];
        $code = 0;
        exec($cmd, $out, $code);
        return ['code' => $code, 'out' => implode("\n", $out)];
    };
    $type = trim($run(['cat-file', '-t', $pr66])['out']);
    if ($type !== 'commit') {
        $info['reason'] = 'PR #66 commit ' . $pr66 . ' is not present in this checkout (shallow clone?)';
        return $info;
    }
    $head = trim($run(['rev-parse', '--verify', '--quiet', 'HEAD^{commit}'])['out']);
    if ($head === '') {
        $info['reason'] = 'HEAD is not a commit';
        return $info;
    }
    $mt = $run(['merge-tree', '--write-tree', $head, $pr66]);
    $lines = preg_split('/\R/', trim($mt['out'])) ?: [];
    $tree = trim((string) ($lines[0] ?? ''));
    if (preg_match('/\A[0-9a-f]{40}\z/', $tree) !== 1) {
        $info['reason'] = 'git merge-tree produced no tree: ' . substr($mt['out'], 0, 300);
        return $info;
    }
    Util::rrmdir($outDir);
    Util::ensureDir($outDir, 0755);
    $tar = $outDir . '.tar';
    $archive = $run(['archive', '--format=tar', '-o', $tar, $tree]);
    if ($archive['code'] !== 0 || !is_file($tar)) {
        $info['reason'] = 'git archive failed: ' . substr($archive['out'], 0, 300);
        return $info;
    }
    $untarOut = [];
    $untarCode = 0;
    exec('tar -xf ' . escapeshellarg($tar) . ' -C ' . escapeshellarg($outDir) . ' 2>&1', $untarOut, $untarCode);
    @unlink($tar);
    if ($untarCode !== 0) {
        $info['reason'] = 'tar extract failed';
        return $info;
    }
    // Resolve the single semantic conflict (src/helpers.php): PR #65 SHA-pinned
    // asset prefix + PR #66 product-upload routing, both preserved.
    $helpers = $outDir . '/src/helpers.php';
    if (is_file($helpers)) {
        $raw = (string) file_get_contents($helpers);
        if (hasConflictMarkers($raw)) {
            $conflict = '/^<{7} ([^\n]*)\n([\s\S]*?)^={7}\n([\s\S]*?)^>{7} ([0-9a-f]{40})\n/m';
            if (preg_match($conflict, $raw, $m) !== 1
                || preg_match('/defined\(\'GISOO_RELEASE_SHA\'\)\s*\?\s*\'\/assets\/\'\s*\.\s*\(string\)\s*GISOO_RELEASE_SHA\s*\.\s*\'\/\'\s*:\s*\'\/assets\/\'/', $m[2]) !== 1
                || preg_match('/\$isProductUpload = str_starts_with\(\$relativePath, \'uploads\/products\/\'\)/', $m[3]) !== 1) {
                $info['reason'] = 'unexpected src/helpers.php conflict shape';
                return $info;
            }
            $resolved = implode("\n", [
                "    \$isProductUpload = str_starts_with(\$relativePath, 'uploads/products/');",
                "    // Release layout: assets are pinned to the release SHA by the gate; product uploads live in shared/uploads.",
                "    \$assetPrefix = defined('GISOO_RELEASE_SHA') ? '/assets/' . (string) GISOO_RELEASE_SHA . '/' : '/assets/';",
                "    \$assetUrl = \$isProductUpload ? url('/' . \$relativePath) : url(\$assetPrefix . \$relativePath);",
                '',
            ]);
            file_put_contents($helpers, str_replace($m[0], $resolved, $raw));
        }
    }
    // deploy/deploy.sh + deploy_pull.php are not part of release artifacts.
    foreach (['deploy/deploy.sh', 'deploy/deploy_pull.php'] as $rel) {
        $file = $outDir . '/' . $rel;
        if (is_file($file) && hasConflictMarkers((string) file_get_contents($file))) {
            $show = $run(['show', $pr66 . ':' . $rel]);
            if ($show['code'] === 0) {
                file_put_contents($file, $show['out']);
            }
        }
    }
    // No conflict markers may remain anywhere (line-anchored check: the test
    // tooling's own source contains the marker patterns as strings).
    $leftovers = [];
    $fileCount = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($outDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $fileCount++;
        $t = (string) @file_get_contents($f->getPathname());
        if (hasConflictMarkers($t)) {
            $leftovers[] = substr($f->getPathname(), strlen($outDir) + 1);
        }
    }
    if ($leftovers !== []) {
        $info['reason'] = 'conflict markers left in: ' . implode(', ', $leftovers);
        return $info;
    }
    $info['ok'] = true;
    $info['tree'] = $tree;
    $info['files'] = $fileCount;
    return $info;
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

    // The old-release scenarios must use the genuine pre-4B tree, not the
    // current branch, whose schema already contains inventory_version.
    $baselineSha = '10806b781810e6fe4e2c809f7932e2e680a712d8';
    $baseline = $tmpRoot . '/pre-4b';
    $archive = $tmpRoot . '/pre-4b.tar';
    Util::ensureDir($baseline, 0755);
    exec('git -C ' . escapeshellarg($repo) . ' archive --format=tar -o ' . escapeshellarg($archive) . ' ' . escapeshellarg($baselineSha) . ' 2>&1', $archiveOut, $archiveCode);
    if ($archiveCode !== 0) {
        throw new RuntimeException('Cannot archive pre-4B baseline: ' . implode("\n", $archiveOut));
    }
    exec('tar -xf ' . escapeshellarg($archive) . ' -C ' . escapeshellarg($baseline) . ' 2>&1', $extractOut, $extractCode);
    if ($extractCode !== 0) {
        throw new RuntimeException('Cannot extract pre-4B baseline: ' . implode("\n", $extractOut));
    }
    $baselineSchema = (string) file_get_contents($baseline . '/database/schema.sql');
    if (str_contains($baselineSchema, '`inventory_version`')) {
        throw new RuntimeException('Pre-4B baseline unexpectedly contains inventory_version');
    }
    runSqlFile($pdo, $baseline . '/database/schema.sql');

    // ---- A) baseline release vs real MySQL schema ----
    $base = SchemaContract::evaluateRelease($baseline, $pdo);
    check(
        'baseline release schema requirements satisfied on real MySQL',
        $base['ok'] === true && $base['contract_status'] === 'present'
        && $base['schema_sql_status'] === 'ok' && $base['checked'] > 200 && $base['missing'] === [],
        json_encode($base)
    );

    // ---- B) 4B-style release without / with the column ----
    $rel4b = $tmpRoot . '/rel4b';
    buildReleaseDir($baseline, $rel4b, str_repeat('1', 40), 'mutate4b');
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
    buildReleaseDir($baseline, $siteRoot . '/releases/' . $shaGood, $shaGood, 'mutate4b');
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
    // Actual pre-4B baseline: schema.sql has no inventory_version.
    $shaBase = str_repeat('3', 40);
    buildReleaseDir($baseline, $siteRoot . '/releases/' . $shaBase, $shaBase);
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

    // ---- G) REAL combined PR #65 + PR #66 artifact on real MySQL/MariaDB ----
    // Finding 1: the synthetic mutate4b() fixture edits schema.sql AND adds an
    // explicit inventory_version rule to the contract. The REAL combined
    // artifact has the column in schema.sql but NO explicit rule in its
    // contract, so strictness must come from the schema.sql definition check.
    $combinedDir = $tmpRoot . '/combined-src';
    $combined = buildCombinedSource($repo, $combinedDir);
    if (!$combined['ok']) {
        skip('combined real artifact: definition mismatch matrix on ' . getenv('GISOO_CI_ENGINE_LABEL'), $combined['reason']);
    } else {
        $schemaText = (string) file_get_contents($combinedDir . '/database/schema.sql');
        $contractText = (string) file_get_contents($combinedDir . '/database/schema-contract.json');
        check(
            'combined artifact: schema.sql is PR #66 (digest) with inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0',
            hash('sha256', $schemaText) === 'efaf02e2f777bd75da80afc393a1ff7cd53fb25b217c27ce4077ce0806ebed82'
            && preg_match('/`stock` INT UNSIGNED NOT NULL DEFAULT 0,\n  `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0,/', $schemaText) === 1,
            'digest=' . hash('sha256', $schemaText)
        );
        $contractJson = json_decode($contractText, true);
        check(
            'combined artifact: shipped contract (PR #65 digest) has NO explicit inventory_version rule',
            hash('sha256', $contractText) === '7dd012c09e06d54ce43e5c58efc908589975c7ae6fb6c7a5bd3aa80de7b1d0c4'
            && is_array($contractJson)
            && ($contractJson['release'] ?? null) === 'storefront-baseline'
            && !in_array('inventory_version', array_map(static fn ($r) => is_array($r) ? ($r['column'] ?? null) : null, $contractJson['requires'] ?? []), true),
            substr($contractText, 0, 200)
        );
        $shaCombined = str_repeat('5', 40);
        $relCombined = $siteRoot . '/releases/' . $shaCombined;
        buildReleaseDir($combinedDir, $relCombined, $shaCombined);
        $relOld = $tmpRoot . '/relOld';
        buildReleaseDir($baseline, $relOld, str_repeat('6', 40));

        // Reset the disposable DB to the pre-4B schema (no inventory_version).
        $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');

        $evalCombined = static fn (): array => SchemaContract::evaluateRelease($relCombined, $pdo);
        $miss = $evalCombined();
        check(
            'combined: column missing rejected from schema.sql alone (contract has no rule for it)',
            $miss['ok'] === false && $miss['contract_status'] === 'present' && $miss['schema_sql_status'] === 'ok'
            && in_array('products.inventory_version: column missing', $miss['missing'], true),
            json_encode($miss['missing'])
        );
        $oldOnPre4b = SchemaContract::evaluateRelease($relOld, $pdo);
        check(
            'combined: previous release valid on the pre-4B DB (version-aware)',
            $oldOnPre4b['ok'] === true && $oldOnPre4b['missing'] === [],
            json_encode($oldOnPre4b['missing'])
        );

        // Wrong type: INT (signed).
        $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` INT NOT NULL DEFAULT 0');
        $wrongInt = $evalCombined();
        check(
            'combined: wrong type INT rejected (MySQL COLUMN_TYPE int vs schema.sql BIGINT UNSIGNED)',
            $wrongInt['ok'] === false
            && preg_match('/^products\.inventory_version: type int(\(\d+\))? does not match declared BIGINT UNSIGNED$/i', $wrongInt['missing'][0] ?? '') === 1,
            json_encode($wrongInt['missing'])
        );

        // Wrong UNSIGNED flag: BIGINT signed.
        $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
        $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT NOT NULL DEFAULT 0');
        $wrongSigned = $evalCombined();
        check(
            'combined: wrong UNSIGNED flag rejected (signed bigint vs BIGINT UNSIGNED)',
            $wrongSigned['ok'] === false
            && preg_match('/^products\.inventory_version: type bigint(\(\d+\))? does not match declared BIGINT UNSIGNED$/i', $wrongSigned['missing'][0] ?? '') === 1,
            json_encode($wrongSigned['missing'])
        );

        // Wrong nullability.
        $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
        $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NULL DEFAULT 0');
        $wrongNull = $evalCombined();
        check(
            'combined: wrong nullability rejected (column is NULL-able)',
            $wrongNull['ok'] === false
            && in_array('products.inventory_version: nullable mismatch (actual nullable)', $wrongNull['missing'], true),
            json_encode($wrongNull['missing'])
        );

        // Wrong default.
        $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
        $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 5');
        $wrongDefault = $evalCombined();
        check(
            'combined: wrong default rejected (5 vs declared 0)',
            $wrongDefault['ok'] === false
            && in_array('products.inventory_version: default mismatch (actual 5)', $wrongDefault['missing'], true),
            json_encode($wrongDefault['missing'])
        );

        // Exact PR #66 definition (the operator migration's ALTER).
        $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
        $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `stock`');
        $correct = $evalCombined();
        check(
            'combined: exact PR #66 definition accepted (BIGINT UNSIGNED NOT NULL DEFAULT 0)',
            $correct['ok'] === true && $correct['missing'] === [] && $correct['checked'] > 200,
            json_encode($correct['missing'])
        );
        $oldWithExtra = SchemaContract::evaluateRelease($relOld, $pdo);
        check(
            'combined: previous release stays valid on the DB with the extra column (rollback safety)',
            $oldWithExtra['ok'] === true && $oldWithExtra['missing'] === [],
            json_encode($oldWithExtra['missing'])
        );

        // Real health probe of the combined release on native PHP + MySQL, and
        // of the combined release with the column dropped again (fail closed).
        $probeCombinedOk = $runProbe($shaCombined);
        check(
            'combined: health probe on native PHP + MySQL passes the real combined release',
            $probeCombinedOk['result'] !== null
            && ($probeCombinedOk['result']['ok'] ?? null) === true
            && ($probeCombinedOk['result']['schema_contract_ok'] ?? null) === true
            && ($probeCombinedOk['result']['schema_sql_status'] ?? null) === 'ok'
            && ($probeCombinedOk['result']['schema_missing'] ?? null) === [],
            $probeCombinedOk['raw']
        );
        $pdo->exec('ALTER TABLE `products` DROP COLUMN `inventory_version`');
        $probeCombinedMissing = $runProbe($shaCombined);
        check(
            'combined: health probe fails the real combined release when the column is absent (no contract rule involved)',
            $probeCombinedMissing['result'] !== null
            && ($probeCombinedMissing['result']['ok'] ?? null) === false
            && ($probeCombinedMissing['result']['error'] ?? null) === 'schema_mismatch'
            && in_array('products.inventory_version: column missing', (array) ($probeCombinedMissing['result']['schema_missing'] ?? []), true),
            $probeCombinedMissing['raw']
        );
        $pdo->exec('ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0');
    }
} catch (Throwable $e) {
    check('mysql schema test suite completed without unexpected error', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    try {
        Util::rrmdir($tmpRoot);
    } catch (Throwable $ignored) {
    }
}

echo "\nMYSQL SCHEMA TESTS: {$passed} passed, {$failed} failed, {$skipped} skipped\n";
if ($failures !== []) {
    echo "FAILURES:\n";
    foreach ($failures as $f) {
        echo " - $f\n";
    }
}
if ($skips !== []) {
    echo "SKIPPED:\n";
    foreach ($skips as $s) {
        echo " - $s\n";
    }
}
exit($failed === 0 ? 0 : 1);
