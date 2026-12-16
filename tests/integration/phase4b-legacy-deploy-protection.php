<?php

declare(strict_types=1);

require_once __DIR__ . '/../../deploy/lib/LegacyUploadProtection.php';

use GisooRelease\LegacyUploadProtection;

$root = sys_get_temp_dir() . '/gisoo-legacy-protection-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700, true)) {
    throw new RuntimeException('Cannot create disposable fixture directory.');
}
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) throw new RuntimeException($message);
};
$expectFailure = static function (callable $action, string $message) use ($assert): void {
    try {
        $action();
    } catch (Throwable) {
        $assert(true, $message);
        return;
    }
    $assert(false, $message);
};

try {
    $source = __DIR__ . '/../../public/uploads/.htaccess';
    $uploads = $root . '/public_html/uploads';
    $configPath = $root . '/app/config/config.local.php';
    $imagePath = $uploads . '/products/test-image.jpg';
    mkdir(dirname($imagePath), 0755, true);
    mkdir(dirname($configPath), 0755, true);
    file_put_contents($configPath, "<?php return ['db' => ['name' => 'disposable-only']];\n");
    file_put_contents($imagePath, "fixture-image-bytes\0preserve\n");
    $configHash = hash_file('sha256', $configPath);
    $imageHash = hash_file('sha256', $imagePath);
    $snapshot = LegacyUploadProtection::snapshotUploads($uploads);
    $destination = $uploads . '/.htaccess';
    file_put_contents($destination, "old protection\n");

    LegacyUploadProtection::install($source, $destination);
    $expected = file_get_contents($source);
    $assert(is_string($expected) && file_get_contents($destination) === $expected, 'Successful protector install must be byte-identical.');
    $assert(str_contains((string) file_get_contents($destination), 'H=default-handler'), 'Installed policy must set default-handler for the allowlisted image.');
    $assert(hash_file('sha256', $imagePath) === $imageHash, 'Successful policy replacement must preserve the uploaded image.');
    $assert(hash_file('sha256', $configPath) === $configHash, 'Successful policy replacement must preserve private config.');

    $committedPolicy = file_get_contents($destination);
    $expectFailure(
        static function () use ($source, $destination): void {
            LegacyUploadProtection::install($source, $destination, static function (): void {
                throw new RuntimeException('Injected process interruption before atomic rename.');
            });
        },
        'Injected interruption during protector copy must fail, not report success.'
    );
    $assert(file_get_contents($destination) === $committedPolicy, 'Interrupted staged copy must leave the prior protector intact.');
    $assert((glob($uploads . '/.htaccess.tmp.*') ?: []) === [], 'Interrupted staged copy must clean temporary protector files.');
    $assert(hash_file('sha256', $imagePath) === $imageHash && hash_file('sha256', $configPath) === $configHash, 'Interrupted copy must preserve image and private config.');

    $invalidSource = $root . '/invalid.htaccess';
    file_put_contents($invalidSource, "<IfModule mod_rewrite.c>\nRewriteEngine On\n</IfModule>\n");
    $expectFailure(
        static fn () => LegacyUploadProtection::install($invalidSource, $destination),
        'Invalid/optional protector must be rejected.'
    );
    $assert(file_get_contents($destination) === $committedPolicy, 'Invalid protector must not replace the installed policy.');
    $assert(hash_file('sha256', $imagePath) === $imageHash && hash_file('sha256', $configPath) === $configHash, 'Invalid protector must preserve image and private config.');

    $blockedDirectory = $uploads . '/blocked';
    mkdir($blockedDirectory, 0755, true);
    mkdir($blockedDirectory . '/.htaccess');
    $expectFailure(
        static fn () => LegacyUploadProtection::install($source, $blockedDirectory . '/.htaccess'),
        'Destination permission/path failure must throw and never return successful status.'
    );
    $assert(hash_file('sha256', $imagePath) === $imageHash && hash_file('sha256', $configPath) === $configHash, 'Destination failure must preserve image and private config.');

    LegacyUploadProtection::assertUploadsPreserved($snapshot, $uploads);
    echo 'Phase 4B legacy deploy protection tests passed (' . $checks . " assertions; disposable filesystem only).\n";
} finally {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
