<?php

declare(strict_types=1);

namespace GisooRelease;

/**
 * Talks to the real web server that serves this domain, from the CLI tool.
 *
 * The release flow must not assume anything about how Apache/LiteSpeed
 * evaluates .htaccess: `init` proves the barrier by sending real HTTP requests
 * through the host web server (dynamic route, an existing static file, a
 * direct PHP path, child-directory rules). This class resolves which base URL
 * to use and performs those requests.
 *
 * Endpoint selection:
 *   1. --web-url=... (CLI option) — authoritative, no fallback.
 *   2. GISOO_WEB_URL environment variable — authoritative, no fallback.
 *   3. http://127.0.0.1 with the Host header of the domain name
 *      (domain directory basename), then https://<domain>, then http://<domain>.
 *
 * If no candidate answers at all, every probe fails and `init` stops: without
 * a real web-server proof the barrier is never considered established.
 */
final class WebProbe
{
    private Layout $layout;

    /** @var array<int, array{base: string, host: ?string}> */
    private array $candidates;

    /** @var array{base: string, host: ?string}|null */
    private ?array $endpoint = null;

    private bool $resolved = false;

    /** @var array<int, string> */
    private array $resolutionErrors = [];

    private bool $explicit;

    public function __construct(Layout $layout, ?string $optionUrl = null)
    {
        $this->layout = $layout;
        $explicit = null;
        if (is_string($optionUrl) && trim($optionUrl) !== '') {
            $explicit = trim($optionUrl);
        } else {
            $env = getenv('GISOO_WEB_URL');
            if (is_string($env) && trim($env) !== '') {
                $explicit = trim($env);
            }
        }
        $this->explicit = $explicit !== null;
        if ($explicit !== null) {
            $normalized = rtrim($explicit, '/');
            if (preg_match('#\Ahttps?://[^\s/]+#i', $normalized) !== 1) {
                throw new UsageException('Web URL must start with http:// or https:// (got: ' . $explicit . ')');
            }
            $this->candidates = [['base' => $normalized, 'host' => null]];
        } else {
            $this->candidates = self::defaultCandidates($layout);
        }
    }

    /** @return array<int, array{base: string, host: ?string}> */
    public static function defaultCandidates(Layout $layout): array
    {
        $domain = basename($layout->root());
        if (preg_match('/\A[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/i', $domain) !== 1) {
            return [];
        }
        return [
            ['base' => 'http://127.0.0.1', 'host' => $domain],
            ['base' => 'https://' . $domain, 'host' => null],
            ['base' => 'http://' . $domain, 'host' => null],
        ];
    }

    public function isExplicit(): bool
    {
        return $this->explicit;
    }

    /** @return array<int, array{base: string, host: ?string}> */
    public function candidates(): array
    {
        return $this->candidates;
    }

    public function describe(): string
    {
        if ($this->endpoint !== null) {
            return $this->endpoint['base'] . ($this->endpoint['host'] !== null ? ' (Host: ' . $this->endpoint['host'] . ')' : '');
        }
        if ($this->candidates === []) {
            return 'no candidate URL (pass --web-url=http://... or set GISOO_WEB_URL)';
        }
        return implode(', ', array_map(static function (array $c): string {
            return $c['base'] . ($c['host'] !== null ? ' (Host: ' . $c['host'] . ')' : '');
        }, $this->candidates));
    }

    /**
     * Perform one real HTTP GET against the web server of this domain.
     *
     * @return array{ok: bool, status: int, body: string, error: string, url: string, headers: array<string, string>}
     */
    public function get(string $path, int $timeout = 20): array
    {
        if (!$this->resolved) {
            $this->resolved = true;
            foreach ($this->candidates as $candidate) {
                $res = self::fetch($candidate['base'], $candidate['host'], '/', $timeout);
                if ($res['status'] > 0) {
                    $this->endpoint = $candidate;
                    break;
                }
                $this->resolutionErrors[] = $candidate['base']
                    . ($candidate['host'] !== null ? ' (Host: ' . $candidate['host'] . ')' : '')
                    . ': ' . $res['error'];
            }
        }
        if ($this->endpoint === null) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $this->unreachableReason(), 'url' => '', 'headers' => []];
        }
        $res = self::fetch($this->endpoint['base'], $this->endpoint['host'], $path, $timeout);
        return [
            'ok' => $res['status'] > 0,
            'status' => $res['status'],
            'body' => $res['body'],
            'error' => $res['error'],
            'url' => $this->endpoint['base'] . $path,
            'headers' => $res['headers'],
        ];
    }

    /**
     * The X-Gisoo-Instance value carried by a probe response, or null when the
     * response did not come from the release gate of a node.
     *
     * @param array{headers?: array<string, string>} $response
     */
    public static function instanceOf(array $response): ?string
    {
        $headers = $response['headers'] ?? [];
        if (!is_array($headers)) {
            return null;
        }
        $value = $headers['x-gisoo-instance'] ?? null;
        if (!is_string($value) || preg_match('/\A[0-9a-f]{32}\z/', $value) !== 1) {
            return null;
        }
        return $value;
    }

    private function unreachableReason(): string
    {
        if ($this->candidates === []) {
            return 'no web URL to probe (pass --web-url=http://<host> or set GISOO_WEB_URL)';
        }
        return 'no web server endpoint answered: ' . implode('; ', $this->resolutionErrors);
    }

    /**
     * @return array{status: int, body: string, error: string, headers: array<string, string>}
     */
    private static function fetch(string $base, ?string $host, string $path, int $timeout): array
    {
        $headers = [];
        if ($host !== null) {
            $headers[] = 'Host: ' . $host;
        }
        $headers[] = 'Cache-Control: no-cache';
        $res = Http::get($base . $path, $headers, $timeout);
        $status = (int) $res['status'];
        $error = (string) $res['error'];
        if ($status === 0 && $error === '') {
            $error = 'no HTTP response';
        }
        $responseHeaders = [];
        foreach ((array) ($res['headers'] ?? []) as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $responseHeaders[strtolower($name)] = $value;
            }
        }
        return ['status' => $status, 'body' => (string) $res['body'], 'error' => $error, 'headers' => $responseHeaders];
    }
}
