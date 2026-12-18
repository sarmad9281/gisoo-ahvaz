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
$config['owner']['username'] = 'phase4a-ci-owner';
$ownerPassword = bin2hex(random_bytes(32));
$config['owner']['password_hash'] = password_hash($ownerPassword, PASSWORD_DEFAULT);

$localConfig = $basePath . '/config/config.local.php';
if (file_put_contents($localConfig, "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n") === false) {
    throw new RuntimeException('Could not write ephemeral CI configuration.');
}
$githubEnv = getenv('GITHUB_ENV');
if (!is_string($githubEnv) || $githubEnv === '') {
    throw new RuntimeException('CI environment export path is unavailable.');
}
$customerMobile = '0912' . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
$customerPassword = bin2hex(random_bytes(20));
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $config['db']['host'], $config['db']['port'], $config['db']['name'], $config['db']['charset']),
    $config['db']['user'],
    $config['db']['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$insertCustomer = $pdo->prepare(
    "INSERT INTO `users` (`name`,`mobile`,`password_hash`,`role`,`is_active`)
     VALUES ('Phase 4A CI Customer',:mobile,:password_hash,'customer',1)"
);
$insertCustomer->execute([
    ':mobile' => $customerMobile,
    ':password_hash' => password_hash($customerPassword, PASSWORD_DEFAULT),
]);

// Isolated tracking fixtures for the synthetic customer in the disposable CI database.
$customerId = (int) $pdo->lastInsertId();
$order = $pdo->prepare("INSERT INTO orders (order_no,user_id,status,payment_status,recipient_name,recipient_mobile,province,city,address_line,total_toman) VALUES (?,?,?,?,?,?,?,?,?,?)");
$order->execute(['CI-TRACK-REVIEW', $customerId, 'awaiting_payment', 'pending', 'CI Customer', $customerMobile, 'خوزستان', 'اهواز', 'نشانی آزمون', 1000]);
$order->execute(['CI-TRACK-PROCESS', $customerId, 'processing', 'paid', 'CI Customer', $customerMobile, 'خوزستان', 'اهواز', 'نشانی آزمون', 2000]);

$line = 'PHASE4A_ADMIN_USERNAME=' . $config['admin']['username'] . "\n"
    . 'PHASE4A_ADMIN_PASSWORD=' . $adminPassword . "\n"
    . 'PHASE4A_OWNER_USERNAME=' . $config['owner']['username'] . "\n"
    . 'PHASE4A_OWNER_PASSWORD=' . $ownerPassword . "\n"
    . 'PHASE4A_CUSTOMER_MOBILE=' . $customerMobile . "\n"
    . 'PHASE4A_CUSTOMER_PASSWORD=' . $customerPassword . "\n";
if (file_put_contents($githubEnv, $line, FILE_APPEND | LOCK_EX) === false) {
    throw new RuntimeException('Could not export ephemeral CI credentials.');
}
