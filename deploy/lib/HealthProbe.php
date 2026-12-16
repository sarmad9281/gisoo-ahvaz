<?php

declare(strict_types=1);

namespace GisooRelease;

/**
 * Pre-activation health probe for a candidate release.
 *
 * Verifies the real application renders the home page (HTTP 200, `</html>`,
 * asset URLs pinned to the exact release SHA), that it loaded the shared
 * config file (not a release-local copy or config.example.php), and that the
 * database connection, a trivial query and the core tables work.
 *
 * It also enforces the release's own database schema contract: the contract
 * file shipped inside the release artifact (database/schema-contract.json,
 * see SchemaContract) declares the tables/columns THIS release depends on
 * (for example products.inventory_version for Phase 4B). The contract is read
 * from the installed release after its hashes were verified and checked
 * against the live database (information_schema on MySQL/MariaDB, PRAGMA
 * table_info on SQLite) BEFORE any application code runs, so a release whose
 * schema requirement is unmet never becomes active. A release without a
 * contract (older releases) keeps the previous core-table check. A contract
 * that exists but is invalid/unreadable makes health fail closed. The check
 * is read-only and never runs a migration.
 *
 * It runs BEFORE the release is made active, so the site stays closed (503)
 * and never mixes old/new files while it runs.
 *
 * Two execution modes, identical checks:
 *  - "child": deploy/probe/health.php is spawned in a separate PHP CLI process
 *    (preferred: a fatal error or exit() in the candidate app cannot affect
 *    the deploy CLI; a hard timeout is enforced by the caller).
 *  - "in_process": the probe runs inside the deploy CLI process itself, for
 *    hosts where proc_open() is disabled (shared hosting). There is no child
 *    process and no web endpoint. A shutdown guard converts a fatal error or
 *    exit() inside the candidate application into a recorded health failure;
 *    the state is only switched to active after the probe returns ok.
 *    There is no separate hard timeout in this mode (documented limitation).
 *
 * Neither mode exposes any public path: this class and probe/health.php live
 * in the deploy toolkit outside the web root and refuse to run outside CLI.
 */
final class HealthProbe
{
    public const RESULT_PREFIX = 'GISOO_HEALTH_RESULT:';

    /** Error types that abort the script and only surface via error_get_last(). */
    private const FATAL_TYPES = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

    /** @return array<string, mixed> */
    public static function template(string $sha): array
    {
        return [
            'ok' => false,
            'sha' => $sha,
            'http_code' => 0,
            'body_len' => 0,
            'has_html' => false,
            'has_sha_assets' => false,
            'throwable' => null,
            'fatal' => null,
            'config_source_ok' => false,
            'db_connected' => false,
            'db_query_ok' => false,
            'db_tables_ok' => false,
            'schema_contract_status' => 'not_checked',
            'schema_contract_sha256' => null,
            'schema_sql_status' => 'not_checked',
            'schema_contract_ok' => false,
            'schema_checked' => 0,
            'schema_missing' => [],
            'schema_error' => null,
            'warnings' => [],
            'elapsed_ms' => 0,
            'error' => null,
        ];
    }

    /**
     * Run the full health probe in the CURRENT PHP CLI process.
     *
     * Used directly by the deploy tool on hosts where proc_open() is disabled,
     * and by probe/health.php when a child process is spawned. A shutdown
     * guard is registered before any application code runs; if the candidate
     * app calls exit()/die() or dies with a fatal error, $onAbort is invoked
     * with the partial result and a reason so the caller can persist a failed
     * health record (the caller is expected to terminate the CLI).
     *
     * @param callable|null $onAbort function (array $partial, string $reason): void
     * @return array<string, mixed>
     */
    public static function runInProcess(
        string $sha,
        string $releaseRoot,
        string $sharedConfig,
        string $sharedUploads,
        ?callable $onAbort = null
    ): array {
        $started = microtime(true);
        $state = [
            'done' => false,
            'result' => self::template($sha),
            'captured' => '',
        ];

        register_shutdown_function(static function () use (&$state, $onAbort, $sha, $started): void {
            if ($state['done']) {
                return;
            }
            $state['done'] = true;
            // Move anything still sitting in an output buffer into the
            // captured body without letting it reach STDOUT.
            while (ob_get_level() > 0) {
                $buffer = @ob_get_contents();
                if (is_string($buffer) && $buffer !== '') {
                    $state['captured'] .= $buffer;
                }
                @ob_end_clean();
            }
            $result = $state['result'];
            $last = error_get_last();
            if (is_array($last) && in_array($last['type'] ?? 0, self::FATAL_TYPES, true) && $result['fatal'] === null) {
                $result['fatal'] = substr((string) ($last['message'] ?? 'fatal error'), 0, 300);
            }
            $result = self::finalize($result, $state['captured'], $sha, $started);
            // An exit()/fatal inside the candidate app is NEVER a healthy
            // render, even when the captured bytes happened to look complete.
            $result['ok'] = false;
            if ($result['error'] === null) {
                $result['error'] = 'probe_aborted_before_completion';
            }
            $reason = 'health probe aborted before completion'
                . ($result['fatal'] !== null ? ' (fatal: ' . $result['fatal'] . ')' : '')
                . ' [' . (string) $result['error'] . ']';
            if ($onAbort !== null) {
                $onAbort($result, $reason);
            }
            exit(1);
        });

        $failFast = static function (string $error) use (&$state, $sha, $started): array {
            $result = self::finalize($state['result'], $state['captured'], $sha, $started);
            $result['ok'] = false;
            $result['error'] = $error;
            $state['done'] = true;
            return $result;
        };

        if (preg_match('/\A[0-9a-f]{40}\z/', $sha) !== 1) {
            return $failFast('invalid_sha');
        }
        foreach ([
            'public_index' => $releaseRoot . '/public/index.php',
            'bootstrap' => $releaseRoot . '/src/bootstrap.php',
            'shared_config' => $sharedConfig,
        ] as $label => $path) {
            if (!is_file($path)) {
                return $failFast('missing_' . $label);
            }
        }
        if (!is_file($releaseRoot . '/public/assets/css/style.css')) {
            return $failFast('missing_asset');
        }
        // The gate already defines these constants in a web request. If a
        // different value is already defined in this CLI process, refusing is
        // safer than testing the wrong release.
        $constants = [
            'GISOO_RELEASE_GATE' => true,
            'GISOO_RELEASE_SHA' => $sha,
            'GISOO_RELEASE_ROOT' => $releaseRoot,
            'GISOO_SHARED_CONFIG' => $sharedConfig,
            'GISOO_SHARED_UPLOADS' => $sharedUploads,
        ];
        foreach ($constants as $name => $value) {
            if (defined($name) && constant($name) !== $value) {
                return $failFast('probe_constant_conflict');
            }
        }

        // ---- Release schema contract (static validation, before any app
        //      code runs) ------------------------------------------------------
        // The release's own schema declarations are read from the verified
        // release directory: database/schema.sql (required in every release)
        // and database/schema-contract.json (optional; its digest must match
        // the manifest). An invalid contract or unparseable schema.sql fails
        // health immediately; the live database comparison happens after the
        // render, using the app's own connection. The status is recorded on
        // $state['result'] so an app abort still reports it.
        $contract = SchemaContract::loadFromRelease($releaseRoot);
        $state['result']['schema_contract_status'] = $contract['status'];
        if ($contract['status'] === 'invalid') {
            $state['result']['schema_error'] = 'contract_' . (string) $contract['error'];
            return $failFast('schema_contract_invalid');
        }
        if ($contract['status'] === 'present' && is_array($contract['contract'])) {
            $state['result']['schema_contract_sha256'] = $contract['contract']['sha256'] ?? null;
        }
        $rawSchema = @file_get_contents($releaseRoot . '/' . SchemaContract::SCHEMA_PATH);
        $parsedSchema = is_string($rawSchema) && $rawSchema !== ''
            ? SchemaContract::parseSchemaSql($rawSchema)
            : ['ok' => false, 'error' => 'schema.sql is missing or unreadable', 'tables' => []];
        if (!$parsedSchema['ok']) {
            $state['result']['schema_error'] = 'schema_sql_unparseable: ' . (string) $parsedSchema['error'];
            return $failFast('schema_sql_invalid');
        }

        error_reporting(E_ALL);
        ini_set('display_errors', '0');

        $origSessionPath = (string) ini_get('session.save_path');
        $origCacheLimiter = (string) ini_get('session.cache_limiter');
        $origAutoStart = (string) ini_get('session.auto_start');
        // Isolated session directory: the health render must not touch the
        // host's real session store, and its files are removed afterwards.
        $sessionDir = null;
        $tmpBase = sys_get_temp_dir();
        if ($tmpBase !== '' && is_dir($tmpBase) && is_writable($tmpBase)) {
            $candidate = rtrim($tmpBase, '/') . '/gisoo-health-' . bin2hex(random_bytes(6));
            if (@mkdir($candidate, 0700, true)) {
                $sessionDir = $candidate;
            }
        }
        if ($sessionDir !== null) {
            @ini_set('session.save_path', $sessionDir);
        }
        @ini_set('session.cache_limiter', '');
        @ini_set('session.auto_start', '0');

        $warnings = [];
        set_error_handler(static function (int $no, string $message) use (&$warnings): bool {
            if (!(error_reporting() & $no)) {
                return false;
            }
            if (count($warnings) < 20) {
                $warnings[] = $no . ': ' . substr(str_replace("\n", ' ', $message), 0, 180);
            }
            return true;
        });

        foreach ($constants as $name => $value) {
            if (!defined($name)) {
                define($name, $value);
            }
        }

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['PHP_SELF'] = '/index.php';
        $_SERVER['DOCUMENT_ROOT'] = dirname($sharedConfig, 2) . '/public_html';
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_GET = [];
        $_POST = [];
        $_COOKIE = [];

        $obBase = ob_get_level();
        $captured = &$state['captured'];
        ob_start(static function (string $chunk) use (&$captured): string {
            $captured .= $chunk;
            return '';
        }, 4096);

        $throwable = null;
        $appIndex = $releaseRoot . '/public/index.php';
        try {
            // Isolated scope: the app's local variables (public/index.php and
            // bootstrap.php declare several) must not clobber this method's.
            (static function () use ($appIndex): void {
                require $appIndex;
            })();
        } catch (\Throwable $e) {
            $throwable = get_class($e) . ': ' . substr($e->getMessage(), 0, 300);
        }
        while (ob_get_level() > $obBase) {
            $buffer = @ob_get_contents();
            if (is_string($buffer) && $buffer !== '') {
                $state['captured'] .= $buffer;
            }
            @ob_end_clean();
        }

        $result = $state['result'];
        $result['warnings'] = $warnings;
        $result['throwable'] = $throwable;
        $code = http_response_code();
        $result['http_code'] = is_int($code) ? $code : 0;

        // The application must have loaded the shared config file, not a
        // release-local copy or the example fallback.
        if (class_exists('AppConfig', false)) {
            $loaded = (string) \AppConfig::sourceFile();
            $result['config_source_ok'] = $loaded !== ''
                && realpath($loaded) !== false
                && realpath($loaded) === realpath($sharedConfig);
        }

        // Direct database readiness checks, independent of any model-level
        // try/catch that could hide a broken connection behind sample data.
        if (class_exists('Database', false)) {
            try {
                $pdo = \Database::connection();
                if ($pdo instanceof \PDO) {
                    $result['db_connected'] = true;
                    $one = $pdo->query('SELECT 1')->fetchColumn();
                    $result['db_query_ok'] = ((int) $one) === 1;
                    $tablesOk = true;
                    foreach (['settings', 'categories', 'products'] as $table) {
                        try {
                            $pdo->query('SELECT 1 FROM `' . $table . '` LIMIT 1')->fetchAll();
                        } catch (\Throwable $e) {
                            $tablesOk = false;
                            $result['error'] = 'missing_table_' . $table;
                            break;
                        }
                    }
                    $result['db_tables_ok'] = $tablesOk;
                    if ($result['db_connected'] && $result['db_query_ok']) {
                        $schema = SchemaContract::evaluateRelease($releaseRoot, $pdo);
                        $result['schema_contract_status'] = $schema['contract_status'];
                        $result['schema_contract_sha256'] = $schema['contract_sha256'];
                        $result['schema_sql_status'] = $schema['schema_sql_status'];
                        $result['schema_contract_ok'] = $schema['ok'];
                        $result['schema_checked'] = $schema['checked'];
                        $result['schema_missing'] = $schema['missing'];
                        $result['schema_error'] = $schema['error'];
                        if (!$schema['ok'] && $result['error'] === null) {
                            $result['error'] = $schema['reason'];
                        }
                    }
                } else {
                    $result['error'] = 'database_unavailable';
                }
            } catch (\Throwable $e) {
                $result['error'] = 'database_error';
            }
        } else {
            $result['error'] = 'database_class_missing';
        }
        if ($result['error'] === 'database_error' || $result['error'] === 'database_class_missing'
            || $result['error'] === 'database_unavailable') {
            // The schema requirements could not be evaluated because there was
            // no usable connection; still report the contract's declared status.
            $result['schema_contract_status'] = $contract['status'];
            if ($contract['status'] === 'present' || $result['schema_sql_status'] === 'ok') {
                $result['schema_error'] = 'database_unavailable_for_schema_check';
            }
        }

        // Close any session the app opened and remove our isolated store.
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        if ($sessionDir !== null) {
            foreach ((array) @glob($sessionDir . '/*') as $file) {
                if (is_string($file) && is_file($file)) {
                    @unlink($file);
                }
            }
            @rmdir($sessionDir);
            @ini_set('session.save_path', $origSessionPath);
        }
        @ini_set('session.cache_limiter', $origCacheLimiter);
        @ini_set('session.auto_start', $origAutoStart);
        restore_error_handler();

        $result = self::finalize($result, $state['captured'], $sha, $started);
        $state['result'] = $result;
        $state['done'] = true;
        return $result;
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private static function finalize(array $result, string $output, string $sha, float $started): array
    {
        $result['elapsed_ms'] = (int) ((microtime(true) - $started) * 1000);
        $result['body_len'] = strlen($output);
        $result['has_html'] = str_contains($output, '</html>');
        $result['has_sha_assets'] = str_contains($output, '/assets/' . $sha . '/');
        if ($result['error'] === null) {
            $result['ok'] = $result['fatal'] === null
                && $result['throwable'] === null
                && (int) $result['http_code'] === 200
                && $result['has_html'] === true
                && $result['has_sha_assets'] === true
                && $result['config_source_ok'] === true
                && $result['db_connected'] === true
                && $result['db_query_ok'] === true
                && $result['db_tables_ok'] === true
                && $result['schema_contract_ok'] === true;
            if (!$result['ok']) {
                $result['error'] = 'health_checks_failed';
            }
        } else {
            $result['ok'] = false;
        }
        return $result;
    }
}
