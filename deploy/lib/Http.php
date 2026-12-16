<?php

declare(strict_types=1);

namespace GisooRelease;

/**
 * Minimal HTTP client used for artifact provenance (GitHub API) requests and
 * download helpers.
 *
 * Credentials are read from the environment only (GISOO_GITHUB_TOKEN) and are
 * never written to logs, state or error messages.
 */
final class Http
{
    public static function apiBase(): string
    {
        $override = getenv('GISOO_RELEASE_API_BASE');
        if (is_string($override) && $override !== '' && preg_match('#\Ahttps?://#i', $override) === 1) {
            $trimmed = rtrim($override, '/');
            if (PHP_SAPI === 'cli') {
                return $trimmed;
            }
            // Overriding the trusted provenance API is only supported from the
            // CLI tool, never from a web request.
        }
        return 'https://api.github.com';
    }

    /** @return array<int, string> */
    public static function apiHeaders(string $accept = 'application/vnd.github+json'): array
    {
        $headers = [
            'Accept: ' . $accept,
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        $token = getenv('GISOO_GITHUB_TOKEN');
        if (is_string($token) && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        return $headers;
    }

    /**
     * @param array<int, string> $headers raw "Name: value" header lines
     * @return array{status: int, body: string, error: string, headers: array<string, string>}
     *         headers are lower-cased names => last value (for binding proofs).
     */
    public static function get(string $url, array $headers = [], int $timeout = 30): array
    {
        $headers[] = 'User-Agent: gisoo-release/2.0';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                $captured = [];
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
                curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                curl_setopt($ch, CURLOPT_FAILONERROR, false);
                curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($handle, string $line) use (&$captured): int {
                    $trimmed = trim($line);
                    if ($trimmed !== '' && strpos($trimmed, ':') !== false && stripos($trimmed, 'HTTP/') !== 0) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $captured[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                });
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);
                if ($body === false) {
                    return ['status' => 0, 'body' => '', 'error' => Util::sanitizeError($err !== '' ? $err : 'request failed'), 'headers' => $captured];
                }
                return ['status' => $code, 'body' => (string) $body, 'error' => '', 'headers' => $captured];
            }
        }

        if (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => $timeout,
                    'follow_location' => 1,
                    'max_redirects' => 3,
                    'ignore_errors' => true,
                    'header' => implode("\r\n", $headers) . "\r\n",
                ],
                'https' => [
                    'timeout' => $timeout,
                    'follow_location' => 1,
                    'max_redirects' => 3,
                    'ignore_errors' => true,
                    'header' => implode("\r\n", $headers) . "\r\n",
                ],
            ]);
            $body = @file_get_contents($url, false, $ctx);
            $rawHeaders = $http_response_header ?? [];
            $statusLine = $rawHeaders[0] ?? '';
            $code = preg_match('#HTTP/\S+\s+(\d{3})#', (string) $statusLine, $m) === 1 ? (int) $m[1] : 0;
            $captured = [];
            foreach ($rawHeaders as $line) {
                $trimmed = trim((string) $line);
                if ($trimmed !== '' && strpos($trimmed, ':') !== false && stripos($trimmed, 'HTTP/') !== 0) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $captured[strtolower(trim($name))] = trim($value);
                }
            }
            if (!is_string($body)) {
                return ['status' => $code, 'body' => '', 'error' => 'request failed', 'headers' => $captured];
            }
            return ['status' => $code, 'body' => $body, 'error' => '', 'headers' => $captured];
        }

        return ['status' => 0, 'body' => '', 'error' => 'no HTTP client available (need curl or allow_url_fopen)', 'headers' => []];
    }
}
