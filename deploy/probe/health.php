<?php

/**
 * GISOO release health probe (CLI only, run by deploy/release.php before any
 * release is opened to the public).
 *
 * This script is part of the deploy toolkit (outside the web root). It is
 * never reachable over HTTP and is not copied into releases.
 *
 * Modes:
 *   php health.php ping
 *       Capability probe: proves a PHP CLI child process can be spawned.
 *
 *   php health.php release <sha> <releaseRoot> <sharedConfig> <sharedUploads>
 *       Runs the candidate release application exactly like the release gate
 *       does (same constants, same entry file, a synthetic GET /) and checks:
 *         - the application renders the home page with HTTP 200 and no Throwable
 *         - asset URLs are pinned to the exact release SHA
 *         - AppConfig loaded the shared config file (not a release-local copy)
 *         - the database connection works and its core tables are readable
 *       Prints one line: GISOO_HEALTH_RESULT:{json}
 *
 *   php health.php gate <root> <uri>
 *       Loads <root>/public_html/index.php (the installed gate) as a request
 *       and reports its HTTP status and body checks. Used by `init` to prove
 *       the gate is effective before finishing. Prints one line:
 *       GISOO_GATE_RESULT:{json}
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "This script is CLI-only.\n";
    exit(1);
}

$mode = $argv[1] ?? '';
$RESULT_PREFIX = $mode === 'gate' ? 'GISOO_GATE_RESULT:' : 'GISOO_HEALTH_RESULT:';

if ($mode === 'ping') {
    echo 'GISOO_PHP_OK:' . PHP_VERSION . ':' . PHP_SAPI . "\n";
    exit(0);
}

$emitted = false;
$emit = static function (array $result) use (&$emitted, $RESULT_PREFIX): void {
    if ($emitted) {
        return;
    }
    $emitted = true;
    // Push any still-open capture buffer through its callback and drop it, so
    // the result line is written to the real STDOUT (never into our capture).
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    fwrite(STDOUT, "\n" . $RESULT_PREFIX . (is_string($json) ? $json : '{"ok":false,"error":"encode_failed"}') . "\n");
};

if ($mode === 'gate') {
    $root = rtrim((string) ($argv[2] ?? ''), '/');
    $uri = (string) ($argv[3] ?? '/');
    $gateFile = $root . '/public_html/index.php';
    $captured = '';
    $result = ['ok' => false, 'uri' => $uri, 'http_code' => 0, 'body_len' => 0, 'markers' => [], 'error' => null];

    register_shutdown_function(static function () use (&$result, &$captured, $emit, $uri): void {
        // Flush capture buffers so everything the gate echoed is counted, even
        // when it exited (exit() during a request is the normal gate path).
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        if ($result['http_code'] === 0) {
            $code = http_response_code();
            $result['http_code'] = is_int($code) ? $code : 0;
        }
        $result['body_len'] = strlen($captured);
        $result['markers'] = [
            'maintenance' => str_contains($captured, 'فروشگاه موقتاً در دسترس نیست'),
            'maintenance_title' => str_contains($captured, 'به‌زودی'),
            'json' => $captured !== '' && is_array(json_decode($captured, true)),
        ];
        if ($uri === '/deploy-status.json') {
            $decoded = json_decode($captured, true);
            $result['status_json'] = is_array($decoded) ? $decoded : null;
            $result['ok'] = $result['error'] === null
                && $result['http_code'] === 200
                && $result['markers']['json'] === true
                && is_array($decoded)
                && in_array($decoded['status'] ?? null, ['closed', 'active', 'staged', 'deploying', 'activating', 'initializing', 'failed', 'interrupted', 'invalid'], true)
                && ($decoded['generated_at'] ?? null) !== null;
        } else {
            $result['ok'] = $result['error'] === null
                && $result['http_code'] === 503
                && $result['markers']['maintenance'] === true;
        }
        $emit($result);
    });

    if (!is_file($gateFile)) {
        $result['error'] = 'gate_missing';
        $emit($result);
        exit(0);
    }

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['DOCUMENT_ROOT'] = $root . '/public_html';
    $_GET = [];
    $_POST = [];
    $_COOKIE = [];

    // Capture output through a callback so buffers flushed by exit() are kept.
    ob_start(static function (string $chunk) use (&$captured): string {
        $captured .= $chunk;
        return '';
    }, 4096);

    try {
        require $gateFile;
    } catch (\Throwable $e) {
        $result['error'] = get_class($e) . ': ' . substr($e->getMessage(), 0, 200);
        $captured .= '';
    }
    // If the gate returned normally (it should exit), flush the buffer.
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    $result['http_code'] = (int) http_response_code();
    exit(0);
}

if ($mode === 'release') {
    $sha = (string) ($argv[2] ?? '');
    $releaseRoot = rtrim((string) ($argv[3] ?? ''), '/');
    $sharedConfig = (string) ($argv[4] ?? '');
    $sharedUploads = (string) ($argv[5] ?? '');

    $result = [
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
        'warnings' => [],
        'elapsed_ms' => 0,
        'error' => null,
    ];
    $started = microtime(true);
    $output = '';
    $captured = null;

    register_shutdown_function(static function () use (&$result, &$output, &$captured, $emit, $started, $sha): void {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        if ($captured !== null && $captured !== '' && ($output === '' || $output === null)) {
            $output = $captured;
            $result['body_len'] = strlen($output);
            $result['has_html'] = str_contains($output, '</html>');
            $result['has_sha_assets'] = str_contains($output, '/assets/' . $sha . '/');
            $code = http_response_code();
            $result['http_code'] = is_int($code) ? $code : $result['http_code'];
        }
        if ($result['error'] === null) {
            $last = error_get_last();
            if (is_array($last) && in_array($last['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                $result['fatal'] = substr((string) ($last['message'] ?? 'fatal error'), 0, 300);
            }
        }
        $result['elapsed_ms'] = (int) ((microtime(true) - $started) * 1000);
        if ($result['error'] === null) {
            $result['ok'] = $result['fatal'] === null
                && $result['throwable'] === null
                && $result['http_code'] === 200
                && $result['has_html'] === true
                && $result['has_sha_assets'] === true
                && $result['config_source_ok'] === true
                && $result['db_connected'] === true
                && $result['db_query_ok'] === true
                && $result['db_tables_ok'] === true;
        }
        if (!$result['ok'] && $result['error'] === null) {
            $result['error'] = 'health_checks_failed';
        }
        $emit($result);
    });

    $failFast = static function (string $error) use (&$result, $emit): void {
        $result['error'] = $error;
        $emit($result);
        exit(0);
    };

    if (preg_match('/\A[0-9a-f]{40}\z/', $sha) !== 1) {
        $failFast('invalid_sha');
    }
    foreach ([
        'public_index' => $releaseRoot . '/public/index.php',
        'bootstrap' => $releaseRoot . '/src/bootstrap.php',
        'shared_config' => $sharedConfig,
    ] as $label => $path) {
        if (!is_file($path)) {
            $failFast('missing_' . $label);
        }
    }
    if (!is_file($releaseRoot . '/public/assets/css/style.css')) {
        $failFast('missing_asset');
    }

    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    if (is_writable(sys_get_temp_dir())) {
        @ini_set('session.save_path', sys_get_temp_dir());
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

    // Same constants the gate defines for a real request.
    define('GISOO_RELEASE_GATE', true);
    define('GISOO_RELEASE_SHA', $sha);
    define('GISOO_RELEASE_ROOT', $releaseRoot);
    define('GISOO_SHARED_CONFIG', $sharedConfig);
    define('GISOO_SHARED_UPLOADS', $sharedUploads);

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['DOCUMENT_ROOT'] = dirname($sharedConfig, 2) . '/public_html';
    $_GET = [];
    $_POST = [];
    $_COOKIE = [];

    $throwable = null;
    $captured = '';
    ob_start(static function (string $chunk) use (&$captured): string {
        $captured .= $chunk;
        return '';
    }, 4096);
    try {
        require $releaseRoot . '/public/index.php';
    } catch (\Throwable $e) {
        $throwable = get_class($e) . ': ' . substr($e->getMessage(), 0, 300);
    }
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    $output = $captured;

    $result['warnings'] = $warnings;
    $result['throwable'] = $throwable;
    $result['http_code'] = (int) http_response_code();
    $result['body_len'] = strlen($output);
    $result['has_html'] = str_contains($output, '</html>');
    $result['has_sha_assets'] = str_contains($output, '/assets/' . $sha . '/');

    // The application must have loaded the shared config file, not a
    // release-local copy or the example fallback.
    if (class_exists('AppConfig', false)) {
        $loaded = (string) AppConfig::sourceFile();
        $result['config_source_ok'] = $loaded !== ''
            && realpath($loaded) !== false
            && realpath($loaded) === realpath($sharedConfig);
    }

    // Direct database readiness checks, independent of any model-level
    // try/catch that could hide a broken connection behind sample data.
    if (class_exists('Database', false)) {
        try {
            $pdo = Database::connection();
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
            } else {
                $result['error'] = 'database_unavailable';
            }
        } catch (\Throwable $e) {
            $result['error'] = 'database_error';
        }
    } else {
        $result['error'] = 'database_class_missing';
    }

    restore_error_handler();
    exit(0);
}

echo 'GISOO_HEALTH_RESULT:' . json_encode(['ok' => false, 'error' => 'unknown_mode']) . "\n";
exit(2);
