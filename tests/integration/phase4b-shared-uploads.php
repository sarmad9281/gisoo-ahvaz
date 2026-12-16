<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/models/ProductImageStorage.php';
require_once __DIR__ . '/../../src/config.php';
require_once __DIR__ . '/../../src/helpers.php';

$root = sys_get_temp_dir() . '/gisoo-shared-upload-' . bin2hex(random_bytes(8));
$documentRoot = $root . '/public_html';
$sharedUploads = $root . '/shared/uploads';
mkdir($documentRoot . '/uploads/products', 0755, true);
mkdir($sharedUploads, 0755, true);
$_SERVER['DOCUMENT_ROOT'] = $documentRoot;
define('GISOO_SHARED_UPLOADS', $sharedUploads);
$releaseSha = str_repeat('a', 40);
define('GISOO_RELEASE_SHA', $releaseSha);

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) throw new RuntimeException($message);
};
$source = null;
$managed = null;
$replacement = null;
$badSource = null;
$replacementSource = null;
try {
    $productsDirectory = ProductImageStorage::storageDirectory();
    $assert(realpath($productsDirectory) === realpath($sharedUploads . '/products'), 'Release upload storage must resolve under shared/uploads/products.');
    $assert(realpath($productsDirectory) !== realpath($documentRoot . '/uploads/products'), 'Release upload storage must not use public_html/uploads.');

    $hash = str_repeat('b', 64);
    $publicDecoy = $documentRoot . '/uploads/products/' . $hash . '.jpg';
    file_put_contents($publicDecoy, 'public-decoy-must-not-be-used');
    $assert(public_upload_path('products/' . $hash . '.jpg') === null, 'Release helper must not fall back to a public_html decoy when the shared file is absent.');
    $assert(public_upload_path('products/../outside.jpg') === null, 'Shared uploads resolver must reject traversal.');
    $staticUrl = asset('css/style.css');
    $assert(str_starts_with($staticUrl, '/assets/' . $releaseSha . '/'), 'Gate-mode static asset URL must be pinned to the release SHA.');
    $badUploadUrl = asset('uploads/products/../outside.jpg');
    $assert(!str_contains($badUploadUrl, '..') && str_starts_with($badUploadUrl, '/assets/' . $releaseSha . '/icons/'), 'Malformed upload URL must fail closed to a release-pinned placeholder.');
    $badStaticUrl = asset('../private/config.local.php');
    $assert(!str_contains($badStaticUrl, '..') && !str_contains($badStaticUrl, 'config.local.php'), 'Static asset URL traversal must not escape the release assets root.');

    $image = imagecreatetruecolor(4, 4);
    if ($image === false) throw new RuntimeException('GD fixture allocation failed.');
    $source = tempnam(sys_get_temp_dir(), 'phase4b-shared-');
    if (!is_string($source) || !imagejpeg($image, $source, 85)) throw new RuntimeException('Could not create disposable JPEG fixture.');
    imagedestroy($image);
    $managed = ProductImageStorage::encodeUploadedTemp($source);
    $storedPath = $sharedUploads . '/products/' . basename($managed);
    $assert(str_starts_with($managed, 'uploads/products/'), 'Database image path must keep its stable public URL prefix.');
    $assert(is_file($storedPath), 'Encoded cover must be written to shared/uploads, not the web root.');
    $managedUrl = asset($managed);
    $assert(str_starts_with($managedUrl, '/uploads/products/'), 'Gate-mode managed image URL must use the stable shared uploads route, not an assets/release path.');
    $assert(public_upload_path(substr($managed, strlen('uploads/'))) === realpath($storedPath), 'Asset timestamp lookup must resolve the same shared file that the release gate serves.');
    $assert(!is_file($documentRoot . '/uploads/products/' . basename($managed)), 'No release upload copy may be written under public_html.');
    $replacementImage = imagecreatetruecolor(5, 5);
    if ($replacementImage === false) throw new RuntimeException('GD replacement fixture allocation failed.');
    $replacementColor = imagecolorallocate($replacementImage, 20, 140, 210);
    imagefilledrectangle($replacementImage, 0, 0, 5, 5, $replacementColor);
    $replacementSource = tempnam(sys_get_temp_dir(), 'phase4b-replacement-');
    if (!is_string($replacementSource) || !imagejpeg($replacementImage, $replacementSource, 80)) {
        imagedestroy($replacementImage);
        throw new RuntimeException('Could not create replacement JPEG fixture.');
    }
    imagedestroy($replacementImage);
    $replacement = ProductImageStorage::encodeUploadedTemp($replacementSource);
    @unlink($replacementSource);
    $replacementSource = null;
    $oldHash = hash_file('sha256', $storedPath);
    $replacementPath = $sharedUploads . '/products/' . basename($replacement);
    $assert($replacement !== $managed && is_file($replacementPath), 'Replacement upload must be written as a distinct file in shared storage.');
    $assert(hash_file('sha256', $storedPath) === $oldHash, 'Writing a replacement must retain the old file until the caller confirms its DB commit.');

    $badSource = tempnam(sys_get_temp_dir(), 'phase4b-bad-shared-');
    if (!is_string($badSource)) throw new RuntimeException('Cannot create invalid-image fixture.');
    file_put_contents($badSource, 'not an image');
    try {
        ProductImageStorage::encodeUploadedTemp($badSource);
        throw new RuntimeException('Invalid image was accepted in release layout.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() === 'Invalid image was accepted in release layout.') throw $error;
        $assert(true, 'Invalid image input must be rejected.');
    }
    $assert(hash_file('sha256', $storedPath) === $oldHash && is_file($replacementPath), 'Failed image input must leave both the prior and candidate shared files untouched.');
    $assert(ProductImageStorage::deleteManaged($managed), 'Managed release fixture cleanup should target shared storage.');
    $assert(ProductImageStorage::deleteManaged($replacement), 'Managed replacement cleanup should target shared storage.');
    $assert(is_file($publicDecoy), 'Cleanup must not delete a same-named file from public_html.');

    echo 'Phase 4B shared-upload compatibility passed (' . $checks . " assertions; disposable filesystem only).\n";
} finally {
    if (is_string($managed)) ProductImageStorage::deleteManaged($managed);
    if (is_string($replacement)) ProductImageStorage::deleteManaged($replacement);
    if (is_string($badSource)) @unlink($badSource);
    if (is_string($replacementSource)) @unlink($replacementSource);
    if (is_string($source)) @unlink($source);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    rmdir($root);
}
