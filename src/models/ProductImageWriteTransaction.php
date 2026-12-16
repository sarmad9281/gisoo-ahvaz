<?php

declare(strict_types=1);

/**
 * Tracks the commit boundary for staged product-image files. A failed COMMIT
 * acknowledgement is not proof that the database rolled back.
 */
final class ProductImageWriteTransaction
{
    private bool $commitAttempted = false;
    private bool $commitConfirmed = false;

    /** @param null|callable(PDO):bool $commitAction Injectable only for fault tests. */
    public static function failureNotice(string $outcome, string $ordinaryMessage): string
    {
        if ($outcome === 'ambiguous') {
            return 'نتیجهٔ ذخیره‌سازی نامشخص است. فایل‌های تصویر قبلی و جدید حفظ شده‌اند؛ صفحه را تازه کنید و محصول را بررسی کنید. برای جلوگیری از خرابی، فعلاً دوباره ذخیره نکنید.';
        }
        if ($outcome === 'committed') {
            return 'ذخیره در پایگاه داده تأیید شده است، اما یک مرحلهٔ بعدی خطا داد؛ صفحه را تازه‌سازی کنید و وضعیت محصول را بررسی کنید.';
        }
        return $ordinaryMessage;
    }

    public function commit(PDO $pdo, ?callable $commitAction = null): void
    {
        $this->commitAttempted = true;
        $committed = $commitAction !== null ? $commitAction($pdo) : $pdo->commit();
        if ($committed !== true) {
            throw new RuntimeException('Database COMMIT did not confirm success.');
        }
        $this->commitConfirmed = true;
    }

    /**
     * Returns committed, rolled_back, or ambiguous. New files are removed only
     * only when this process knows COMMIT was never attempted. A rollback sent
     * after an ambiguous COMMIT is best-effort and never authorizes file deletion.
     */
    public function recoverAfterFailure(?PDO $pdo, ?string $newImagePath, int $productId, Throwable $cause): string
    {
        if ($this->commitConfirmed) {
            return 'committed';
        }

        // Once COMMIT has been attempted, even a later ROLLBACK acknowledgement is
        // not proof that the original COMMIT did not reach the server. Preserve files.
        if ($this->commitAttempted) {
            if ($pdo instanceof PDO) {
                try {
                    if ($pdo->inTransaction()) $pdo->rollBack(); // best effort only
                } catch (Throwable $rollbackFailure) {
                    error_log('Admin product rollback attempt after ambiguous COMMIT failed (' . get_class($rollbackFailure) . ').');
                }
            }
            error_log(
                'Admin product save outcome ambiguous after COMMIT attempt: product_id='
                . $productId . '; staged_image=' . ($newImagePath ?? 'none')
                . '; exception=' . get_class($cause) . '; code=' . (string) $cause->getCode()
            );
            return 'ambiguous';
        }

        // COMMIT was never called: rolling back the open transaction is safe,
        // and no database row can durably refer to the staged file.
        if ($pdo instanceof PDO) {
            try {
                if ($pdo->inTransaction()) $pdo->rollBack();
            } catch (Throwable $rollbackFailure) {
                error_log('Admin product pre-COMMIT rollback failed (' . get_class($rollbackFailure) . ').');
            }
        }

        if ($newImagePath !== null) {
            ProductImageStorage::deleteManaged($newImagePath);
        }
        return 'rolled_back';
    }
}
