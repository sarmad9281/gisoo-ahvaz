<?php
/**
 * Gisoo Beauty - server-side deploy pull script (DirectAdmin shared hosting)
 *
 * Usage (cron):
 *   /usr/local/bin/php /home/gisooahv/domains/gisooahvaz.ir/app/deploy_pull.php
 *
 * What it does:
 * - Downloads latest main.zip from GitHub
 * - Deploys public/ -> public_html/
 * - Deploys src/config/database/docs -> app/
 * - Adjusts public_html/index.php for DirectAdmin layout
 * - NEVER overwrites app/config/config.local.php or public_html/uploads/*
 */

declare(strict_types=1);

$repoZipUrl = getenv('GISOO_REPO_ZIP_URL') ?: 'https://github.com/sarmad9281/gisoo-ahvaz/archive/refs/heads/main.zip';
$domainDir  = getenv('GISOO_DOMAIN_DIR') ?: '/home/gisooahv/domains/gisooahvaz.ir';
$publicHtml = getenv('GISOO_PUBLIC_HTML') ?: ($domainDir . '/public_html');
$appDir     = getenv('GISOO_APP_DIR') ?: ($domainDir . '/app');
$tmpBase    = getenv('GISOO_TMP_DIR') ?: sys_get_temp_dir();
$logFile    = getenv('GISOO_DEPLOY_LOG') ?: ($tmpBase . '/gisoo-deploy.log');

function log_line(string $msg): void {
    global $logFile;
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    echo $line;
    @file_put_contents($logFile, $line, FILE_APPEND);
}

function rrmdir_contents(string $dir, array $keep = []): void {
    if (!is_dir($dir)) return;
    $items = scandir($dir);
    if ($items === false) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        if (in_array($item, $keep, true)) continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
}

function rcopy(string $src, string $dst): void {
    if (!is_dir($dst)) {
        if (!mkdir($dst, 0755, true) && !is_dir($dst)) {
            throw new RuntimeException("Cannot create dir: $dst");
        }
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($src) + 1);
        $target = $dst . DIRECTORY_SEPARATOR . $rel;
        if ($f->isDir()) {
            if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
                throw new RuntimeException("Cannot create dir: $target");
            }
        } else {
            $parent = dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                throw new RuntimeException("Cannot create dir: $parent");
            }
            if (!copy($f->getPathname(), $target)) {
                throw new RuntimeException("Cannot copy: " . $f->getPathname());
            }
        }
    }
}

function download_file(string $url, string $dest): void {
    // Prefer PHP cURL extension
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            $fp = @fopen($dest, 'wb');
            if ($fp !== false) {
                curl_setopt($ch, CURLOPT_FILE, $fp);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20);
                curl_setopt($ch, CURLOPT_TIMEOUT, 120);
                curl_setopt($ch, CURLOPT_FAILONERROR, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_USERAGENT, 'gisoo-deploy/1.0');
                $ok = curl_exec($ch);
                $err = curl_error($ch);
                $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                fclose($fp);
                if ($ok === true && is_file($dest) && filesize($dest) > 0) {
                    return;
                }
                @unlink($dest);
                log_line('cURL download failed (HTTP ' . $status . '): ' . $err);
            } else {
                curl_close($ch);
            }
        }
    }

    // Fallback: PHP stream
    $ctx = stream_context_create([
        'http' => ['timeout' => 120, 'follow_location' => 1, 'header' => "User-Agent: gisoo-deploy/1.0\r\n"],
        'https' => ['timeout' => 120, 'follow_location' => 1, 'header' => "User-Agent: gisoo-deploy/1.0\r\n"],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false || $data === '') {
        throw new RuntimeException('Download failed: ' . $url);
    }
    if (file_put_contents($dest, $data) === false) {
        throw new RuntimeException('Cannot write: ' . $dest);
    }
}

function extract_zip(string $zipFile, string $destDir): string {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive not available on this server.');
    }
    $zip = new ZipArchive();
    $res = $zip->open($zipFile);
    if ($res !== true) {
        throw new RuntimeException('Cannot open zip (code ' . $res . ')');
    }
    if (!$zip->extractTo($destDir)) {
        $zip->close();
        throw new RuntimeException('Cannot extract zip');
    }
    $zip->close();

    $items = scandir($destDir);
    if ($items === false) throw new RuntimeException('Cannot read extract dir');
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $destDir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) return $path;
    }
    throw new RuntimeException('Extracted repo root not found');
}

// Safety guard: reject both the state marker and the gate entrypoint. This
// legacy in-place deploy must never delete an initialized immutable layout.
$releaseState = $domainDir . '/state/state.json';
$gateMarker = is_file($publicHtml . '/index.php')
    ? strpos((string) @file_get_contents($publicHtml . '/index.php'), 'GISOO_RELEASE_GATE') !== false
    : false;
if (is_file($releaseState) || $gateMarker) {
    $msg = 'REFUSED: the immutable release layout is initialized at ' . $domainDir . '. Use deploy/release.php instead.';
    log_line($msg);
    fwrite(STDERR, $msg . PHP_EOL);
    exit(2);
}

try {
    log_line('=== Gisoo deploy start ===');

    foreach ([$publicHtml, $appDir, $appDir . '/src', $appDir . '/config', $appDir . '/database', $appDir . '/docs', $publicHtml . '/uploads'] as $dir) {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create dir: ' . $dir);
        }
    }

    $workDir = rtrim($tmpBase, '/') . '/gisoo-deploy-' . getmypid();
    @mkdir($workDir, 0755, true);
    $zipFile = $workDir . '/main.zip';

    log_line('Downloading repo zip...');
    download_file($repoZipUrl, $zipFile);
    log_line('Downloaded: ' . filesize($zipFile) . ' bytes');

    log_line('Extracting...');
    $repoRoot = extract_zip($zipFile, $workDir);
    log_line('Repo root: ' . $repoRoot);

    foreach (['public', 'src', 'config', 'database', 'docs', 'deploy/lib'] as $needed) {
        if (!is_dir($repoRoot . '/' . $needed)) {
            throw new RuntimeException('Missing folder in repo: ' . $needed);
        }
    }

    require_once $repoRoot . '/deploy/lib/LegacyUploadProtection.php';
    $protectionSource = $repoRoot . '/public/uploads/.htaccess';
    $protectionContents = \GisooRelease\LegacyUploadProtection::readAndValidate($protectionSource); // fail before any in-place deletion
    $protectionHash = hash('sha256', $protectionContents);
    $uploadsSnapshot = \GisooRelease\LegacyUploadProtection::snapshotUploads($publicHtml . '/uploads');
    $privateConfig = $appDir . '/config/config.local.php';
    $privateConfigHash = is_file($privateConfig) ? @hash_file('sha256', $privateConfig) : null;
    if (is_file($privateConfig) && !is_string($privateConfigHash)) {
        throw new RuntimeException('Cannot verify private config before deploy; refusing to continue.');
    }
    require_once $repoRoot . '/deploy/lib/SchemaContract.php';
    require_once $repoRoot . '/deploy/lib/CatalogImageMigration.php';
    if (\GisooRelease\CatalogImageMigration::hasSources($publicHtml . '/assets')) {
        $pdo = \GisooRelease\SchemaContract::connectFromSharedConfig($privateConfig);
        \GisooRelease\CatalogImageMigration::migrate($publicHtml . '/assets', $publicHtml . '/uploads', $pdo);
        log_line('Legacy catalog images copied and verified before web-root replacement.');
    }
    // Install and verify the fail-closed policy before any in-place app/webroot mutation.
    \GisooRelease\LegacyUploadProtection::install(
        $protectionSource,
        $publicHtml . '/uploads/.htaccess'
    );

    // Deploy app (outside web root)
    log_line('Deploying app/src ...');
    rrmdir_contents($appDir . '/src');
    rcopy($repoRoot . '/src', $appDir . '/src');

    log_line('Deploying app/database ...');
    rrmdir_contents($appDir . '/database');
    rcopy($repoRoot . '/database', $appDir . '/database');

    log_line('Deploying app/docs ...');
    rrmdir_contents($appDir . '/docs');
    rcopy($repoRoot . '/docs', $appDir . '/docs');

    log_line('Deploying app/config (keeping config.local.php) ...');
    // Copy config files but never overwrite config.local.php
    $configIt = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($repoRoot . '/config', FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($configIt as $f) {
        $rel = substr($f->getPathname(), strlen($repoRoot . '/config') + 1);
        if ($rel === 'config.local.php') continue;
        $target = $appDir . '/config/' . $rel;
        if ($f->isDir()) {
            if (!is_dir($target)) mkdir($target, 0755, true);
        } else {
            $parent = dirname($target);
            if (!is_dir($parent)) mkdir($parent, 0755, true);
            copy($f->getPathname(), $target);
        }
    }
    if (!is_file($appDir . '/config/config.local.php')) {
        log_line('WARNING: app/config/config.local.php missing. Create it from config.example.php');
    }

    // Deploy public_html (keep uploads)
    log_line('Deploying public_html (keeping uploads/) ...');
    rrmdir_contents($publicHtml, ['uploads']);
    $publicIt = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($repoRoot . '/public', FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($publicIt as $f) {
        $rel = substr($f->getPathname(), strlen($repoRoot . '/public') + 1);
        // don't touch real uploads content; protective files handled below
        if ($rel === 'uploads' || str_starts_with($rel, 'uploads' . DIRECTORY_SEPARATOR)) {
            continue;
        }
        $target = $publicHtml . '/' . $rel;
        if ($f->isDir()) {
            if (!is_dir($target)) mkdir($target, 0755, true);
        } else {
            $parent = dirname($target);
            if (!is_dir($parent)) mkdir($parent, 0755, true);
            copy($f->getPathname(), $target);
        }
    }

    // Re-verify the exact policy installed before the in-place copy began.
    $installedProtection = \GisooRelease\LegacyUploadProtection::readAndValidate($publicHtml . '/uploads/.htaccess');
    if (!hash_equals($protectionHash, hash('sha256', $installedProtection))) {
        throw new RuntimeException('Installed uploads protection differs from the validated source.');
    }
    if (is_file($repoRoot . '/public/uploads/.gitkeep') && !is_file($publicHtml . '/uploads/.gitkeep')) {
        if (!copy($repoRoot . '/public/uploads/.gitkeep', $publicHtml . '/uploads/.gitkeep')
            || @file_get_contents($publicHtml . '/uploads/.gitkeep') !== @file_get_contents($repoRoot . '/public/uploads/.gitkeep')) {
            throw new RuntimeException('Cannot preserve the uploads placeholder file.');
        }
    }

    \GisooRelease\LegacyUploadProtection::assertUploadsPreserved($uploadsSnapshot, $publicHtml . '/uploads');
    if (is_string($privateConfigHash)
        && (!is_file($privateConfig) || !hash_equals($privateConfigHash, (string) @hash_file('sha256', $privateConfig)))) {
        throw new RuntimeException('Private config changed or disappeared during deploy.');
    }

    // Adjust entrypoint for DirectAdmin layout
    log_line('Patching public_html/index.php for DirectAdmin layout ...');
    $indexFile = $publicHtml . '/index.php';
    $index = file_get_contents($indexFile);
    if ($index === false) throw new RuntimeException('Cannot read index.php');
    $index2 = str_replace(
        "dirname(__DIR__) . '/src/",
        "dirname(__DIR__) . '/app/src/",
        $index
    );
    if ($index2 === $index && strpos($index, "dirname(__DIR__) . '/app/src/") === false) {
        throw new RuntimeException('index.php pattern not found');
    }
    file_put_contents($indexFile, $index2);

    // Write deploy status (versioned) for quick verification
    $versionFile = $appDir . '/deploy-version.txt';
    $version = 0;
    if (is_file($versionFile)) {
        $version = (int) trim((string) @file_get_contents($versionFile));
    }
    $version++;
    @file_put_contents($versionFile, (string) $version);
    $status = [
        'status' => 'ok',
        'version' => $version,
        'deployed_at' => date('Y-m-d H:i:s P'),
        'zip_bytes' => @filesize($zipFile) ?: 0,
    ];
    @file_put_contents($publicHtml . '/deploy-status.json', json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    @file_put_contents($publicHtml . '/deploy-status.txt', "status=ok\nversion={$version}\ndeployed_at={$status['deployed_at']}\nzip_bytes={$status['zip_bytes']}\n");

    // Cleanup
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($workDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($workDir);

    log_line('=== Deploy complete === (v' . $version . ')');
    exit(0);
} catch (Throwable $e) {
    log_line('ERROR: ' . $e->getMessage());
    exit(1);
}
