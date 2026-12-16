<?php
/** CLI-only, once: install a SHA-pinned deploy toolkit outside the web root. Never cut over. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$dir = '/home/gisooahv/domains/gisooahvaz.ir/release-tool';
if (is_link(__DIR__) || realpath(__DIR__) !== $dir || ((fileperms($dir) & 0022) !== 0)) { exit(1); }
umask(0077);
$lock = @fopen($dir . '/.toolkit-install-once.lock', 'x');
if ($lock === false) { exit(0); }
fclose($lock);
$report = ['result' => 'failed', 'site_changed' => false];
register_shutdown_function(static function () use ($dir, &$report): void {
    $last = error_get_last();
    if (is_array($last) && in_array($last['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true)) {
        $report['result'] = 'failed'; $report['error'] = 'fatal_install_error';
    }
    file_put_contents($dir . '/toolkit-install.log', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
});
try {
    $sha = '2db697f9330ba6a4e04990408f978d38256383fb';
    $expectedHash = 'd20477a0000e589ff65e97221d24bfa8822a206a4cee17d57eec3c0703574cef';
    $final = $dir . '/toolkit-' . $sha;
    if (file_exists($final) || is_link($final)) { throw new RuntimeException('destination_exists'); }
    if (!function_exists('curl_init') || !class_exists('ZipArchive')) { throw new RuntimeException('missing_php_capability'); }
    $tmp = $dir . '/.toolkit-install-' . bin2hex(random_bytes(8));
    if (!mkdir($tmp, 0700)) { throw new RuntimeException('temporary_directory_failed'); }
    $archive = $tmp . '/source.zip';
    $fp = fopen($archive, 'xb');
    if ($fp === false) { throw new RuntimeException('archive_file_failed'); }
    $bytes = 0;
    $ch = curl_init('https://codeload.github.com/sarmad9281/gisoo-ahvaz/zip/' . $sha);
    if ($ch === false) { fclose($fp); throw new RuntimeException('archive_download_failed'); }
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 120,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'gisoo-tool-install/1.0',
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use ($fp, &$bytes): int {
            $bytes += strlen($chunk);
            if ($bytes > 10000000) { return 0; }
            $written = fwrite($fp, $chunk);
            return is_int($written) ? $written : 0;
        },
    ]);
    $ok = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch); fclose($fp);
    if ($ok !== true || $http !== 200 || $bytes === 0) { throw new RuntimeException('archive_download_failed'); }
    if (!hash_equals($expectedHash, hash_file('sha256', $archive))) { throw new RuntimeException('archive_integrity_failed'); }
    $zip = new ZipArchive();
    if ($zip->open($archive, ZipArchive::CHECKCONS) !== true) { throw new RuntimeException('archive_open_failed'); }
    $files = [
        'release.php', 'gate/.htaccess', 'gate/barrier.htaccess', 'gate/index.php', 'probe/health.php',
        'lib/Artifact.php', 'lib/Capabilities.php', 'lib/HealthProbe.php', 'lib/Http.php', 'lib/Layout.php',
        'lib/LegacyUploadProtection.php', 'lib/PhpProcess.php', 'lib/Provenance.php', 'lib/ReleaseManager.php',
        'lib/SchemaContract.php', 'lib/State.php', 'lib/Util.php', 'lib/WebProbe.php',
    ];
    umask(0022);
    foreach (['deploy', 'deploy/gate', 'deploy/probe', 'deploy/lib'] as $subdir) {
        if (!mkdir($tmp . '/' . $subdir, 0755)) { throw new RuntimeException('tool_directory_failed'); }
    }
    foreach ($files as $file) {
        $data = $zip->getFromName('gisoo-ahvaz-' . $sha . '/deploy/' . $file);
        if (!is_string($data) || $data === '') { throw new RuntimeException('tool_file_missing'); }
        $target = $tmp . '/deploy/' . $file;
        if (file_put_contents($target, $data, LOCK_EX) !== strlen($data) || !chmod($target, 0644)
            || !hash_equals(hash('sha256', $data), hash_file('sha256', $target))) {
            throw new RuntimeException('tool_file_write_failed');
        }
    }
    $zip->close();
    if (!unlink($archive) || !chmod($tmp, 0755) || !rename($tmp, $final)) {
        throw new RuntimeException('tool_install_failed');
    }
    $report = ['result' => 'ok', 'toolkit_sha' => $sha, 'files_verified' => count($files), 'site_changed' => false];
} catch (Throwable $e) {
    $errors = ['destination_exists','missing_php_capability','temporary_directory_failed','archive_file_failed',
        'archive_download_failed','archive_integrity_failed','archive_open_failed','tool_directory_failed',
        'tool_file_missing','tool_file_write_failed','tool_install_failed'];
    $report['error'] = in_array($e->getMessage(), $errors, true) ? $e->getMessage() : 'unexpected_install_error';
    exit(1);
}
