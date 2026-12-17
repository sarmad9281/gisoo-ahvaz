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

    /** Read-only dashboard metrics; failures in one query do not hide the others. */
    public static function dashboardInsights(PDO $pdo): array
    {
        $result = [
            'paidRevenueTotal' => 0, 'paidRevenue30d' => 0, 'paidOrders30d' => 0,
            'shippedCount' => 0, 'outOfStockCount' => 0, 'activeCouponsCount' => 0,
            'recentOrders' => [], 'lowStockProducts' => [],
        ];
        $queries = [
            'paidRevenueTotal' => "SELECT COALESCE(SUM(total_toman), 0) FROM orders WHERE payment_status='paid' AND status NOT IN ('cancelled','refunded')",
            'paidRevenue30d' => "SELECT COALESCE(SUM(total_toman), 0) FROM orders WHERE payment_status='paid' AND status NOT IN ('cancelled','refunded') AND created_at >= (NOW() - INTERVAL 30 DAY)",
            'paidOrders30d' => "SELECT COUNT(*) FROM orders WHERE payment_status='paid' AND status NOT IN ('cancelled','refunded') AND created_at >= (NOW() - INTERVAL 30 DAY)",
            'shippedCount' => "SELECT COUNT(*) FROM orders WHERE status='shipped'",
            'outOfStockCount' => 'SELECT COUNT(*) FROM products WHERE is_active=1 AND stock=0',
            'activeCouponsCount' => 'SELECT COUNT(*) FROM coupons WHERE is_active=1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW())',
            'recentOrders' => "SELECT o.id,o.order_no,o.recipient_name,o.total_toman,o.status,o.payment_status,o.created_at, EXISTS (SELECT 1 FROM payments p WHERE p.order_id=o.id AND p.gateway='card_transfer' AND p.receipt_image IS NOT NULL AND p.receipt_image <> '') AS has_receipt FROM orders o ORDER BY o.created_at DESC,o.id DESC LIMIT 6",
            'lowStockProducts' => 'SELECT id,name,sku,stock,price_toman,sale_price_toman FROM products WHERE is_active=1 AND stock<=5 ORDER BY stock ASC,id DESC LIMIT 6',
        ];
        foreach ($queries as $key => $sql) {
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute();
                $result[$key] = in_array($key, ['recentOrders', 'lowStockProducts'], true)
                    ? $stmt->fetchAll(PDO::FETCH_ASSOC) : (int) $stmt->fetchColumn();
            } catch (Throwable $exception) {
                error_log('Admin dashboard insight failed: ' . get_class($exception));
            }
        }
        return $result;
    }

    /** Counts mirror the mutually exclusive filters in the admin orders listing. */
    public static function orderFilterCounts(PDO $pdo): array
    {
        $counts = array_fill_keys(['all', 'review', 'awaiting_payment', 'processing', 'shipped', 'completed', 'cancelled'], 0);
        try {
            $stmt = $pdo->prepare('SELECT status,payment_status,COUNT(*) AS total FROM orders GROUP BY status,payment_status');
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $status = $row['status']; $payment = $row['payment_status']; $total = (int) $row['total'];
                $counts['all'] += $total;
                if ($status === 'awaiting_payment' && $payment === 'pending') $counts['review'] += $total;
                elseif ($status === 'awaiting_payment' && in_array($payment, ['unpaid', 'rejected'], true)) $counts['awaiting_payment'] += $total;
                elseif (in_array($status, ['processing', 'shipped', 'completed'], true)) $counts[$status] += $total;
                elseif (in_array($status, ['cancelled', 'refunded'], true)) $counts['cancelled'] += $total;
            }
        } catch (Throwable $exception) {
            error_log('Admin order counts failed: ' . get_class($exception));
        }
        return $counts;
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
        $locked = false;
        try {
            ProductImageStorage::lockReferences($pdo); $locked = true;
            ProductImageStorage::assertManagedExists($path);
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
        } finally { if ($locked) ProductImageStorage::unlockReferences($pdo); }
    }

    public static function deleteGallery(PDO $pdo, int $productId, int $imageId): bool
    {
        ProductImageStorage::lockReferences($pdo);
        try {
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('SELECT id FROM products WHERE id=:id FOR UPDATE'); $stmt->execute([':id'=>$productId]);
            if ($stmt->fetchColumn() === false) { $pdo->rollBack(); return false; }
            $images=self::gallery($pdo,$productId);
            if ($images === [] || (int)$images[0]['id'] === $imageId) throw new DomainException('تصویر اصلی را از فرم محصول مدیریت کنید.');
            $path = null;
            foreach ($images as $image) if ((int)$image['id'] === $imageId) $path = (string)$image['path'];
            $stmt=$pdo->prepare('DELETE FROM product_images WHERE id=:image AND product_id=:product'); $stmt->execute([':image'=>$imageId, ':product'=>$productId]);
            $deleted=$stmt->rowCount() === 1;
            if (!$pdo->commit()) throw new RuntimeException('Gallery commit not confirmed.');
            if ($deleted && $path !== null) ProductImageStorage::deleteManagedIfUnreferenced($pdo, $path);
            return $deleted;
        } catch (Throwable $exception) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $exception; }
        finally { ProductImageStorage::unlockReferences($pdo); }
    }

}
