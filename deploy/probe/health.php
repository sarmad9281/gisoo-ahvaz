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
 *       Capability probe: proves this PHP CLI binary can run the toolkit.
 *
 *   php health.php release <sha> <releaseRoot> <sharedConfig> <sharedUploads>
 *       Runs the candidate release application exactly like the release gate
 *       does (same constants, same entry file, a synthetic GET /) and checks:
 *         - the application renders the home page with HTTP 200 and no Throwable
 *         - asset URLs are pinned to the exact release SHA
 *         - AppConfig loaded the shared config file (not a release-local copy)
 *         - the database connection works and its core tables are readable
 *         - the release's schema requirements (every table/column declared in
 *           the release's database/schema.sql, plus the optional
 *           database/schema-contract.json rules: type/nullability/default)
 *           are satisfied by the live database metadata (read-only; never
 *           runs a migration)
 *       Prints one line: GISOO_HEALTH_RESULT:{json}
 *
 * The checks themselves live in deploy/lib/HealthProbe.php, so the child
 * process mode (this script) and the in-process fallback mode (used when
 * proc_open() is disabled on the host) run the exact same probe code.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "This script is CLI-only.\n";
    exit(1);
}

require dirname(__DIR__) . '/lib/Util.php';
require dirname(__DIR__) . '/lib/SchemaContract.php';
require dirname(__DIR__) . '/lib/HealthProbe.php';

use GisooRelease\HealthProbe;

$mode = $argv[1] ?? '';

if ($mode === 'ping') {
    echo 'GISOO_PHP_OK:' . PHP_VERSION . ':' . PHP_SAPI . "\n";
    exit(0);
}

if ($mode === 'release') {
    $sha = (string) ($argv[2] ?? '');
    $releaseRoot = rtrim((string) ($argv[3] ?? ''), '/');
    $sharedConfig = (string) ($argv[4] ?? '');
    $sharedUploads = (string) ($argv[5] ?? '');

    $emitted = false;
    $emit = static function (array $result) use (&$emitted): void {
        if ($emitted) {
            return;
        }
        $emitted = true;
        // Push any still-open capture buffer through its callback and drop it,
        // so the result line is written to the real STDOUT (never captured).
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        fwrite(STDOUT, "\n" . HealthProbe::RESULT_PREFIX . (is_string($json) ? $json : '{"ok":false,"error":"encode_failed"}') . "\n");
    };

    // An abort inside the candidate application (exit()/fatal) is reported as
    // a failed result line and a non-zero exit, never as a healthy render.
    $result = HealthProbe::runInProcess($sha, $releaseRoot, $sharedConfig, $sharedUploads, static function (array $partial) use ($emit): void {
        $emit($partial);
    });
    $emit($result);
    exit(0);
}

echo HealthProbe::RESULT_PREFIX . json_encode(['ok' => false, 'error' => 'unknown_mode']) . "\n";
exit(2);
