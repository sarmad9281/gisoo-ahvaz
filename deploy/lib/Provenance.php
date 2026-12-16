<?php

declare(strict_types=1);

namespace GisooRelease;

use ZipArchive;

/**
 * Proves that an artifact archive really contains the commit tree of the
 * requested commit SHA, using an independent source (the GitHub Git Data API
 * by default) instead of trusting the archive name or a manifest generated
 * from the same archive.
 *
 * What is checked:
 *  1. The provenance API reports commit <sha> with a tree <tree_sha>.
 *  2. The recursive tree listing for <tree_sha> is complete (not truncated)
 *     and every nested tree object rebuilt from the listing hashes to the
 *     declared tree SHA (root = commit.tree.sha).
 *  3. Every file entry in the archive hashes (git blob SHA-1) to the blob SHA
 *     declared by the commit tree, at the same path; the archive contains no
 *     extra files and no files from the commit tree are missing.
 *
 * The archive root folder name is validated too, but only as a shape check —
 * it is not used as evidence of provenance.
 */
final class Provenance
{
    public const MAX_FILES = 20000;
    public const MAX_BYTES = 268435456; // 256 MiB

    /**
     * @return array{commit_sha: string, tree_sha: string, source: string, verified_at: string, archive_sha256: string, archive_bytes: int, files: array<string, string>}
     */
    public static function verifyArchive(string $zipPath, string $sha): array
    {
        if (!Util::isValidSha($sha)) {
            throw new ProvenanceException('Invalid SHA for provenance verification.');
        }
        if (!is_file($zipPath)) {
            throw new ProvenanceException('Artifact file not found.');
        }
        if (!class_exists('ZipArchive')) {
            throw new ReleaseException('ZipArchive is not available on this PHP.');
        }

        $source = Http::apiBase();
        $slug = Artifact::repoSlug();

        // 1) Commit object from the provenance source.
        $commit = self::apiJson($source . '/repos/' . $slug . '/git/commits/' . $sha, 'commit ' . $sha);
        if (($commit['sha'] ?? null) !== $sha) {
            throw new ProvenanceException('Provenance source returned a different commit SHA.');
        }
        $tree = $commit['tree'] ?? null;
        $treeSha = is_array($tree) && is_string($tree['sha'] ?? null) ? strtolower($tree['sha']) : '';
        if (!Util::isValidSha($treeSha)) {
            throw new ProvenanceException('Provenance source returned an invalid tree SHA for commit ' . $sha . '.');
        }

        // 2) Recursive tree listing and tree-object integrity.
        $listing = self::apiJson($source . '/repos/' . $slug . '/git/trees/' . $treeSha . '?recursive=1', 'tree ' . $treeSha);
        if (($listing['truncated'] ?? false) !== false) {
            throw new ProvenanceException('Provenance tree listing is truncated; cannot verify the full commit tree.');
        }
        if (strtolower((string) ($listing['sha'] ?? '')) !== $treeSha) {
            throw new ProvenanceException('Provenance tree listing does not match the commit tree SHA.');
        }
        $entries = $listing['tree'] ?? null;
        if (!is_array($entries) || $entries === []) {
            throw new ProvenanceException('Provenance tree listing is empty or malformed.');
        }

        $blobs = [];
        $trees = []; // dir => declared sha
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new ProvenanceException('Provenance tree listing has a malformed entry.');
            }
            $path = $entry['path'] ?? null;
            $type = $entry['type'] ?? null;
            $mode = (string) ($entry['mode'] ?? '');
            $entrySha = strtolower((string) ($entry['sha'] ?? ''));
            if (!is_string($path) || $path === '' || str_starts_with($path, '/')
                || preg_match('#(^|/)\.\.?(/|$)#', $path) === 1
                || str_contains($path, "\0") || str_contains($path, '\\') || !Util::isValidSha($entrySha)) {
                throw new ProvenanceException('Provenance tree listing contains an unsafe or malformed entry.');
            }
            if ($type === 'tree') {
                $trees[$path] = $entrySha;
                continue;
            }
            if ($type !== 'blob') {
                // Submodules (type "commit") cannot be represented by a plain
                // archive and are refused rather than half-verified.
                throw new ProvenanceException('Commit tree contains unsupported entries (submodules are not deployable): ' . $path);
            }
            if ($mode === '120000') {
                throw new ProvenanceException('Commit tree contains a symlink, which is not supported for releases: ' . $path);
            }
            if ($mode !== '100644' && $mode !== '100755') {
                throw new ProvenanceException('Commit tree contains an unsupported file mode (' . $mode . '): ' . $path);
            }
            if (isset($blobs[$path])) {
                throw new ProvenanceException('Provenance tree listing contains a duplicate path: ' . $path);
            }
            $blobs[$path] = $entrySha;
        }
        if (count($blobs) > self::MAX_FILES) {
            throw new ProvenanceException('Commit tree contains too many files.');
        }

        // Rebuild every tree object (root and nested) and compare with the
        // declared SHAs, so a tampered/inconsistent listing is detected.
        self::verifyTreeObjects($entries, $treeSha);

        // 3) Compare the archive against the commit tree, file by file.
        $zip = new ZipArchive();
        $open = $zip->open($zipPath, ZipArchive::CHECKCONS);
        if ($open !== true) {
            throw new ProvenanceException('Artifact is not a valid zip archive (code ' . (int) $open . ').');
        }
        $prefix = Artifact::archivePrefix($sha);
        $seen = [];
        $totalBytes = 0;
        try {
            $numFiles = (int) $zip->numFiles;
            if ($numFiles <= 0) {
                throw new ProvenanceException('Artifact archive is empty.');
            }
            if ($numFiles > self::MAX_FILES + 2000) {
                throw new ProvenanceException('Artifact contains too many entries.');
            }
            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat) || !is_string($stat['name'] ?? null)) {
                    throw new ProvenanceException('Artifact contains an unreadable entry.');
                }
                $name = $stat['name'];
                if (str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')) {
                    throw new ProvenanceException('Artifact contains an unsafe entry name.');
                }
                if ($name === $prefix || $name === rtrim($prefix, '/')) {
                    continue;
                }
                if (!str_starts_with($name, $prefix)) {
                    throw new ProvenanceException('Artifact root does not match the expected repository prefix.');
                }
                $relative = substr($name, strlen($prefix));
                if ($relative === '') {
                    continue;
                }
                if (str_ends_with($name, '/')) {
                    continue; // directory entry
                }
                if (preg_match('#(^|/)\.\.?(/|$)#', $relative) === 1) {
                    throw new ProvenanceException('Artifact contains an unsafe path: ' . $name);
                }
                if (isset($seen[$relative])) {
                    throw new ProvenanceException('Artifact contains a duplicate entry: ' . $relative);
                }
                $size = (int) ($stat['size'] ?? -1);
                if ($size < 0) {
                    throw new ProvenanceException('Artifact entry has an invalid size: ' . $relative);
                }
                $totalBytes += $size;
                if ($totalBytes > self::MAX_BYTES) {
                    throw new ProvenanceException('Artifact expands beyond the allowed size limit.');
                }
                if (!isset($blobs[$relative])) {
                    throw new ProvenanceException('Artifact contains a file that is not part of the commit tree: ' . $relative);
                }
                $data = $zip->getFromIndex($i);
                if (!is_string($data)) {
                    throw new ProvenanceException('Cannot read artifact entry: ' . $relative);
                }
                if (strlen($data) !== $size) {
                    throw new ProvenanceException('Artifact entry size mismatch: ' . $relative);
                }
                $blobSha = self::gitBlobSha($data);
                if (!hash_equals($blobs[$relative], $blobSha)) {
                    throw new ProvenanceException('Artifact content does not match the commit tree: ' . $relative);
                }
                $seen[$relative] = true;
            }
        } finally {
            $zip->close();
        }

        if (count($seen) !== count($blobs)) {
            $missing = array_diff(array_keys($blobs), array_keys($seen));
            throw new ProvenanceException('Artifact is missing files from the commit tree (' . count($missing) . ' missing).');
        }

        $archiveSha = @hash_file('sha256', $zipPath);
        if (!is_string($archiveSha)) {
            throw new ReleaseException('Cannot hash artifact file.');
        }

        return [
            'commit_sha' => $sha,
            'tree_sha' => $treeSha,
            'source' => Artifact::PROVENANCE_SOURCE_GITHUB,
            'api_base' => $source,
            'verified_at' => Util::now(),
            'archive_sha256' => $archiveSha,
            'archive_bytes' => (int) filesize($zipPath),
            'files' => $blobs,
        ];
    }

    public static function gitBlobSha(string $data): string
    {
        return sha1('blob ' . strlen($data) . "\0" . $data);
    }

    /** @return array<string, mixed> */
    private static function apiJson(string $url, string $what): array
    {
        $response = Http::get($url, Http::apiHeaders());
        if ($response['status'] !== 200) {
            $message = 'Provenance source could not confirm the ' . $what;
            if ($response['status'] === 404) {
                $message .= ' (not found)';
            } elseif ($response['status'] === 403 || $response['status'] === 429) {
                $message .= ' (rate limited or forbidden; set GISOO_GITHUB_TOKEN if needed)';
            } elseif ($response['status'] === 0) {
                $message .= ' (network error: ' . $response['error'] . ')';
            } else {
                $message .= ' (HTTP ' . $response['status'] . ')';
            }
            throw new ProvenanceException($message . '.');
        }
        try {
            $decoded = json_decode($response['body'], true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ProvenanceException('Provenance source returned invalid JSON for ' . $what . '.');
        }
        if (!is_array($decoded)) {
            throw new ProvenanceException('Provenance source returned an unexpected payload for ' . $what . '.');
        }
        return $decoded;
    }

    /**
     * Rebuild git tree objects from the flattened recursive listing and verify
     * every declared tree SHA.
     *
     * @param array<int, mixed> $entries
     */
    private static function verifyTreeObjects(array $entries, string $rootTreeSha): void
    {
        $children = ['' => []];
        $declared = ['' => $rootTreeSha];
        foreach ($entries as $entry) {
            $path = (string) $entry['path'];
            $type = (string) $entry['type'];
            $pos = strrpos($path, '/');
            $parent = $pos === false ? '' : substr($path, 0, $pos);
            $name = $pos === false ? $path : substr($path, $pos + 1);
            if (!isset($children[$parent])) {
                $children[$parent] = [];
            }
            $children[$parent][] = [
                'name' => $name,
                'type' => $type,
                'mode' => (string) $entry['mode'],
                'sha' => strtolower((string) $entry['sha']),
            ];
            if ($type === 'tree') {
                $declared[$path] = strtolower((string) $entry['sha']);
                if (!isset($children[$path])) {
                    $children[$path] = [];
                }
            }
        }
        $dirs = array_keys($children);
        foreach ($dirs as $dir) {
            $list = $children[$dir];
            usort($list, static function (array $a, array $b): int {
                $ka = $a['name'] . ($a['type'] === 'tree' ? '/' : '');
                $kb = $b['name'] . ($b['type'] === 'tree' ? '/' : '');
                return strcmp($ka, $kb);
            });
            $content = '';
            foreach ($list as $child) {
                $mode = $child['type'] === 'tree' ? '40000' : $child['mode'];
                $content .= $mode . ' ' . $child['name'] . "\0" . hex2bin($child['sha']);
            }
            $computed = sha1('tree ' . strlen($content) . "\0" . $content);
            if (!isset($declared[$dir]) || !hash_equals($declared[$dir], $computed)) {
                throw new ProvenanceException('Provenance tree listing is internally inconsistent (tree object hash mismatch).');
            }
        }
    }
}
