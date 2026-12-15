<?php

declare(strict_types=1);

namespace GisooRelease;

/**
 * Runs a PHP CLI child process (the preferred path for the pre-activation
 * health check, and the "can we spawn PHP?" capability probe).
 *
 * The release tool never assumes a PHP binary path or proc_open support:
 * everything is probed and reported honestly. When no child process can be
 * started the health check runs in-process with a shutdown guard instead
 * (see HealthProbe); it never becomes "healthy" without completing the probe.
 */
final class PhpProcess
{
    public const MAX_OUTPUT_BYTES = 4194304;

    /** Resolve a PHP CLI binary candidate. Returns null when none is usable. */
    public static function binary(): ?string
    {
        $envBin = getenv('GISOO_PHP_BIN');
        if (is_string($envBin) && $envBin !== '') {
            // An explicit override is authoritative: if it is wrong we refuse
            // instead of silently running a different PHP binary.
            return self::looksUsable($envBin) ? $envBin : null;
        }

        $phpBinary = defined('PHP_BINARY') ? (string) PHP_BINARY : '';
        if ($phpBinary !== '' && self::looksUsable($phpBinary)) {
            return $phpBinary;
        }

        $path = getenv('PATH');
        if (is_string($path) && $path !== '') {
            foreach (explode(PATH_SEPARATOR, $path) as $dir) {
                $dir = rtrim($dir, '/');
                if ($dir === '') {
                    continue;
                }
                foreach (['php', 'php8.4', 'php8.3', 'php8.2', 'php8.1'] as $name) {
                    $candidate = $dir . '/' . $name;
                    if (is_file($candidate) && is_executable($candidate)) {
                        return $candidate;
                    }
                }
            }
        }

        foreach (['/usr/local/bin/php', '/usr/bin/php', '/opt/alt/php84/usr/bin/php', '/opt/alt/php83/usr/bin/php', '/opt/alt/php82/usr/bin/php', '/opt/alt/php81/usr/bin/php'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        // Bare command name resolved through PATH/execvp or a test spawn handler.
        return 'php';
    }

    private static function looksUsable(string $candidate): bool
    {
        if (str_contains($candidate, '/')) {
            return is_file($candidate) && is_executable($candidate);
        }
        return preg_match('/\Aphp(?:[0-9]+(?:\.[0-9]+)*)?\z/i', $candidate) === 1;
    }

    /**
     * Capability probe: prove a PHP CLI child process can be spawned and run a
     * script from the deploy toolkit.
     *
     * @return array{ok: bool, error: string, version: string, sapi: string, binary: string}
     */
    public static function ping(int $timeoutSeconds = 15): array
    {
        $binary = self::binary();
        $probe = dirname(__DIR__) . '/probe/health.php';
        $result = [
            'ok' => false,
            'error' => '',
            'version' => '',
            'sapi' => '',
            'binary' => is_string($binary) ? $binary : '',
        ];
        if ($binary === null) {
            $result['error'] = 'No usable PHP CLI binary found (set GISOO_PHP_BIN to the host PHP path).';
            return $result;
        }
        if (!is_file($probe)) {
            $result['error'] = 'Health probe script is missing from the deploy toolkit.';
            return $result;
        }
        $run = self::runPhp([$probe, 'ping'], [], $timeoutSeconds);
        if (!$run['ok']) {
            $result['error'] = $run['timed_out']
                ? 'PHP CLI child process timed out (set GISOO_PHP_BIN to a working PHP CLI).'
                : 'PHP CLI child process failed (exit ' . var_export($run['exit'], true) . '): '
                    . Util::sanitizeError(trim($run['stderr'] . ' ' . $run['error'] . ' ' . $run['stdout']));
            return $result;
        }
        if (preg_match('/GISOO_PHP_OK:([^:\s]+):([a-z-]+)/', $run['stdout'], $m) !== 1) {
            $result['error'] = 'PHP CLI child process produced unexpected output: '
                . Util::sanitizeError(substr(trim($run['stdout'] . ' ' . $run['stderr']), 0, 200));
            return $result;
        }
        $result['ok'] = true;
        $result['version'] = $m[1];
        $result['sapi'] = $m[2];
        return $result;
    }

    /**
     * Run a PHP script in a child process.
     *
     * @param array<int, string> $args script path + arguments
     * @param array<string, string> $env extra environment variables (merged over the inherited environment)
     * @return array{ok: bool, exit: int|null, stdout: string, stderr: string, timed_out: bool, error: string, duration_ms: int}
     */
    public static function runPhp(array $args, array $env, int $timeoutSeconds, ?string $cwd = null): array
    {
        if (!function_exists('proc_open')) {
            return [
                'ok' => false, 'exit' => null, 'stdout' => '', 'stderr' => '', 'timed_out' => false,
                'error' => 'proc_open() is not available; no PHP CLI child process can be started (the health check runs in-process instead).',
                'duration_ms' => 0,
            ];
        }
        $binary = self::binary();
        if ($binary === null) {
            return [
                'ok' => false, 'exit' => null, 'stdout' => '', 'stderr' => '', 'timed_out' => false,
                'error' => 'No usable PHP CLI binary found (set GISOO_PHP_BIN to the host PHP path).',
                'duration_ms' => 0,
            ];
        }

        $inherited = getenv();
        if (!is_array($inherited)) {
            $inherited = [];
        }
        $childEnv = [];
        foreach ($inherited as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $childEnv[$key] = $value;
            }
        }
        foreach ($env as $key => $value) {
            if (is_string($key)) {
                $childEnv[$key] = (string) $value;
            }
        }

        $command = array_merge([$binary], $args);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $started = microtime(true);
        $pipes = [];
        $proc = @proc_open($command, $descriptors, $pipes, $cwd, $childEnv);
        if (!is_resource($proc)) {
            return [
                'ok' => false, 'exit' => null, 'stdout' => '', 'stderr' => '', 'timed_out' => false,
                'error' => 'Cannot start PHP child process.',
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ];
        }
        @fclose($pipes[0]);

        $stdout = '';
        $stderr = '';
        $timedOut = false;
        $exit = null;
        $lastStatus = null;
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $deadline = $started + max(1, $timeoutSeconds);
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            $ready = @stream_select($read, $write, $except, 0, 100000);
            if ($ready === false) {
                // Fall back to blocking reads if select is unavailable.
                $stdout .= (string) @stream_get_contents($pipes[1]);
                $stderr .= (string) @stream_get_contents($pipes[2]);
                break;
            }
            foreach ($read as $stream) {
                $chunk = @fread($stream, 65536);
                if (!is_string($chunk) || $chunk === '') {
                    continue;
                }
                if ($stream === $pipes[1]) {
                    if (strlen($stdout) < self::MAX_OUTPUT_BYTES) {
                        $stdout .= $chunk;
                    }
                } else {
                    if (strlen($stderr) < self::MAX_OUTPUT_BYTES) {
                        $stderr .= $chunk;
                    }
                }
            }
            $status = proc_get_status($proc);
            if (is_array($status)) {
                $lastStatus = $status;
                if (empty($status['running'])) {
                    if (isset($status['exitcode']) && (int) $status['exitcode'] >= 0) {
                        $exit = (int) $status['exitcode'];
                    }
                    break;
                }
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                @proc_terminate($proc);
                $killDeadline = microtime(true) + 1.0;
                while (microtime(true) < $killDeadline) {
                    $status = proc_get_status($proc);
                    if (is_array($status) && empty($status['running'])) {
                        $lastStatus = $status;
                        if (isset($status['exitcode']) && (int) $status['exitcode'] >= 0) {
                            $exit = (int) $status['exitcode'];
                        }
                        break;
                    }
                    usleep(50000);
                }
                if ($exit === null) {
                    @proc_terminate($proc, 9);
                }
                break;
            }
        }

        // Drain anything left.
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $restOut = @stream_get_contents($pipes[1]);
        $restErr = @stream_get_contents($pipes[2]);
        if (is_string($restOut) && $restOut !== '' && strlen($stdout) < self::MAX_OUTPUT_BYTES) {
            $stdout .= $restOut;
        }
        if (is_string($restErr) && $restErr !== '' && strlen($stderr) < self::MAX_OUTPUT_BYTES) {
            $stderr .= $restErr;
        }
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        // proc_close waits for the child to exit. On a timeout where the child
        // could not be terminated, do not block the deploy: abandon it instead.
        $stillRunning = false;
        $finalStatus = @proc_get_status($proc);
        if (is_array($finalStatus) && !empty($finalStatus['running'])) {
            $stillRunning = true;
        }
        if (!$stillRunning) {
            $closeCode = @proc_close($proc);
            if ($exit === null && is_int($closeCode) && $closeCode >= 0) {
                $exit = $closeCode;
            }
            if ($exit === null && is_array($finalStatus) && isset($finalStatus['exitcode']) && (int) $finalStatus['exitcode'] >= 0) {
                $exit = (int) $finalStatus['exitcode'];
            }
        }
        if ($exit === null && is_array($lastStatus) && isset($lastStatus['exitcode']) && (int) $lastStatus['exitcode'] >= 0) {
            $exit = (int) $lastStatus['exitcode'];
        }
        if ($exit === null) {
            $exit = $timedOut ? null : -1;
        }

        return [
            'ok' => !$timedOut && $exit === 0,
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'timed_out' => $timedOut,
            'error' => $timedOut ? 'PHP child process timed out.' : '',
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ];
    }
}
