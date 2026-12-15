<?php

declare(strict_types=1);

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if ($path === '/__phase4a/ambiguous-commit') {
    if (getenv('PHASE4A_TEST_HTTP') !== 'YES' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(404);
        exit;
    }

    require dirname(__DIR__, 2) . '/src/bootstrap.php';
    if (!empty($_SESSION['user_id'])) {
        http_response_code(409);
        exit;
    }
    $oldSessionId = session_id();
    $pdo = Database::connection();
    if ($pdo === null || !session_regenerate_id(true)) {
        http_response_code(503);
        exit;
    }
    $newSessionId = session_id();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'UPDATE `carts` SET `session_id` = :new_id
             WHERE `session_id` = :old_id AND `user_id` IS NULL'
        );
        $stmt->execute([':new_id' => $newSessionId, ':old_id' => $oldSessionId]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            http_response_code(409);
            exit;
        }
        // The UPDATE and COMMIT succeeded, while the simulated caller retains its
        // old lookup alias as though the COMMIT result had been ambiguous.
        $pdo->commit();
        $_SESSION['_guest_cart_session_id'] = $oldSessionId;
        header('Content-Type: application/json; charset=utf-8');
        session_write_close();
        echo '{"ok":true}';
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Phase 4A CI ambiguous-commit fixture failed (' . get_class($exception) . ').');
        http_response_code(500);
        exit;
    }
}

$publicRoot = realpath(dirname(__DIR__, 2) . '/public');
$requestedFile = $publicRoot === false ? false : realpath($publicRoot . $path);
if ($publicRoot !== false && $requestedFile !== false
    && str_starts_with($requestedFile, $publicRoot . DIRECTORY_SEPARATOR)
    && is_file($requestedFile)) {
    return false;
}

require dirname(__DIR__, 2) . '/public/index.php';
