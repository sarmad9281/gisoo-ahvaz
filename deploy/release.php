<?php

/**
 * Gisoo Beauty — immutable release deployment tool (CLI only).
 *
 * Usage (run from anywhere; root defaults to GISOO_ROOT or the DirectAdmin domain dir):
 *
 *   php deploy/release.php init --legacy-drained-confirmed --drain-note="..." [--web-url=http://domain]
 *   php deploy/release.php capabilities
 *   php deploy/release.php prepare --sha=<40-hex> [--artifact=/path/file.zip] [--url=...]
 *   php deploy/release.php deploy  --sha=<40-hex> [--artifact=/path/file.zip] [--url=...]
 *   php deploy/release.php activate --sha=<40-hex>
 *   php deploy/release.php rollback --sha=<40-hex>
 *   php deploy/release.php status
 *   php deploy/release.php releases
 *   php deploy/release.php verify --sha=<40-hex>
 *   php deploy/release.php close
 *   php deploy/release.php recover
 *   php deploy/release.php smoke --url=https://gisooahvaz.ir
 *   php deploy/release.php schema-check --sha=<40-hex>
 *   php deploy/release.php events [--lines=50]
 *
 * Options:
 *   --root=/path/to/domain-dir   Domain directory containing public_html; defaults to
 *                                GISOO_ROOT / GISOO_DOMAIN_DIR or the DirectAdmin path.
 *   --json                       Print machine-readable JSON on stdout.
 *   --sha / --artifact / --url / --lines / --url
 *
 * Exit codes: 0 ok, 1 command failed, 2 usage error, 3 deploy lock busy.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "This tool is CLI-only.\n";
    exit(1);
}

require __DIR__ . '/lib/Util.php';
require __DIR__ . '/lib/Layout.php';
require __DIR__ . '/lib/Http.php';
require __DIR__ . '/lib/WebProbe.php';
require __DIR__ . '/lib/State.php';
require __DIR__ . '/lib/PhpProcess.php';
require __DIR__ . '/lib/SchemaContract.php';
require __DIR__ . '/lib/CatalogImageMigration.php';
require __DIR__ . '/lib/HealthProbe.php';
require __DIR__ . '/lib/Capabilities.php';
require __DIR__ . '/lib/Provenance.php';
require __DIR__ . '/lib/Artifact.php';
require __DIR__ . '/lib/ReleaseManager.php';

use GisooRelease\Artifact;
use GisooRelease\Capabilities;
use GisooRelease\HealthCheckException;
use GisooRelease\Layout;
use GisooRelease\LockBusyException;
use GisooRelease\PhpProcess;
use GisooRelease\ProvenanceException;
use GisooRelease\ReleaseException;
use GisooRelease\ReleaseManager;
use GisooRelease\SchemaContractException;
use GisooRelease\UsageException;
use GisooRelease\Util;
use GisooRelease\VerificationException;

/**
 * @param array<int, string> $argv
 * @return array{command: string, opts: array<string, string|bool>, args: array<int, string>}
 */
function gisoo_parse_args(array $argv): array
{
    $args = array_slice($argv, 1);
    $command = '';
    $opts = [];
    $positional = [];
    foreach ($args as $arg) {
        if ($command === '' && $arg !== '' && $arg[0] !== '-') {
            $command = $arg;
            continue;
        }
        if (str_starts_with($arg, '--')) {
            $eq = strpos($arg, '=');
            if ($eq === false) {
                $opts[substr($arg, 2)] = true;
            } else {
                $opts[substr($arg, 2, $eq - 2)] = substr($arg, $eq + 1);
            }
            continue;
        }
        $positional[] = $arg;
    }
    return ['command' => $command, 'opts' => $opts, 'args' => $positional];
}

function gisoo_print_human(string $command, array $result): void
{
    if ($command === 'status' || $command === 'releases' || $command === 'events') {
        echo Util::jsonPretty($result);
        return;
    }
    foreach ($result as $key => $value) {
        if (is_array($value)) {
            echo $key . ': ' . json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        } elseif (is_bool($value)) {
            echo $key . ': ' . ($value ? 'true' : 'false') . "\n";
        } elseif ($value === null) {
            echo $key . ": null\n";
        } else {
            echo $key . ': ' . $value . "\n";
        }
    }
}

$parsed = gisoo_parse_args($argv);
$command = $parsed['command'];
$opts = $parsed['opts'];
$jsonMode = !empty($opts['json']);

$usage = <<<TXT
Usage: php deploy/release.php <command> [options]

Commands:
  init (--legacy-drained-confirmed | --legacy-drain-risk-accepted) --drain-note="..."   One-time setup: install the closed gate barrier, prove it through the real web server, migrate config/uploads (site stays closed)
  capabilities                       Check host filesystem/PHP capabilities required by the release flow
  prepare   --sha=SHA                Download, prove provenance, verify and install a release without changing what is served
  deploy    --sha=SHA                Full deploy: close, prepare, verify, health-check (app+DB+SHA), then activate
  activate  --sha=SHA                Verify, health-check and make an installed release active
  rollback  --sha=SHA                Same as activate, recorded as a rollback
  status                             Show honest state, lock status and active release integrity
  releases                           List installed releases and their verification status
  verify    --sha=SHA                Re-verify an installed release against its manifest
  close                              Stop serving the active release (maintenance mode)
  restore-legacy                     Undo init and return to the legacy public_html/app layout (site must be closed)
  recover                            Mark an interrupted operation failed and clean staging (never auto-activates)
  smoke     --url=URL                CLI-only HTTP check of /deploy-status.json and / against local state
  schema-check --sha=SHA             Read-only: compare an installed release's schema contract with the live database
  events    [--lines=N]              Show the tail of the deploy event log

Options:
  --root=PATH       Domain directory (default: GISOO_ROOT / GISOO_DOMAIN_DIR or /home/gisooahv/domains/gisooahvaz.ir)
  --artifact=PATH   Use a local zip artifact instead of downloading from GitHub
  --url=URL         Artifact URL (for prepare/deploy) or base URL (for smoke)
  --web-url=URL     Base URL of the web server serving this domain (for init's barrier proof;
                    default: GISOO_WEB_URL, then http://127.0.0.1 with Host=<domain>, then https://<domain>)
  --json            Print JSON output

TXT;

if ($command === '' || $command === 'help' || !empty($opts['help'])) {
    echo $usage;
    exit($command === '' ? 2 : 0);
}

try {
    $layout = Layout::fromOptions($opts);
    $manager = new ReleaseManager($layout);

    $result = [];
    switch ($command) {
        case 'init':
            $initOpts = [];
            if (!empty($opts['legacy-drained-confirmed'])) {
                $initOpts['legacy_drained_confirmed'] = true;
                if (isset($opts['drain-note']) && is_string($opts['drain-note'])) {
                    $initOpts['drain_note'] = $opts['drain-note'];
                }
            }
            if (array_key_exists('legacy-drain-risk-accepted', $opts) && $opts['legacy-drain-risk-accepted'] !== true) {
                throw new UsageException('--legacy-drain-risk-accepted must be passed as a flag without a value.');
            }
            if (($opts['legacy-drain-risk-accepted'] ?? false) === true) {
                $initOpts['legacy_drain_risk_accepted'] = true;
                if (isset($opts['drain-note']) && is_string($opts['drain-note'])) {
                    $initOpts['drain_note'] = $opts['drain-note'];
                }
            }
            if (isset($opts['web-url']) && is_string($opts['web-url']) && $opts['web-url'] !== '') {
                $initOpts['web_url'] = $opts['web-url'];
            }
            $result = $manager->init($initOpts);
            break;

        case 'capabilities':
            $problems = Capabilities::problems($layout, true);
            $childPhp = PhpProcess::ping();
            $healthMode = function_exists('proc_open') && $childPhp['ok'] ? 'child' : 'in_process';
            $webUrl = isset($opts['web-url']) && is_string($opts['web-url']) && $opts['web-url'] !== '' ? $opts['web-url'] : null;
            $web = new GisooRelease\WebProbe($layout, $webUrl);
            $reach = $web->get('/', 10);
            $result = [
                'result' => $problems === [] ? 'ok' : 'failed',
                'php_version' => PHP_VERSION,
                'zip_extension' => class_exists('ZipArchive'),
                'flock' => function_exists('flock'),
                'proc_open' => function_exists('proc_open'),
                'child_php' => $childPhp,
                'health_check' => [
                    'mode' => $healthMode,
                    'child_process' => $healthMode === 'child',
                    'note' => $healthMode === 'child'
                        ? 'pre-activation health check runs in a PHP CLI child process'
                        : 'proc_open() is unavailable; the pre-activation health check runs in the deploy CLI process (shutdown-guarded, no public path, no separate timeout)',
                ],
                'curl' => function_exists('curl_init'),
                'allow_url_fopen' => filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN),
                'provenance_source' => GisooRelease\Http::apiBase(),
                'root' => $layout->root(),
                'initialized' => $layout->initialized(),
                'web_probe' => [
                    'candidates' => array_map(static function (array $c): string {
                        return $c['base'] . ($c['host'] !== null ? ' (Host: ' . $c['host'] . ')' : '');
                    }, $web->candidates()),
                    'reachable' => $reach['ok'],
                    'status' => $reach['status'],
                    'error' => $reach['error'] === '' ? null : Util::sanitizeError($reach['error']),
                ],
                'problems' => $problems,
            ];
            break;

        case 'prepare':
            $result = $manager->prepare(gisoo_deploy_opts($opts));
            break;

        case 'deploy':
            $result = $manager->deploy(gisoo_deploy_opts($opts));
            break;

        case 'activate':
            $result = $manager->activate(gisoo_require_sha($opts), false);
            break;

        case 'rollback':
            $result = $manager->rollback(gisoo_require_sha($opts));
            break;

        case 'status':
            $result = $manager->status(true);
            break;

        case 'releases':
            $result = ['releases' => $manager->listReleases()];
            break;

        case 'verify':
            $result = $manager->verify(gisoo_require_sha($opts));
            break;

        case 'close':
            $result = $manager->close();
            break;

        case 'restore-legacy':
            $result = $manager->restoreLegacy();
            break;

        case 'recover':
            $result = $manager->recover(true);
            break;

        case 'smoke':
            $url = isset($opts['url']) && is_string($opts['url']) ? $opts['url'] : '';
            if ($url === '') {
                throw new UsageException('smoke requires --url=https://your-domain');
            }
            $result = $manager->smoke($url);
            break;

        case 'schema-check':
            $result = $manager->schemaCheck(gisoo_require_sha($opts));
            break;

        case 'events':
            $lines = isset($opts['lines']) && is_string($opts['lines']) && ctype_digit($opts['lines'])
                ? max(1, min((int) $opts['lines'], 500))
                : 50;
            $file = $layout->stateDir() . '/events.log';
            $tail = [];
            if (is_file($file)) {
                $all = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                $tail = array_slice($all, -$lines);
            }
            $result = ['log' => $file, 'events' => $tail];
            break;

        default:
            throw new UsageException('Unknown command: ' . $command);
    }

    if ($jsonMode) {
        echo Util::jsonPretty($result);
    } else {
        gisoo_print_human($command, $result);
    }
    if (($result['result'] ?? null) === 'failed') {
        exit(1);
    }
    exit(0);
} catch (LockBusyException $e) {
    gisoo_fail($e, $jsonMode, 3, 'lock_busy');
} catch (UsageException $e) {
    gisoo_fail($e, $jsonMode, 2, 'usage_error');
} catch (ProvenanceException $e) {
    gisoo_fail($e, $jsonMode, 1, 'provenance_failed');
} catch (SchemaContractException $e) {
    gisoo_fail($e, $jsonMode, 1, 'schema_check_failed');
} catch (HealthCheckException $e) {
    gisoo_fail($e, $jsonMode, 1, 'health_check_failed');
} catch (VerificationException $e) {
    gisoo_fail($e, $jsonMode, 1, 'verification_failed');
} catch (ReleaseException $e) {
    gisoo_fail($e, $jsonMode, 1, 'release_error');
} catch (\Throwable $e) {
    gisoo_fail($e, $jsonMode, 1, 'unexpected_error');
}

/**
 * @param array<string, string|bool> $opts
 * @return array<string, mixed>
 */
function gisoo_deploy_opts(array $opts): array
{
    $out = ['sha' => gisoo_require_sha($opts)];
    if (isset($opts['artifact']) && is_string($opts['artifact']) && $opts['artifact'] !== '') {
        $out['artifact'] = $opts['artifact'];
    }
    if (isset($opts['url']) && is_string($opts['url']) && $opts['url'] !== '') {
        $out['url'] = $opts['url'];
    }
    return $out;
}

/**
 * @param array<string, string|bool> $opts
 */
function gisoo_require_sha(array $opts): string
{
    $sha = isset($opts['sha']) && is_string($opts['sha']) ? trim($opts['sha']) : '';
    if ($sha === '') {
        throw new UsageException('Missing required option --sha=<commit-sha>.');
    }
    return $sha;
}

function gisoo_fail(\Throwable $e, bool $jsonMode, int $code, string $kind): void
{
    if ($jsonMode) {
        echo Util::jsonPretty([
            'result' => 'failed',
            'error_kind' => $kind,
            'message' => $e->getMessage(),
        ]);
    } else {
        fwrite(STDERR, 'ERROR [' . $kind . ']: ' . $e->getMessage() . "\n");
    }
    exit($code);
}
