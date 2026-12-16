<?php

declare(strict_types=1);

/** Fail-closed image decoder/re-encoder for the single managed product cover image. */
final class ReceiptStorage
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
        clearstatcache(true, $temporaryPath);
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

        $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
        if (file_exists($finalPath) || !@rename($temporaryOutput, $finalPath)) {
            @unlink($temporaryOutput);
            throw new RuntimeException('انتقال امن فایل تصویر انجام نشد؛ تصویر قبلی حفظ شد.');
        }
        if (!@chmod($finalPath, 0600) || !is_readable($finalPath)) {
            @unlink($finalPath);
            throw new RuntimeException('دسترسی امن رسید برقرار نشد؛ تصویر قبلی حفظ شد.');
        }
        return $filename;
    }

    public static function storageDirectory(bool $create = true): string
    {
        $path = defined('GISOO_SHARED_CONFIG')
            ? dirname((string) constant('GISOO_SHARED_CONFIG')) . '/receipts'
            : dirname(__DIR__, 2) . '/storage/receipts';
        if (is_link($path) || (!is_dir($path) && (!$create || (!@mkdir($path, 0750, true) && !is_dir($path))))) {
            throw new RuntimeException('پوشه امن رسید در دسترس نیست.');
        }
        $dir = realpath($path);
        $doc = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        if (!is_string($dir) || (is_string($doc) && ($dir === $doc || str_starts_with($dir, rtrim($doc, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) || !is_writable($dir)) {
            throw new RuntimeException('مسیر امن رسید در دسترس نیست.');
        }
        // Fail closed even when DOCUMENT_ROOT is unavailable (e.g. CLI or misconfigured hosting).
        if (preg_match('~(?:^|/)(?:public|public_html)(?:/|$)|(?:^|/)shared/uploads(?:/|$)~', str_replace('\\', '/', $dir)) === 1) {
            throw new RuntimeException('مسیر رسید نباید در پوشه عمومی یا بارگذاری‌های مشترک باشد.');
        }
        $uploads = defined('GISOO_SHARED_UPLOADS') ? realpath((string) constant('GISOO_SHARED_UPLOADS')) : false;
        if (is_string($uploads) && ($dir === $uploads || str_starts_with($dir, rtrim($uploads, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('مسیر امن رسید نامعتبر است.');
        }
        $protection = $dir . '/.htaccess';
        if ($create && !is_file($protection) && @file_put_contents($protection, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n", LOCK_EX) === false) {
            throw new RuntimeException('حفاظت پوشه رسید ایجاد نشد.');
        }
        return $dir;
    }

    public static function isValidFilename(string $name): bool
    {
        return preg_match('/\A[a-f0-9]{64}\.jpg\z/', $name) === 1;
    }

    public static function resolvePath(string $filename): ?string
    {
        if (!self::isValidFilename($filename)) return null;
        try { $dir = self::storageDirectory(false); } catch (RuntimeException) { return null; }
        $path = realpath($dir . DIRECTORY_SEPARATOR . $filename);
        return is_string($path) && str_starts_with($path, $dir . DIRECTORY_SEPARATOR) && is_file($path) ? $path : null;
    }

    public static function deleteFile(string $filename): void
    {
        if (!self::isValidFilename($filename)) return;
        $path = self::resolvePath($filename);
        if ($path !== null) @unlink($path);
    }

    public static function send(string $path): void
    {
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Disposition: inline; filename="receipt.jpg"');
        readfile($path);
        exit;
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
