<?php

declare(strict_types=1);

namespace GisooRelease;

class ReleaseException extends \RuntimeException
{
}

final class UsageException extends \RuntimeException
{
}

final class LockBusyException extends ReleaseException
{
}

final class HealthCheckException extends ReleaseException
{
}

/**
 * The target release's database schema contract is invalid or not satisfied
 * by the live database (SchemaContract). Raised BEFORE the target release is
 * activated; recorded as stage "schema_check_failed".
 */
final class SchemaContractException extends ReleaseException
{
}

class VerificationException extends ReleaseException
{
}

final class ProvenanceException extends VerificationException
{
}

final class Util
{
    public static function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    public static function isValidSha(string $sha): bool
    {
        return preg_match('/\A[0-9a-f]{40}\z/', $sha) === 1;
    }

    public static function isValidSha256(string $hash): bool
    {
        return preg_match('/\A[0-9a-fA-F]{64}\z/', $hash) === 1;
    }

    public static function ensureDir(string $dir, int $mode = 0755): void
    {
        if (is_dir($dir)) {
            return;
        }
        if (!@mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new ReleaseException('Cannot create directory: ' . $dir);
        }
    }

    /**
     * Write a file to a temporary sibling, flush/fsync it, then rename into place.
     * rename() within the same directory is the atomic commit point on POSIX filesystems.
     */
    public static function writeFileAtomic(string $path, string $contents, int $mode = 0644): void
    {
        $dir = dirname($path);
        self::ensureDir($dir);

        $tmp = $dir . '/.' . basename($path) . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        $fp = @fopen($tmp, 'wb');
        if ($fp === false) {
            throw new ReleaseException('Cannot open temporary file for: ' . $path);
        }

        try {
            $length = strlen($contents);
            $written = 0;
            while ($written < $length) {
                $chunk = fwrite($fp, substr($contents, $written));
                if ($chunk === false || $chunk === 0) {
                    throw new ReleaseException('Write failed for: ' . $path);
                }
                $written += $chunk;
            }
            if (!fflush($fp)) {
                throw new ReleaseException('Flush failed for: ' . $path);
            }
            if (function_exists('fsync')) {
                // Best effort: some network/shared filesystems reject fsync with false.
                @fsync($fp);
            }
        } finally {
            fclose($fp);
        }

        @chmod($tmp, $mode);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new ReleaseException('Atomic rename failed for: ' . $path);
        }
    }

    public static function rrmdir(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $items = @scandir($path);
        if ($items === false) {
            throw new ReleaseException('Cannot read directory for removal: ' . $path);
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $child = $path . '/' . $item;
            if (is_link($child) || is_file($child)) {
                if (!@unlink($child)) {
                    throw new ReleaseException('Cannot remove file: ' . $child);
                }
            } elseif (is_dir($child)) {
                self::rrmdir($child);
            }
        }
        if (!@rmdir($path)) {
            throw new ReleaseException('Cannot remove directory: ' . $path);
        }
    }

    /** Remove children of $dir but keep $dir itself. */
    public static function clearDirContents(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if ($items === false) {
            throw new ReleaseException('Cannot list directory: ' . $dir);
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            self::rrmdir($dir . '/' . $item);
        }
    }

    /**
     * Copy a directory tree. Refuses symlinks and special files.
     *
     * @return int number of files copied
     */
    public static function copyTree(string $src, string $dst): int
    {
        if (is_link($src)) {
            throw new ReleaseException('Refusing to copy symlink: ' . $src);
        }
        if (!is_dir($src)) {
            throw new ReleaseException('Source directory missing: ' . $src);
        }
        self::ensureDir($dst, 0755);
        $count = 0;
        $items = @scandir($src);
        if ($items === false) {
            throw new ReleaseException('Cannot read directory: ' . $src);
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $src . '/' . $item;
            $to = $dst . '/' . $item;
            if (is_link($from)) {
                throw new ReleaseException('Refusing to copy symlink: ' . $from);
            }
            if (is_dir($from)) {
                $count += self::copyTree($from, $to);
                continue;
            }
            if (!is_file($from)) {
                throw new ReleaseException('Refusing to copy special file: ' . $from);
            }
            if (!@copy($from, $to)) {
                throw new ReleaseException('Cannot copy file: ' . $from);
            }
            @chmod($to, 0644);
            $count++;
        }
        return $count;
    }

    /**
     * Return all regular files under $dir as relative paths (sorted, binary safe).
     * Symlinks are reported via the $symlinks output array and are NOT followed.
     *
     * @param array<int, string> $symlinks
     * @return array<int, string>
     */
    public static function listFiles(string $dir, array &$symlinks = [], string $prefix = ''): array
    {
        $files = [];
        $items = @scandir($dir);
        if ($items === false) {
            throw new ReleaseException('Cannot read directory: ' . $dir);
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            $rel = $prefix === '' ? $item : $prefix . '/' . $item;
            if (is_link($path)) {
                $symlinks[] = $rel;
                continue;
            }
            if (is_dir($path)) {
                $files = array_merge($files, self::listFiles($path, $symlinks, $rel));
                continue;
            }
            if (is_file($path)) {
                $files[] = $rel;
            }
        }
        sort($files, SORT_STRING);
        return $files;
    }

    /**
     * Compute the sha256, git blob SHA-1 and size of a file in one streaming pass.
     *
     * @return array{sha256: string, git_blob: string, size: int}
     */
    public static function fileHashes(string $path): array
    {
        $size = @filesize($path);
        if ($size === false) {
            throw new ReleaseException('Cannot stat file: ' . $path);
        }
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            throw new ReleaseException('Cannot read file: ' . $path);
        }
        $sha256 = hash_init('sha256');
        $sha1 = hash_init('sha1');
        hash_update($sha1, 'blob ' . $size . "\0");
        $read = 0;
        try {
            while (!feof($fp)) {
                $chunk = fread($fp, 65536);
                if ($chunk === false) {
                    throw new ReleaseException('Read failed for file: ' . $path);
                }
                if ($chunk === '') {
                    continue;
                }
                $read += strlen($chunk);
                hash_update($sha256, $chunk);
                hash_update($sha1, $chunk);
            }
        } finally {
            fclose($fp);
        }
        if ($read !== $size) {
            throw new ReleaseException('File size changed while hashing: ' . $path);
        }
        return [
            'sha256' => hash_final($sha256),
            'git_blob' => hash_final($sha1),
            'size' => (int) $size,
        ];
    }

    public static function testFailpoint(string $name): bool
    {
        return getenv('GISOO_RELEASE_TEST_FAILPOINTS') === '1'
            && getenv('GISOO_RELEASE_FAILPOINT') === $name;
    }

    public static function testEnv(string $name): ?string
    {
        if (getenv('GISOO_RELEASE_TEST_FAILPOINTS') !== '1') {
            return null;
        }
        $value = getenv($name);
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Throwaway probe so a deploy can hold the lock/state in a controlled stage
     * during automated tests. Never active unless test failpoints are enabled.
     */
    public static function testHold(string $stage): void
    {
        $wanted = self::testEnv('GISOO_RELEASE_TEST_HOLD_STAGE');
        $ms = self::testEnv('GISOO_RELEASE_TEST_HOLD_MS');
        if ($wanted === $stage && $ms !== null && ctype_digit($ms)) {
            usleep(min((int) $ms, 60000) * 1000);
        }
    }

    /** @return array<string, mixed> */
    public static function readJsonFile(string $file): array
    {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            throw new ReleaseException('Cannot read file: ' . $file);
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ReleaseException('Invalid JSON in ' . $file . ': ' . $e->getMessage());
        }
        if (!is_array($data)) {
            throw new ReleaseException('JSON root is not an object in: ' . $file);
        }
        return $data;
    }

    /** @param mixed $data */
    public static function jsonPretty($data): string
    {
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($encoded === false) {
            throw new ReleaseException('JSON encode failed: ' . json_last_error_msg());
        }
        return $encoded . "\n";
    }

    public static function sanitizeError(string $message): string
    {
        $message = str_replace(["\r", "\n"], ' ', $message);
        if (strlen($message) > 500) {
            $message = substr($message, 0, 500) . '...';
        }
        return $message;
    }
}
