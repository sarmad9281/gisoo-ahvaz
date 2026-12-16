<?php
/** One-shot, CLI-only host capability probe. Does not deploy or change the database. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$dir = '/home/gisooahv/domains/gisooahvaz.ir/release-tool';
if (realpath(__DIR__) !== $dir || is_link(__DIR__)) { fwrite(STDERR, "Invalid tool location.\n"); exit(1); }
umask(0077);
$lock = @fopen($dir . '/.capabilities-once.lock', 'x');
if ($lock === false) { exit(0); }
fclose($lock);
ob_start();
register_shutdown_function(static function () use ($dir): void {
    $output = (string) ob_get_contents();
    $last = error_get_last();
    if ($last !== null && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $output .= "\nFatal error: " . $last['message'] . "\n";
    }
    file_put_contents($dir . '/capabilities.log', $output, LOCK_EX);
    ob_end_clean();
});
try {
    $sha = '95c928bfa516d0aa269e7610b3dee81c0508c235';
    $rootName = 'gisoo-ahvaz-' . $sha;
    $zipFile = $dir . '/' . $rootName . '.zip';
    $source = $dir . '/' . $rootName;
    $deploy = $source . '/deploy';
    if (!class_exists('ZipArchive')) { throw new RuntimeException('PHP zip extension unavailable.'); }
    foreach ([$dir, $source, $deploy] as $p) {
        if (is_link($p) || !is_dir($p) || ((fileperms($p) & 0022) !== 0)) {
            throw new RuntimeException('Unsafe tool directory or permissions.');
        }
    }
    if (is_link($zipFile) || !is_file($zipFile) || !hash_equals('3ddd39e1d81d33a9fdbeb39e5d5ca35f075e2506f0b28aa19e177eb0b87f4193', hash_file('sha256', $zipFile))) {
        throw new RuntimeException('Archive checksum mismatch.');
    }
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) { throw new RuntimeException('Cannot open archive.'); }
    $prefix = $rootName . '/deploy/';
    $expected = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->statIndex($i);
        $name = $entry['name'];
        if (!str_starts_with($name, $prefix) || str_ends_with($name, '/')) { continue; }
        $rel = substr($name, strlen($prefix));
        if ($rel === '' || str_contains($rel, "\\") || preg_match('#(^|/)\.\.?(/|$)#', $rel)) {
            throw new RuntimeException('Invalid archive path.');
        }
        $bytes = $zip->getFromIndex($i);
        if (!is_string($bytes)) { throw new RuntimeException('Cannot read archive entry.'); }
        $expected[$rel] = hash('sha256', $bytes);
    }
    $zip->close();
    if (!isset($expected['release.php'], $expected['lib/ReleaseManager.php'], $expected['gate/index.php'])) {
        throw new RuntimeException('Required tool files missing from archive.');
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($deploy, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    $seen = [];
    foreach ($it as $item) {
        $p = $item->getPathname();
        if ($item->isLink() || (($item->getPerms() & 0022) !== 0)) { throw new RuntimeException('Unsafe tool file or permissions.'); }
        if ($item->isDir()) { continue; }
        if (!$item->isFile()) { throw new RuntimeException('Unexpected non-file in tool directory.'); }
        $rel = substr($p, strlen($deploy) + 1);
        if (!isset($expected[$rel]) || !hash_equals($expected[$rel], hash_file('sha256', $p))) {
            throw new RuntimeException('Tool files differ from verified archive.');
        }
        $seen[$rel] = true;
    }
    if (count($seen) !== count($expected)) { throw new RuntimeException('Tool files missing.'); }
    echo "Archive and tool files verified.\n";
    // The capability check creates non-secret directories for future web use.
    umask(0022);
    $argv = [$deploy . '/release.php', 'capabilities', '--root=/home/gisooahv/domains/gisooahvaz.ir', '--json'];
    require $deploy . '/release.php';
} catch (Throwable $e) {
    echo 'REFUSED: ' . $e->getMessage() . "\n";
    exit(1);
}
