<?php

declare(strict_types=1);

final class GalleryCommitUncertainException extends RuntimeException {}

/** Small, prepared queries shared by the admin dashboard and customer management. */
final class AdminManagement
{
    public static function stats(PDO $pdo): array
    {
        $queries = [
            'reviewCount' => "SELECT COUNT(*) FROM orders WHERE status='awaiting_payment' AND payment_status='pending'",
            'processingCount' => "SELECT COUNT(*) FROM orders WHERE status='processing'",
            'lowStockCount' => 'SELECT COUNT(*) FROM products WHERE is_active=1 AND stock<=5',
            'activeProductsCount' => 'SELECT COUNT(*) FROM products WHERE is_active=1',
            'customersCount' => "SELECT COUNT(*) FROM users WHERE role='customer'",
        ];
        $result = [];
        foreach ($queries as $key => $sql) {
            try { $stmt = $pdo->prepare($sql); $stmt->execute(); $result[$key] = (int)$stmt->fetchColumn(); }
            catch (Throwable $exception) { error_log('Admin dashboard count failed: ' . get_class($exception)); $result[$key] = 0; }
        }
        return $result;
    }

    public static function customers(PDO $pdo, string $q, int $page): array
    {
        $q = Checkout::normalizeDigits(trim($q));
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $where = "u.role='customer' AND (u.name LIKE :name ESCAPE '!' OR u.mobile LIKE :mobile ESCAPE '!')";
        $params = [':name'=>$like, ':mobile'=>$like];
        $count = $pdo->prepare('SELECT COUNT(*) FROM users u WHERE ' . $where); $count->execute($params);
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / 20)); $page = min(max(1, $page), $pages);
        $stmt = $pdo->prepare('SELECT u.id,u.name,u.mobile,u.created_at,u.is_active, (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS order_count FROM users u WHERE ' . $where . ' ORDER BY u.created_at DESC,u.id DESC LIMIT 20 OFFSET ' . (($page-1)*20));
        $stmt->execute($params);
        return ['items'=>$stmt->fetchAll(), 'page'=>$page, 'pages'=>$pages, 'q'=>$q];
    }

    /** Returns null for nonexistent/non-customer IDs, otherwise the new active value. */
    public static function toggleCustomer(PDO $pdo, int $id): ?bool
    {
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare("SELECT id,is_active FROM users WHERE id=:id AND role='customer' LIMIT 1 FOR UPDATE"); $stmt->execute([':id'=>$id]); $user=$stmt->fetch();
            if (!is_array($user)) { $pdo->rollBack(); return null; }
            $active=(int)$user['is_active'] !== 1;
            $stmt=$pdo->prepare("UPDATE users SET is_active=:active, session_version=session_version+:increment WHERE id=:id AND role='customer'");
            $stmt->execute([':active'=>$active ? 1 : 0, ':increment'=>$active ? 0 : 1, ':id'=>$id]);
            $pdo->commit(); return $active;
        } catch (Throwable $exception) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $exception; }
    }

    public static function gallery(PDO $pdo, int $productId): array
    {
        $stmt=$pdo->prepare('SELECT id,path,alt,sort_order FROM product_images WHERE product_id=:id ORDER BY sort_order,id');
        $stmt->execute([':id'=>$productId]); return $stmt->fetchAll();
    }

    /** Caller stages a managed image first; all gallery and main-image mutations serialize on product row. */
    public static function addGallery(PDO $pdo, int $productId, string $path): void
    {
        $transaction = new ProductImageWriteTransaction();
        try {
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('SELECT name FROM products WHERE id=:id FOR UPDATE'); $stmt->execute([':id'=>$productId]); $name=$stmt->fetchColumn();
            if ($name === false) throw new DomainException('محصول پیدا نشد.');
            $images=self::gallery($pdo,$productId);
            if (count($images) === 0) throw new DomainException('ابتدا از فرم بالا تصویر اصلی محصول را ثبت کنید.');
            if (count($images) >= 9) throw new DomainException('گالری حداکثر ۸ تصویر اضافی می‌پذیرد.');
            $stmt=$pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+1 FROM product_images WHERE product_id=:id FOR UPDATE'); $stmt->execute([':id'=>$productId]); $next=(int)$stmt->fetchColumn();
            $stmt=$pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(:id,:path,:alt,:sort)');
            $stmt->execute([':id'=>$productId, ':path'=>$path, ':alt'=>$name, ':sort'=>$next]);
            $transaction->commit($pdo);
        } catch (Throwable $exception) {
            $outcome = $transaction->recoverAfterFailure($pdo, $path, $productId, $exception);
            if ($outcome === 'ambiguous') throw new GalleryCommitUncertainException(ProductImageWriteTransaction::failureNotice($outcome, ''), 0, $exception);
            throw $exception;
        }
    }

    public static function deleteGallery(PDO $pdo, int $productId, int $imageId): bool
    {
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT id FROM products WHERE id=:id FOR UPDATE'); $stmt->execute([':id'=>$productId]);
            if ($stmt->fetchColumn() === false) { $pdo->rollBack(); return false; }
            $images=self::gallery($pdo,$productId);
            if ($images === [] || (int)$images[0]['id'] === $imageId) throw new DomainException('تصویر اصلی را از فرم محصول مدیریت کنید.');
            $stmt=$pdo->prepare('DELETE FROM product_images WHERE id=:image AND product_id=:product'); $stmt->execute([':image'=>$imageId, ':product'=>$productId]);
            $deleted=$stmt->rowCount() === 1; $pdo->commit(); return $deleted;
        } catch (Throwable $exception) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $exception; }
    }
}
