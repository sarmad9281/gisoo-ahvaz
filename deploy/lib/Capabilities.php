<?php

declare(strict_types=1);

namespace GisooRelease;

final class Capabilities
{
    /**
     * Verify the filesystem and PHP features the release flow actually relies on.
     * Never assume symlinks, proc control or special filesystem support.
     *
     * @param bool $needChildPhp require a PHP CLI child process (used for the
     *                           pre-activation health check and barrier probe)
     * @return array<int, string> list of problems (empty when supported)
     */
    public static function problems(Layout $layout, bool $needDownloadClient, bool $needChildPhp = false): array
    {
        $problems = [];

        if ($needChildPhp) {
            if (!function_exists('proc_open')) {
                $problems[] = 'proc_open() is disabled; a PHP CLI child process is required for the pre-activation health check.';
            } else {
                $ping = PhpProcess::ping();
                if (!$ping['ok']) {
                    $problems[] = 'PHP CLI child process check failed: ' . $ping['error'];
                }
            }
        }

        if (version_compare(PHP_VERSION, '8.1.0', '<')) {
            $problems[] = 'PHP 8.1 or newer is required (found ' . PHP_VERSION . ').';
        }
        if (!class_exists('ZipArchive')) {
            $problems[] = 'The PHP zip extension (ZipArchive) is required to unpack release artifacts.';
        }
        if (!function_exists('flock')) {
            $problems[] = 'flock() is required to prevent concurrent deploys.';
        }
        if (!function_exists('json_encode') || !function_exists('json_decode')) {
            $problems[] = 'The JSON extension is required.';
        }
        if (!function_exists('rename')) {
            $problems[] = 'rename() is required for atomic activation.';
        }
        if ($needDownloadClient) {
            $canCurl = function_exists('curl_init');
            $urlFopen = filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN);
            if (!$canCurl && !$urlFopen) {
                $problems[] = 'Neither cURL nor allow_url_fopen is available to download the release artifact.';
            }
        }

        $probeDirs = [$layout->stateDir(), $layout->releasesDir()];
        foreach ($probeDirs as $dir) {
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    $problems[] = 'Cannot create directory: ' . $dir;
                    continue;
                }
            }
            if (!is_writable($dir)) {
                $problems[] = 'Directory is not writable: ' . $dir;
                continue;
            }

            // Atomic rename probe in the same directory.
            $a = $dir . '/.probe-a-' . getmypid() . '-' . bin2hex(random_bytes(4));
            $b = $dir . '/.probe-b-' . getmypid() . '-' . bin2hex(random_bytes(4));
            $written = @file_put_contents($a, 'probe');
            if ($written === false) {
                $problems[] = 'Cannot write probe file in: ' . $dir;
                continue;
            }
            if (file_exists($b)) {
                @unlink($b);
            }
            if (!@rename($a, $b) || @file_get_contents($b) !== 'probe') {
                $problems[] = 'Atomic rename is not supported in: ' . $dir;
                @unlink($a);
                @unlink($b);
                continue;
            }
            @unlink($b);

            // Lock probe: detects filesystems where flock is a no-op or rejected.
            $lockProbe = $dir . '/.lock-probe-' . getmypid() . '-' . bin2hex(random_bytes(4));
            $fp = @fopen($lockProbe, 'c+');
            if ($fp === false) {
                $problems[] = 'Cannot create lock probe in: ' . $dir;
                continue;
            }
            $locked = @flock($fp, LOCK_EX | LOCK_NB);
            if (!$locked) {
                $problems[] = 'flock() is not usable in: ' . $dir;
            }
            if ($locked) {
                @flock($fp, LOCK_UN);
            }
            fclose($fp);
            @unlink($lockProbe);
        }

        if ($layout->initialized()) {
            foreach ([$layout->sharedDir(), $layout->stagingDir(), $layout->backupDir()] as $dir) {
                if (is_dir($dir) && !is_writable($dir)) {
                    $problems[] = 'Directory is not writable: ' . $dir;
                }
            }
        }

        return $problems;
    }
}
