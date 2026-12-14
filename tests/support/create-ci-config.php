<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 2);
$config = require $basePath . '/config/config.example.php';
$config['app']['debug'] = false;
$config['db']['host'] = '127.0.0.1';
$config['db']['port'] = 3306;
$config['db']['name'] = 'gisoo_phase4a_http_ci';
$config['db']['user'] = 'root';
$config['db']['pass'] = (string) getenv('CI_MYSQL_PASSWORD');
$config['admin']['username'] = 'phase4a-ci-admin';
$adminPassword = bin2hex(random_bytes(32));
$config['admin']['password_hash'] = password_hash($adminPassword, PASSWORD_DEFAULT);

$localConfig = $basePath . '/config/config.local.php';
if (file_put_contents($localConfig, "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n") === false) {
    throw new RuntimeException('Could not write ephemeral CI configuration.');
}
$githubEnv = getenv('GITHUB_ENV');
if (!is_string($githubEnv) || $githubEnv === '') {
    throw new RuntimeException('CI environment export path is unavailable.');
}
$line = 'PHASE4A_ADMIN_USERNAME=' . $config['admin']['username'] . "\n"
    . 'PHASE4A_ADMIN_PASSWORD=' . $adminPassword . "\n";
if (file_put_contents($githubEnv, $line, FILE_APPEND | LOCK_EX) === false) {
    throw new RuntimeException('Could not export ephemeral CI credentials.');
}
