<?php

/**
 * Test-only router used with PHP's built-in server: forwards every request to
 * the test site's public_html/index.php (the release gate), mirroring the
 * .htaccess rewrite. Not part of the deployed application.
 */

declare(strict_types=1);

$docroot = getenv('TEST_DOCROOT');
if (!is_string($docroot) || $docroot === '') {
    http_response_code(500);
    header('Content-Type: text/plain');
    echo "TEST_DOCROOT not set\n";
    return true;
}

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (!is_string($path) || $path === '') {
    $path = '/';
}

// Mirror the production .htaccess denial rules (.well-known is the ACME
// exception and is served directly by the real web server, not by this shim).
if (preg_match('#(^|/)\.#', $path) === 1 && !str_starts_with($path, '/.well-known/')) {
    http_response_code(403);
    header('Content-Type: text/plain');
    echo "Forbidden\n";
    return true;
}
if (preg_match('#\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$#i', $path) === 1 && $path !== '/index.php') {
    http_response_code(403);
    header('Content-Type: text/plain');
    echo "Forbidden\n";
    return true;
}

$_SERVER['DOCUMENT_ROOT'] = $docroot;
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';
require $docroot . '/index.php';
return true;
