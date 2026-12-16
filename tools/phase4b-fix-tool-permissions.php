<?php
/** CLI only. Repair the disposable release-tool/deploy copy, then rerun its verifier once. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$dir = '/home/gisooahv/domains/gisooahvaz.ir/release-tool';
if (is_link(__DIR__) || realpath(__DIR__) !== $dir || ((fileperms($dir) & 0022) !== 0)) { exit(1); }
umask(0077);
$lock = @fopen($dir . '/.fix-tool-permissions-once.lock', 'x');
if ($lock === false) { exit(0); }
fclose($lock);
ob_start();
$repairComplete = false;
register_shutdown_function(static function () use ($dir, &$repairComplete): void {
    if ($repairComplete || ob_get_level() === 0) { return; }
    $output = (string) ob_get_contents();
    $last = error_get_last();
    if ($last !== null && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $output .= "\nFatal: " . $last['message'] . "\n";
    }
    file_put_contents($dir . '/permissions-fix.log', $output, LOCK_EX);
    ob_end_clean();
});
try {
    $name = 'gisoo-ahvaz-95c928bfa516d0aa269e7610b3dee81c0508c235';
    $archive = $dir . '/' . $name . '.zip';
    $source = $dir . '/' . $name;
    $deploy = $source . '/deploy';
    $probe = $dir . '/phase4b-capabilities-once.php';
    if (is_link($archive) || !is_file($archive) || !hash_equals('3ddd39e1d81d33a9fdbeb39e5d5ca35f075e2506f0b28aa19e177eb0b87f4193', hash_file('sha256', $archive))) {
        throw new RuntimeException('Archive checksum mismatch.');
    }
    if (is_link($source) || realpath($source) !== $source || ((fileperms($source) & 0022) !== 0)) {
        throw new RuntimeException('Unsafe source directory.');
    }
    if (is_link($deploy) || realpath($deploy) !== $deploy || !is_dir($deploy)) {
        throw new RuntimeException('Unsafe deploy directory.');
    }
    if (is_link($probe) || !is_file($probe) || ((fileperms($probe) & 0022) !== 0)
        || !hash_equals('c40205779afcd8fed8c3d40e093f6a2303b71b168bac699cb78d2cc39dece1ea', hash_file('sha256', $probe))) {
        throw new RuntimeException('Capability probe verification failed.');
    }
    $fix = static function (string $path) use (&$fix, $deploy): void {
        if (is_link($path) || realpath($path) !== $path || ($path !== $deploy && !str_starts_with($path, $deploy . '/'))) {
            throw new RuntimeException('Unsafe link or path in tool directory.');
        }
        if (is_dir($path)) {
            if (!chmod($path, 0755)) { throw new RuntimeException('Cannot fix tool directory permissions.'); }
            $items = scandir($path);
            if ($items === false) { throw new RuntimeException('Cannot read tool directory.'); }
            foreach ($items as $item) {
                if ($item !== '.' && $item !== '..') { $fix($path . '/' . $item); }
            }
        } elseif (is_file($path)) {
            if (!chmod($path, 0644)) { throw new RuntimeException('Cannot fix tool file permissions.'); }
        } else {
            throw new RuntimeException('Unexpected special file in tool directory.');
        }
    };
    $fix($deploy);
    echo "Tool copy permissions repaired.\n";
    $oldLock = $dir . '/.capabilities-once.lock';
    if (is_link($oldLock) || (file_exists($oldLock) && (!is_file($oldLock) || !unlink($oldLock)))) {
        throw new RuntimeException('Cannot clear previous capability-probe lock.');
    }
    // Keep the permission-repair log independent from the probe shutdown log.
    file_put_contents($dir . '/permissions-fix.log', (string) ob_get_contents(), LOCK_EX);
    ob_end_clean();
    $repairComplete = true;
    require $probe;
} catch (Throwable $e) {
    echo 'REFUSED: ' . $e->getMessage() . "\n";
    exit(1);
}
