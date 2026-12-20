<?php

declare(strict_types=1);

/** Fail-closed image decoder/re-encoder for the single managed product cover image. */
final class ProductImageStorage
{
    public const MAX_UPLOAD_BYTES = 5_242_880;
    private const MAX_PIXELS = 24_000_000;
    private const MAX_SIDE = 8_000;
    private const MAX_OUTPUT_BYTES = 5_242_880;

    /** @throws RuntimeException */
    public static function encodeUploadedTemp(string $temporaryPath): string
    {
        foreach (['imagecreatefromstring', 'imagecreatetruecolor', 'imagecopyresampled', 'imagejpeg', 'getimagesizefromstring'] as $function) {
            if (!function_exists($function)) {
                throw new RuntimeException('پردازش امن تصویر روی این سرور در دسترس نیست؛ تصویر قبلی حفظ شد.');
            }
        }
        if (!class_exists('finfo') || !function_exists('getimagesizefromstring')) {
            throw new RuntimeException('بررسی MIME واقعی تصویر روی این سرور در دسترس نیست؛ تصویر قبلی حفظ شد.');
        }
        if (!is_file($temporaryPath) || !is_readable($temporaryPath)) {
            throw new RuntimeException('فایل تصویر بارگذاری‌شده خوانده نشد؛ تصویر قبلی حفظ شد.');
        }
        $size = filesize($temporaryPath);
        if (!is_int($size) || $size < 1 || $size > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('حجم تصویر باید حداکثر ۵ مگابایت باشد؛ تصویر قبلی حفظ شد.');
        }

        $bytes = file_get_contents($temporaryPath);
        if (!is_string($bytes) || strlen($bytes) !== $size) {
            throw new RuntimeException('خواندن کامل تصویر انجام نشد؛ تصویر قبلی حفظ شد.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bytes);
        $imageInfo = @getimagesizefromstring($bytes);
        $allowed = [
            'image/jpeg' => IMAGETYPE_JPEG,
            'image/png' => IMAGETYPE_PNG,
            'image/webp' => defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1,
        ];
        if (!is_string($mime) || !isset($allowed[$mime]) || !is_array($imageInfo)
            || (int) ($imageInfo[2] ?? 0) !== $allowed[$mime]
            || !is_string($imageInfo['mime'] ?? null) || $imageInfo['mime'] !== $mime) {
            throw new RuntimeException('فقط تصویر JPEG، PNG یا WebP معتبر پذیرفته می‌شود؛ تصویر قبلی حفظ شد.');
        }
        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE
            || $width * $height > self::MAX_PIXELS) {
            throw new RuntimeException('ابعاد تصویر از حد امن بیشتر است؛ تصویر قبلی حفظ شد.');
        }
        self::assertMemoryAvailable($width, $height);

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new RuntimeException('محتوای تصویر قابل رمزگشایی نیست؛ تصویر قبلی حفظ شد.');
        }
        $targetWidth = min($width, 4000);
        $targetHeight = min($height, 4000);
        $scale = min($targetWidth / $width, $targetHeight / $height, 1.0);
        $targetWidth = max(1, (int) floor($width * $scale));
        $targetHeight = max(1, (int) floor($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($target === false) {
            imagedestroy($source);
            throw new RuntimeException('ساخت تصویر امن ممکن نشد؛ تصویر قبلی حفظ شد.');
        }
        $white = imagecolorallocate($target, 255, 255, 255);
        imagefill($target, 0, 0, $white);
        if (!imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
            imagedestroy($source);
            imagedestroy($target);
            throw new RuntimeException('بازکدگذاری تصویر کامل نشد؛ تصویر قبلی حفظ شد.');
        }
        imagedestroy($source);

        $directory = self::storageDirectory();
        $temporaryOutput = tempnam($directory, '.gisoo-image-');
        if (!is_string($temporaryOutput)) {
            imagedestroy($target);
            throw new RuntimeException('فضای امن ذخیره تصویر در دسترس نیست؛ تصویر قبلی حفظ شد.');
        }
        try {
            $written = false;
            foreach ([86, 78, 70, 62] as $quality) {
                if (!imagejpeg($target, $temporaryOutput, $quality)) {
                    throw new RuntimeException('بازکدگذاری JPEG انجام نشد؛ تصویر قبلی حفظ شد.');
                }
                clearstatcache(true, $temporaryOutput);
                $outputSize = filesize($temporaryOutput);
                if (is_int($outputSize) && $outputSize > 0 && $outputSize <= self::MAX_OUTPUT_BYTES) {
                    $written = true;
                    break;
                }
            }
            if (!$written) {
                throw new RuntimeException('خروجی تصویر از ۵ مگابایت بیشتر است؛ تصویر قبلی حفظ شد.');
            }
        } catch (Throwable $exception) {
            @unlink($temporaryOutput);
            throw $exception;
        } finally {
            imagedestroy($target);
        }

        try {
            $filename = bin2hex(random_bytes(32)) . '.jpg';
        } catch (Throwable $exception) {
            @unlink($temporaryOutput);
            throw new RuntimeException('نام تصادفی امن تصویر ساخته نشد؛ تصویر قبلی حفظ شد.', 0, $exception);
        }
        $relativePath = 'uploads/products/' . $filename;
        $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
        if (file_exists($finalPath) || !@rename($temporaryOutput, $finalPath)) {
            @unlink($temporaryOutput);
            throw new RuntimeException('انتقال امن فایل تصویر انجام نشد؛ تصویر قبلی حفظ شد.');
        }
        if (!@chmod($finalPath, 0644) || !is_readable($finalPath)) {
            @unlink($finalPath);
            throw new RuntimeException('دسترسی عمومی خواندن تصویر امن نشد؛ تصویر قبلی حفظ شد.');
        }
        return $relativePath;
    }

    public static function storageDirectory(): string
    {
        // PR #65 release gate stores uploads outside the web root and defines
        // this constant for every application request. Never fall back to a
        // public_html/uploads path in that layout: the gate only serves shared.
        if (defined('GISOO_SHARED_UPLOADS')) {
            $sharedPath = rtrim((string) constant('GISOO_SHARED_UPLOADS'), DIRECTORY_SEPARATOR);
            if ($sharedPath === '' || is_link($sharedPath) || !is_dir($sharedPath) || !is_writable($sharedPath)) {
                throw new RuntimeException('Shared uploads directory is missing or not writable; image changes are disabled.');
            }
            $sharedRoot = realpath($sharedPath);
            if (!is_string($sharedRoot)) {
                throw new RuntimeException('Shared uploads directory cannot be resolved safely.');
            }
            $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
            if (is_string($documentRoot)
                && ($sharedRoot === $documentRoot || str_starts_with($sharedRoot, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
                throw new RuntimeException('Shared uploads must be outside the web root; image changes are disabled.');
            }
            $productsDirectory = $sharedRoot . DIRECTORY_SEPARATOR . 'products';
            if (is_link($productsDirectory)
                || (!is_dir($productsDirectory) && !@mkdir($productsDirectory, 0755, true) && !is_dir($productsDirectory))) {
                throw new RuntimeException('Cannot create the private shared product-image directory.');
            }
            $resolvedProducts = realpath($productsDirectory);
            if (!is_string($resolvedProducts)
                || !str_starts_with($resolvedProducts, rtrim($sharedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                || !is_writable($resolvedProducts)) {
                throw new RuntimeException('Shared product-image directory failed its private-path check.');
            }
            return $resolvedProducts;
        }

        $candidates = [];
        $documentRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), DIRECTORY_SEPARATOR);
        if ($documentRoot !== '') {
            $candidates[] = $documentRoot . '/uploads/products';
        }
        $candidates[] = dirname(__DIR__, 2) . '/public/uploads/products';
        $candidates[] = dirname(__DIR__, 3) . '/public_html/uploads/products';
        foreach ($candidates as $candidate) {
            $parent = dirname($candidate);
            if (!is_dir($parent) || !is_writable($parent)) {
                continue;
            }
            if (!is_dir($candidate) && !@mkdir($candidate, 0755, true) && !is_dir($candidate)) {
                continue;
            }
            if (is_dir($candidate) && is_writable($candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException('پوشه پایدار و قابل‌نوشتن uploads در دسترس نیست؛ تصویر قبلی حفظ شد.');
    }

    // All application writers of image references must hold this MySQL advisory
    // lock through commit and GC. External importers must follow the same protocol.
    private const REFERENCE_LOCK = 'gisoo_product_image_references_v1';

    public static function lockReferences(PDO $pdo): void
    {
        $stmt = $pdo->prepare('SELECT GET_LOCK(?, 10)');
        $stmt->execute([self::REFERENCE_LOCK]);
        if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Image reference lock unavailable.');
    }

    public static function unlockReferences(PDO $pdo): void
    {
        try { $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([self::REFERENCE_LOCK]); } catch (Throwable $e) { error_log('Image reference lock release failed: ' . get_class($e)); }
    }

    /** Call while holding the reference lock, before publishing a managed path. */
    public static function assertManagedExists(string $path): void
    {
        if (preg_match('#^uploads/products/[a-f0-9]{64}\.jpg$#D', $path) === 1
            && !is_file(self::storageDirectory() . DIRECTORY_SEPARATOR . basename($path))) {
            throw new DomainException('فایل تصویر دیگر وجود ندارد؛ دوباره بارگذاری کنید.');
        }
    }

    /** After confirmed commit only. Check all image reference tables while writers are excluded. */
    public static function deleteManagedIfUnreferenced(PDO $pdo, string $relativePath): bool
    {
        if (preg_match('#^uploads/products/[a-f0-9]{64}\.jpg$#D', $relativePath) !== 1 || $pdo->inTransaction()) return false;
        $locked = false;
        try {
            self::lockReferences($pdo); $locked = true;
            foreach (['product_images'=>'path', 'categories'=>'image', 'banners'=>'image', 'homepage_highlights'=>'cover_image', 'homepage_stories'=>'image_path'] as $table => $column) {
                $stmt = $pdo->prepare("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1");
                $stmt->execute([$relativePath]);
                if ($stmt->fetchColumn() !== false) return false;
            }
            return self::deleteManaged($relativePath);
        } catch (Throwable $e) {
            error_log('Image cleanup skipped: ' . get_class($e));
            return false;
        } finally { if ($locked) self::unlockReferences($pdo); }
    }

    /** Delete only a safe legacy catalog upload with no remaining image references. */
    public static function deleteCatalogIfUnreferenced(PDO $pdo, string $path): bool
    {
        if ($pdo->inTransaction() || preg_match('#^uploads/catalog/(ormus|cyspersa|revival)/([a-z0-9.-]+\.jpg)$#D', $path, $matches) !== 1 || str_contains($matches[2], '..')) return false;
        $locked = false;
        try {
            self::lockReferences($pdo); $locked = true;
            foreach (['product_images'=>'path', 'categories'=>'image', 'banners'=>'image', 'homepage_highlights'=>'cover_image', 'homepage_stories'=>'image_path'] as $table => $column) {
                $stmt = $pdo->prepare("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1"); $stmt->execute([$path]);
                if ($stmt->fetchColumn() !== false) return false;
            }
            $root = defined('GISOO_SHARED_UPLOADS') ? (string) GISOO_SHARED_UPLOADS : rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/uploads';
            if ($root === '/uploads') $root = dirname(__DIR__, 2) . '/public/uploads';
            $base = realpath($root); $dir = realpath($root . '/catalog/' . $matches[1]);
            if ($base === false || $dir === false || $dir !== $base . '/catalog/' . $matches[1]) return false;
            $file = $dir . '/' . $matches[2];
            if (is_link($file)) return false;
            return !file_exists($file) || (is_file($file) && @unlink($file));
        } catch (Throwable $e) { error_log('Catalog image cleanup skipped: ' . get_class($e)); return false; }
        finally { if ($locked) self::unlockReferences($pdo); }
    }

    /** Only random, re-encoded files owned by this feature may be unlinked. */
    public static function deleteManaged(string $relativePath): bool
    {
        if (preg_match('#^uploads/products/[a-f0-9]{64}\.jpg$#D', $relativePath) !== 1) {
            return false;
        }
        try {
            $path = self::storageDirectory() . DIRECTORY_SEPARATOR . basename($relativePath);
            return !is_file($path) || @unlink($path);
        } catch (Throwable) {
            return false;
        }
    }

    private static function assertMemoryAvailable(int $width, int $height): void
    {
        $limitRaw = trim((string) ini_get('memory_limit'));
        $limit = self::memoryLimitBytes($limitRaw);
        $estimated = $width * $height * 6 + 12_000_000;
        if ($limit > 0 && memory_get_usage(true) + $estimated > $limit) {
            throw new RuntimeException('تصویر برای حافظه موجود بزرگ است؛ تصویر قبلی حفظ شد.');
        }
    }

    private static function memoryLimitBytes(string $limit): int
    {
        if ($limit === '' || $limit === '-1') {
            return 0;
        }
        if (preg_match('/^([0-9]+)\s*([KMG])?$/iD', $limit, $match) !== 1) {
            return 0;
        }
        $number = (int) $match[1];
        $unit = strtoupper($match[2] ?? '');
        return match ($unit) {
            'G' => $number * 1024 * 1024 * 1024,
            'M' => $number * 1024 * 1024,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
