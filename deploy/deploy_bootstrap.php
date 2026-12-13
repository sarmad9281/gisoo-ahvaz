<?php
$dir = __DIR__;
$target = $dir . '/deploy_pull.php';
$url = 'https://raw.githubusercontent.com/sarmad9281/gisoo-ahvaz/main/deploy/deploy_pull.php';
$code = false;

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    if ($ch !== false) {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_FAILONERROR, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'gisoo-deploy/1.0');
        $res = curl_exec($ch);
        curl_close($ch);
        if (is_string($res) && trim($res) !== '') {
            $code = $res;
        }
    }
}

if ($code === false) {
    $ctx = stream_context_create([
        'http' => ['timeout' => 60, 'follow_location' => 1, 'header' => "User-Agent: gisoo-deploy/1.0\r\n"],
        'https' => ['timeout' => 60, 'follow_location' => 1, 'header' => "User-Agent: gisoo-deploy/1.0\r\n"],
    ]);
    $res = @file_get_contents($url, false, $ctx);
    if (is_string($res) && trim($res) !== '') {
        $code = $res;
    }
}

if (!is_string($code) || trim($code) === '') {
    fwrite(STDERR, "deploy bootstrap: download failed\n");
    exit(1);
}

file_put_contents($target, $code);
require $target;
