<?php

declare(strict_types=1);

namespace GisooRelease;

/** Safety helpers for the deprecated in-place deploy paths only. */
final class LegacyUploadProtection
{
    /** Read and validate the fail-closed uploads policy before any legacy copy starts. */
    public static function readAndValidate(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('Required uploads protection file is missing or unreadable.');
        }
        $contents = file_get_contents($path);
        if (!is_string($contents) || $contents === '') {
            throw new \RuntimeException('Required uploads protection file is empty or unreadable.');
        }
        self::validateContents($contents);
        return $contents;
    }

    public static function validateContents(string $contents): void
    {
        foreach ([
            'RewriteEngine On',
            'RewriteRule ^products/[a-f0-9]{64}\\.jpg$ - [H=default-handler,L]',
            'RewriteCond %{REQUEST_URI} !\\.\\.',
            'RewriteRule ^catalog/(ormus|cyspersa|revival)/[a-z0-9.-]+\\.jpg$ - [H=default-handler,L]',
            'RewriteRule ^ - [F,NC,L]',
        ] as $required) {
            if (!str_contains($contents, $required)) {
                throw new \RuntimeException('Uploads protection file does not contain the required fail-closed allowlist.');
            }
        }
        if (str_contains($contents, '<IfModule mod_rewrite.c>')) {
            throw new \RuntimeException('Uploads protection must not make mod_rewrite optional.');
        }
    }

    /**
     * Install the validated policy by writing a sibling temp file and atomically
     * renaming it into place. A failure never reports success and leaves the
     * previous destination untouched until the rename commit point.
     *
     * The optional hook is a test seam for simulating interruption immediately
     * before the atomic rename; production callers must omit it.
     */
    public static function install(string $source, string $destination, ?callable $beforeCommit = null): void
    {
        $contents = self::readAndValidate($source);
        $directory = dirname($destination);
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new \RuntimeException('Uploads directory is not writable; protection was not installed.');
        }

        $temporary = $directory . '/.' . basename($destination) . '.tmp.' . bin2hex(random_bytes(8));
        $handle = @fopen($temporary, 'xb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot create temporary uploads protection file.');
        }

        try {
            $length = strlen($contents);
            $written = 0;
            while ($written < $length) {
                $chunk = fwrite($handle, substr($contents, $written));
                if ($chunk === false || $chunk === 0) {
                    throw new \RuntimeException('Failed while copying uploads protection file.');
                }
                $written += $chunk;
            }
            if (!fflush($handle)) {
                throw new \RuntimeException('Failed to flush uploads protection file.');
            }
            if (function_exists('fsync')) {
                @fsync($handle);
            }
            fclose($handle);
            $handle = null;

            if (!@chmod($temporary, 0644)
                || @file_get_contents($temporary) !== $contents
                || !hash_equals(hash('sha256', $contents), (string) @hash_file('sha256', $temporary))) {
                throw new \RuntimeException('Copied uploads protection file failed byte/hash verification.');
            }
            self::validateContents((string) @file_get_contents($temporary));
            if ($beforeCommit !== null) {
                $beforeCommit($temporary, $destination);
            }
            if (!@rename($temporary, $destination)) {
                throw new \RuntimeException('Cannot atomically install uploads protection file.');
            }

            $installed = @file_get_contents($destination);
            if (!is_string($installed) || !hash_equals(hash('sha256', $contents), hash('sha256', $installed))) {
                throw new \RuntimeException('Installed uploads protection failed read-back verification.');
            }
            self::validateContents($installed);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /** Snapshot hashes of existing regular uploads, excluding only the policy file. */
    public static function snapshotUploads(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }
        $snapshot = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen(rtrim($directory, DIRECTORY_SEPARATOR)) + 1));
            if ($relative === '.htaccess') {
                continue;
            }
            if ($entry->isLink()) {
                throw new \RuntimeException('Refusing legacy deploy with a symlink under uploads: ' . $relative);
            }
            if ($entry->isFile()) {
                $hash = @hash_file('sha256', $path);
                if (!is_string($hash)) {
                    throw new \RuntimeException('Cannot read existing upload before deploy: ' . $relative);
                }
                $snapshot[$relative] = $hash;
            }
        }
        ksort($snapshot, SORT_STRING);
        return $snapshot;
    }

    public static function assertUploadsPreserved(array $snapshot, string $directory): void
    {
        foreach ($snapshot as $relative => $expectedHash) {
            $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative);
            $actualHash = is_file($path) ? @hash_file('sha256', $path) : false;
            if (!is_string($actualHash) || !hash_equals((string) $expectedHash, $actualHash)) {
                throw new \RuntimeException('Existing upload was missing or changed during deploy: ' . $relative);
            }
        }
    }
}
