<?php

/**
 * Test-only HTTP bridge: maps an incoming request to the test site's public_html
 * via CGI-style superglobals. Not part of the deployed application.
 */

declare(strict_types=1);

$docroot = getenv('TEST_DOCROOT');
if (!is_string($docroot) || $docroot === '') {
    http_response_code(500);
    echo "TEST_DOCROOT not set\n";
    return;
}

$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$path = parse_url($uri, PHP_URL_PATH);
if (!is_string($path) || $path === '') {
    $path = '/';
}

// Emulate Apache rewrite rules from the site's .htaccess:
// 1) dotfiles denied; 2) non-gate php denied; 3) existing static files served
// by the gate's own static handler rules (index.php receives them).
$_SERVER['DOCUMENT_ROOT'] = $docroot;
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';
$_SERVER['SERVER_PROTOCOL'] = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
$_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// A request for /index.php directly or any rewritten path both run the gate.
require $docroot . '/index.php';
