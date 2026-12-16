<?php

declare(strict_types=1);

namespace GisooRelease;

use ZipArchive;

final class Artifact
{
    public const REPO_SLUG_DEFAULT = 'sarmad9281/gisoo-ahvaz';
    public const INCLUDED_DIRS = ['public', 'src', 'config', 'database', 'docs'];
    public const REQUIRED_FILES = [
        'public/index.php',
        'public/.htaccess',
        'src/bootstrap.php',
        'src/config.php',
        'config/config.example.php',
        'database/schema.sql',
    ];
    public const MAX_ENTRIES = 20000;
    public const MAX_UNCOMPRESSED_BYTES = 268435456; // 256 MiB

    public const PROVENANCE_SOURCE_GITHUB = 'github-api-commit-tree';

    public static function repoSlug(): string
    {
        $slug = getenv('GISOO_RELEASE_REPO_SLUG');
        if (!is_string($slug) || preg_match('#\A[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\z#', $slug) !== 1) {
            $slug = self::REPO_SLUG_DEFAULT;
        }
        return $slug;
    }

    public static function archivePrefix(string $sha): string
    {
        $slug = self::repoSlug();
        $name = substr($slug, strpos($slug, '/') + 1);
        return $name . '-' . $sha . '/';
    }

    public static function defaultUrl(string $sha): string
    {
        return 'https://github.com/' . self::repoSlug() . '/archive/' . $sha . '.zip';
    }

    /** Download the artifact to $dest. Returns byte count. */
    public static function download(string $url, string $dest): int
    {
        $fp = @fopen($dest, 'wb');
        if ($fp === false) {
            throw new ReleaseException('Cannot open artifact destination: ' . $dest);
        }
        $ok = false;
        $error = '';
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                if ($ch !== false) {
                    curl_setopt($ch, CURLOPT_FILE, $fp);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                    curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                    curl_setopt($ch, CURLOPT_FAILONERROR, true);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                    curl_setopt($ch, CURLOPT_USERAGENT, 'gisoo-release/1.0');
                    $ok = curl_exec($ch) === true;
                    if (!$ok) {
                        $error = 'HTTP ' . (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) . ': ' . curl_error($ch);
                    }
                    curl_close($ch);
                }
            }
            if (!$ok && filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
                @fclose($fp);
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => 300,
                        'follow_location' => 1,
                        'max_redirects' => 5,
                        'ignore_errors' => false,
                        'header' => "User-Agent: gisoo-release/1.0\r\n",
                    ],
                    'https' => [
                        'timeout' => 300,
                        'follow_location' => 1,
                        'max_redirects' => 5,
                        'header' => "User-Agent: gisoo-release/1.0\r\n",
                    ],
                ]);
                $data = @file_get_contents($url, false, $ctx);
                if (is_string($data) && $data !== '') {
                    $written = @file_put_contents($dest, $data);
                    if ($written === strlen($data)) {
                        $ok = true;
                    } else {
                        $error = 'Short write while downloading artifact';
                    }
                } else {
                    $error = $error !== '' ? $error : 'Stream download failed';
                }
                $fp = null;
            }
        } finally {
            if (is_resource($fp)) {
                fclose($fp);
            }
        }

        clearstatcache(true, $dest);
        $bytes = is_file($dest) ? (int) filesize($dest) : 0;
        if (!$ok || $bytes <= 0) {
            @unlink($dest);
            throw new ReleaseException('Artifact download failed: ' . Util::sanitizeError($error));
        }
        return $bytes;
    }

    /**
     * Validate a zip artifact, extract only the deployable tree into $releaseDir,
     * and write release.json. Returns the manifest (without release.json entry).
     *
     * @param callable(string):void $onStage
     * @return array<string, mixed>
     */
    public static function buildRelease(string $zipPath, string $sha, string $releaseDir, callable $onStage, ?array $provenance = null): array
    {
        if (!Util::isValidSha($sha)) {
            throw new VerificationException('Invalid SHA.');
        }
        if (!class_exists('ZipArchive')) {
            throw new ReleaseException('ZipArchive is not available on this PHP.');
        }
        if (!is_file($zipPath)) {
            throw new VerificationException('Artifact file not found.');
        }
        if ($provenance === null) {
            // Provenance is mandatory: an extract without an independent
            // confirmation of the commit tree must never produce a release.
            throw new ProvenanceException('Artifact provenance was not verified; refusing to build a release.');
        }
        $provenanceFiles = $provenance['files'] ?? null;
        if (!is_array($provenanceFiles) || $provenanceFiles === []) {
            throw new ProvenanceException('Artifact provenance listing is empty.');
        }
        unset($provenance['files']);

        $onStage('extracting');
        $zip = new ZipArchive();
        $open = $zip->open($zipPath, ZipArchive::CHECKCONS);
        if ($open !== true) {
            throw new VerificationException('Artifact is not a valid zip archive (code ' . (int) $open . ').');
        }

        try {
            $numFiles = (int) $zip->numFiles;
            if ($numFiles <= 0) {
                throw new VerificationException('Artifact archive is empty.');
            }
            if ($numFiles > self::MAX_ENTRIES) {
                throw new VerificationException('Artifact contains too many entries.');
            }
            $prefix = self::archivePrefix($sha);
            $seen = [];
            $totalBytes = 0;
            $entries = [];
            $archiveFiles = [];
            $verifiedBlobs = [];

            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat) || !isset($stat['name']) || !is_string($stat['name'])) {
                    throw new VerificationException('Artifact contains an unreadable entry.');
                }
                $name = $stat['name'];
                $clean = self::validateEntryName($name);
                if (isset($seen[$clean])) {
                    throw new VerificationException('Artifact contains a duplicate entry: ' . $clean);
                }
                $seen[$clean] = true;
                $entryIsDir = substr($name, -1) === '/';
                $entryRelative = ($clean !== rtrim($prefix, '/') && str_starts_with($clean, $prefix))
                    ? substr($clean, strlen($prefix))
                    : null;
                if (!$entryIsDir && $entryRelative !== null && !isset($archiveFiles[$entryRelative])) {
                    $archiveFiles[$entryRelative] = true;
                }

                if (($stat['encryption_method'] ?? 0) !== 0) {
                    throw new VerificationException('Artifact contains an encrypted entry.');
                }

                // Reject symlink entries stored with Unix file type bits.
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                    if ($opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
                        throw new VerificationException('Artifact contains a symlink entry: ' . $clean);
                    }
                }

                $isDir = substr($name, -1) === '/';
                if (!$isDir && !isset($stat['size'])) {
                    throw new VerificationException('Artifact entry has no size: ' . $clean);
                }
                $size = $isDir ? 0 : (int) $stat['size'];
                if ($size < 0) {
                    throw new VerificationException('Artifact entry has an invalid size: ' . $clean);
                }
                $totalBytes += $size;
                if ($totalBytes > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new VerificationException('Artifact expands beyond the allowed size limit.');
                }

                // Every entry must live under the exact expected repository root.
                if ($clean !== rtrim($prefix, '/') && strpos($clean, $prefix) !== 0) {
                    throw new VerificationException('Artifact root does not match requested SHA (' . $sha . ').');
                }
                $relative = substr($clean, strlen($prefix));
                if ($isDir) {
                    continue;
                }
                if ($relative === '') {
                    throw new VerificationException('Artifact contains an unexpected root file.');
                }

                self::assertEntryAllowed($relative, $clean);
                $entries[$i] = ['relative' => $relative, 'name' => $name, 'size' => $size];
            }

            Util::ensureDir($releaseDir, 0755);
            Util::clearDirContents($releaseDir);

            $selected = [];
            foreach ($entries as $i => $entry) {
                $relative = $entry['relative'];
                $top = explode('/', $relative, 2)[0];
                if (!in_array($top, self::INCLUDED_DIRS, true)) {
                    // Not part of the deployed tree; validated but not extracted.
                    continue;
                }
                if (str_starts_with($relative, 'public/uploads/')) {
                    // Only placeholder files may exist here; never copied into a release.
                    continue;
                }
                $selected[$i] = $entry;
            }

            $onStage('verifying');

            // Verify the content of every file in the archive against the
            // commit tree; extract only the deployable subset.
            foreach ($entries as $i => $entry) {
                $relative = $entry['relative'];
                $data = $zip->getFromIndex($i);
                if (!is_string($data)) {
                    throw new VerificationException('Cannot read artifact entry: ' . $entry['name']);
                }
                if (strlen($data) !== $entry['size']) {
                    throw new VerificationException('Artifact entry size mismatch: ' . $entry['name']);
                }
                $expectedBlob = $provenanceFiles[$relative] ?? null;
                if (!is_string($expectedBlob) || $expectedBlob === '') {
                    throw new ProvenanceException('Artifact contains a file that is not part of the commit tree: ' . $relative);
                }
                if (!hash_equals($expectedBlob, Provenance::gitBlobSha($data))) {
                    throw new ProvenanceException('Artifact content does not match the commit tree: ' . $relative);
                }
                $verifiedBlobs[$relative] = $relative;
                if (!isset($selected[$i])) {
                    continue;
                }
                $target = $releaseDir . '/' . $relative;
                Util::ensureDir(dirname($target), 0755);
                if (@file_put_contents($target, $data) !== strlen($data)) {
                    throw new ReleaseException('Cannot write release file: ' . $relative);
                }
                @chmod($target, 0644);
                if (str_ends_with(strtolower($relative), '.php')) {
                    self::assertPhpParses($target, $data, $relative);
                }
            }
        } finally {
            $zip->close();
        }

        // The archive and the trusted commit tree must describe the same file
        // set: no extra archive files, no missing commit files.
        if (count($archiveFiles) !== count($provenanceFiles)) {
            $missing = array_diff(array_keys($provenanceFiles), array_keys($archiveFiles));
            $extra = array_diff(array_keys($archiveFiles), array_keys($provenanceFiles));
            throw new ProvenanceException(
                'Artifact file set does not match the commit tree (missing: ' . count($missing) . ', extra: ' . count($extra) . ').'
            );
        }
        $unverified = array_diff(array_keys($provenanceFiles), array_keys($verifiedBlobs));
        if ($unverified !== []) {
            throw new ProvenanceException('Commit tree files were not verified against the artifact: ' . count($unverified) . ' file(s).');
        }

        // Structural requirements and absence of secrets/uploads.
        foreach (self::REQUIRED_FILES as $required) {
            if (!is_file($releaseDir . '/' . $required)) {
                throw new VerificationException('Artifact is missing required file: ' . $required);
            }
        }
        // The release layout keeps the real config outside every release
        // (shared/config.local.php). An older application tree would not read
        // it and would silently fall back to config.example.php, so refuse it.
        $configSource = (string) @file_get_contents($releaseDir . '/src/config.php');
        if (strpos($configSource, 'GISOO_SHARED_CONFIG') === false) {
            throw new VerificationException('Artifact application does not support the release layout config (missing GISOO_SHARED_CONFIG in src/config.php).');
        }
        if (is_dir($releaseDir . '/public/uploads')) {
            throw new VerificationException('Artifact must not contain public/uploads contents.');
        }
        if (is_file($releaseDir . '/config/config.local.php')) {
            throw new VerificationException('Artifact must not contain config.local.php.');
        }

        $symlinks = [];
        $files = Util::listFiles($releaseDir, $symlinks);
        if ($symlinks !== []) {
            throw new VerificationException('Release tree contains symlinks.');
        }
        $manifestFiles = [];
        foreach ($files as $relative) {
            if ($relative === 'release.json') {
                continue;
            }
            $path = $releaseDir . '/' . $relative;
            $hash = @hash_file('sha256', $path);
            $size = @filesize($path);
            if ($hash === false || $size === false) {
                throw new ReleaseException('Cannot hash release file: ' . $relative);
            }
            $manifestFiles[$relative] = ['sha256' => $hash, 'size' => (int) $size];
        }
        ksort($manifestFiles, SORT_STRING);

        // Release schema declarations: the schema.sql shipped in this release
        // must parse into CREATE TABLE declarations (it is the source of the
        // schema requirements health enforces), and an optional contract file
        // must be valid and consistent with it. A malformed or inconsistent
        // declaration is rejected at build time and never reaches a host. The
        // contract digest is recorded in the manifest and checked again before
        // every activation (SchemaContract::loadFromRelease).
        $releaseSchema = SchemaContract::parseSchemaSql((string) @file_get_contents($releaseDir . '/' . SchemaContract::SCHEMA_PATH));
        if (!$releaseSchema['ok']) {
            throw new VerificationException(
                'Release database/schema.sql cannot be parsed into schema requirements: ' . (string) $releaseSchema['error'] . '.'
            );
        }
        $contract = SchemaContract::loadFromRelease($releaseDir);
        if ($contract['status'] === 'invalid') {
            throw new VerificationException(
                'Release schema contract is invalid: ' . (string) $contract['error'] . '.'
            );
        }
        $schemaContractRecord = null;
        if ($contract['status'] === 'present' && is_array($contract['contract'])) {
            $consistency = SchemaContract::compareWithSchema($releaseSchema['tables'], $contract['contract']);
            if (!$consistency['ok']) {
                throw new VerificationException(
                    'Release schema contract does not match database/schema.sql: '
                    . implode('; ', $consistency['problems']) . '.'
                );
            }
            $schemaContractRecord = [
                'path' => SchemaContract::RELEASE_PATH,
                'sha256' => (string) $contract['contract']['sha256'],
            ];
        }

        $treeHash = self::treeHash($manifestFiles);
        $manifest = [
            'format' => 2,
            'sha' => $sha,
            'prepared_at' => Util::now(),
            'tree_hash' => $treeHash,
            'file_count' => count($manifestFiles),
            'provenance' => $provenance,
            'schema_contract' => $schemaContractRecord,
            'files' => $manifestFiles,
        ];
        Util::writeFileAtomic($releaseDir . '/release.json', Util::jsonPretty($manifest), 0644);

        return $manifest;
    }

    /**
     * Re-verify an installed release directory against its manifest.
     *
     * @return array<string, mixed> manifest
     */
    public static function verifyRelease(string $releaseDir, string $expectedSha): array
    {
        if (!Util::isValidSha($expectedSha)) {
            throw new VerificationException('Invalid expected SHA.');
        }
        $manifestPath = $releaseDir . '/release.json';
        if (!is_file($manifestPath)) {
            throw new VerificationException('Release manifest is missing: ' . $expectedSha);
        }
        $manifest = Util::readJsonFile($manifestPath);
        if (($manifest['format'] ?? null) !== 2 || ($manifest['sha'] ?? null) !== $expectedSha) {
            throw new VerificationException('Release manifest does not match SHA: ' . $expectedSha);
        }
        $provenance = $manifest['provenance'] ?? null;
        if (!is_array($provenance)
            || ($provenance['source'] ?? null) !== self::PROVENANCE_SOURCE_GITHUB
            || ($provenance['commit_sha'] ?? null) !== $expectedSha
            || !Util::isValidSha((string) ($provenance['tree_sha'] ?? ''))
            || !Util::isValidSha256((string) ($provenance['archive_sha256'] ?? ''))
            || !is_string($provenance['verified_at'] ?? null)
        ) {
            throw new VerificationException('Release provenance record is missing or invalid: ' . $expectedSha);
        }
        if (isset($provenance['api_base']) && !is_string($provenance['api_base'])) {
            throw new VerificationException('Release provenance record has an invalid api_base: ' . $expectedSha);
        }
        if (!is_array($manifest['files'] ?? null) || !is_string($manifest['tree_hash'] ?? null)) {
            throw new VerificationException('Release manifest is malformed.');
        }
        foreach (self::REQUIRED_FILES as $required) {
            if (!is_file($releaseDir . '/' . $required)) {
                throw new VerificationException('Release is missing required file: ' . $required);
            }
        }
        if (is_file($releaseDir . '/config/config.local.php')) {
            throw new VerificationException('Release contains forbidden config.local.php.');
        }
        $configSource = (string) @file_get_contents($releaseDir . '/src/config.php');
        if (strpos($configSource, 'GISOO_SHARED_CONFIG') === false) {
            throw new VerificationException('Release application does not support the release layout config.');
        }

        $symlinks = [];
        $actualFiles = Util::listFiles($releaseDir, $symlinks);
        if ($symlinks !== []) {
            throw new VerificationException('Release tree contains symlinks.');
        }
        $expectedFiles = [];
        foreach ($manifest['files'] as $relative => $meta) {
            if (!is_string($relative) || !is_array($meta) || !is_string($meta['sha256'] ?? null)) {
                throw new VerificationException('Release manifest has an invalid entry.');
            }
            $expectedFiles[$relative] = $meta;
        }
        $actualWithoutManifest = array_values(array_filter(
            $actualFiles,
            static fn (string $f): bool => $f !== 'release.json'
        ));
        if ($actualWithoutManifest !== array_keys($expectedFiles)) {
            $missing = array_diff(array_keys($expectedFiles), $actualWithoutManifest);
            $extra = array_diff($actualWithoutManifest, array_keys($expectedFiles));
            throw new VerificationException(
                'Release file set does not match manifest (missing: ' . count($missing) . ', extra: ' . count($extra) . ').'
            );
        }
        ksort($expectedFiles, SORT_STRING);
        foreach ($expectedFiles as $relative => $meta) {
            $path = $releaseDir . '/' . $relative;
            $hash = @hash_file('sha256', $path);
            $size = @filesize($path);
            if ($hash === false || !hash_equals((string) $meta['sha256'], $hash)) {
                throw new VerificationException('Release file hash mismatch: ' . $relative);
            }
            if ($size === false || (int) $size !== (int) ($meta['size'] ?? -1)) {
                throw new VerificationException('Release file size mismatch: ' . $relative);
            }
        }
        if (!hash_equals((string) $manifest['tree_hash'], self::treeHash($expectedFiles))) {
            throw new VerificationException('Release tree hash mismatch.');
        }
        if (array_key_exists('schema_contract', $manifest) && $manifest['schema_contract'] !== null) {
            $record = $manifest['schema_contract'];
            if (!is_array($record)
                || ($record['path'] ?? null) !== SchemaContract::RELEASE_PATH
                || !Util::isValidSha256((string) ($record['sha256'] ?? ''))) {
                throw new VerificationException('Release schema contract record is invalid.');
            }
            $entry = $expectedFiles[SchemaContract::RELEASE_PATH] ?? null;
            if (!is_array($entry) || !is_string($entry['sha256'] ?? null)
                || !hash_equals(strtolower((string) $record['sha256']), strtolower($entry['sha256']))) {
                throw new VerificationException('Release schema contract digest does not match the installed file.');
            }
        }
        return $manifest;
    }

    /** @param array<string, array{sha256: string, size: int}> $files */
    public static function treeHash(array $files): string
    {
        ksort($files, SORT_STRING);
        $lines = '';
        foreach ($files as $relative => $meta) {
            $lines .= $relative . "\0" . $meta['sha256'] . "\0" . (int) $meta['size'] . "\n";
        }
        return hash('sha256', $lines);
    }

    private static function validateEntryName(string $name): string
    {
        if ($name === '' || strpos($name, "\0") !== false || strpos($name, '\\') !== false) {
            throw new VerificationException('Artifact contains an unsafe entry name.');
        }
        if ($name[0] === '/') {
            throw new VerificationException('Artifact contains an absolute path entry.');
        }
        $trimmed = substr($name, -1) === '/' ? substr($name, 0, -1) : $name;
        if ($trimmed === '') {
            throw new VerificationException('Artifact contains an empty entry name.');
        }
        foreach (explode('/', $trimmed) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new VerificationException('Artifact contains an unsafe path: ' . $name);
            }
        }
        return $trimmed;
    }

    private static function assertEntryAllowed(string $relative, string $original): void
    {
        $segments = explode('/', $relative);
        $base = $segments[count($segments) - 1];

        foreach ($segments as $segment) {
            if ($segment === '.git' || $segment === '.svn' || $segment === '.hg') {
                throw new VerificationException('Artifact must not contain VCS metadata: ' . $original);
            }
        }
        if ($base === 'config.local.php') {
            throw new VerificationException('Artifact must not contain config.local.php: ' . $original);
        }
        if ($base === '.env' || (str_starts_with($base, '.env.') && $base !== '.env.example')) {
            throw new VerificationException('Artifact must not contain environment files: ' . $original);
        }
        if (str_ends_with(strtolower($base), '.log')) {
            throw new VerificationException('Artifact must not contain log files: ' . $original);
        }
        if (str_starts_with($relative, 'public/uploads/')) {
            if ($relative !== 'public/uploads/.htaccess' && $relative !== 'public/uploads/.gitkeep') {
                throw new VerificationException('Artifact must not contain uploads: ' . $original);
            }
        }
        if (str_starts_with($relative, 'storage/') || str_starts_with($relative, 'logs/')) {
            throw new VerificationException('Artifact must not contain runtime data: ' . $original);
        }
    }

    private static function assertPhpParses(string $path, string $code, string $relative): void
    {
        if (!function_exists('token_get_all')) {
            return;
        }
        try {
            token_get_all($code, TOKEN_PARSE);
        } catch (\ParseError $e) {
            throw new VerificationException('PHP syntax error in release artifact (' . $relative . ' line ' . $e->getLine() . ').');
        }
        if ($code !== @file_get_contents($path)) {
            throw new VerificationException('Release file changed while verifying: ' . $relative);
        }
    }
}
