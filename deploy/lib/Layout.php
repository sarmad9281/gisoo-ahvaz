<?php

declare(strict_types=1);

namespace GisooRelease;

final class Layout
{
    public const DEFAULT_ROOT = '/home/gisooahv/domains/gisooahvaz.ir';

    private string $root;

    public function __construct(string $root)
    {
        $trimmed = rtrim(trim($root), '/');
        if ($trimmed === '' || $trimmed[0] !== '/') {
            throw new UsageException('Root directory must be an absolute path: ' . $root);
        }
        $real = realpath($trimmed);
        if ($real === false || !is_dir($real)) {
            throw new ReleaseException('Domain root directory does not exist: ' . $trimmed);
        }
        $this->root = rtrim($real, '/');
    }

    public static function fromOptions(array $opts): self
    {
        $root = $opts['root'] ?? null;
        if (!is_string($root) || $root === '') {
            $envRoot = getenv('GISOO_ROOT');
            if (!is_string($envRoot) || $envRoot === '') {
                $envRoot = getenv('GISOO_DOMAIN_DIR');
            }
            $root = is_string($envRoot) && $envRoot !== '' ? $envRoot : self::DEFAULT_ROOT;
        }
        return new self($root);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function publicHtml(): string
    {
        return $this->root . '/public_html';
    }

    public function gateFile(): string
    {
        return $this->publicHtml() . '/index.php';
    }

    public function publicHtaccess(): string
    {
        return $this->publicHtml() . '/.htaccess';
    }

    public function releasesDir(): string
    {
        return $this->root . '/releases';
    }

    public function release(string $sha): string
    {
        if (!Util::isValidSha($sha)) {
            throw new ReleaseException('Invalid release SHA: ' . $sha);
        }
        return $this->releasesDir() . '/' . $sha;
    }

    public function sharedDir(): string
    {
        return $this->root . '/shared';
    }

    public function sharedConfig(): string
    {
        return $this->sharedDir() . '/config.local.php';
    }

    public function sharedUploads(): string
    {
        return $this->sharedDir() . '/uploads';
    }

    public function stateDir(): string
    {
        return $this->root . '/state';
    }

    public function stateFile(): string
    {
        return $this->stateDir() . '/state.json';
    }

    public function lockFile(): string
    {
        return $this->stateDir() . '/deploy.lock';
    }

    public function stagingDir(): string
    {
        return $this->root . '/staging';
    }

    public function backupDir(): string
    {
        return $this->root . '/backup';
    }

    /** Legacy layout locations written by the old in-place deploy script. */
    public function legacyAppDir(): string
    {
        return $this->root . '/app';
    }

    public function legacyConfig(): string
    {
        return $this->legacyAppDir() . '/config/config.local.php';
    }

    public function legacyUploads(): string
    {
        return $this->publicHtml() . '/uploads';
    }

    public function legacyPublicHtmlPresent(): bool
    {
        if (!is_dir($this->publicHtml())) {
            return false;
        }
        if (is_dir($this->legacyAppDir())) {
            return true;
        }
        $gate = @file_get_contents($this->gateFile());
        if (!is_string($gate) || strpos($gate, 'GISOO_RELEASE_GATE') === false) {
            $items = @scandir($this->publicHtml());
            if (is_array($items)) {
                foreach ($items as $item) {
                    if ($item !== '.' && $item !== '..') {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    public function gateInstalled(): bool
    {
        $gate = @file_get_contents($this->gateFile());
        return is_string($gate) && strpos($gate, 'GISOO_RELEASE_GATE') !== false;
    }

    public function gateHtaccessInstalled(): bool
    {
        $htaccess = @file_get_contents($this->publicHtaccess());
        return is_string($htaccess) && strpos($htaccess, 'GISOO_RELEASE_GATE_HTACCESS') !== false;
    }

    public function initialized(): bool
    {
        return is_file($this->stateFile()) && $this->gateInstalled();
    }
}
