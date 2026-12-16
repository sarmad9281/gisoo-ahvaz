<?php

declare(strict_types=1);

final class Review
{
    private static array $summaryCache = [];
    private const PURCHASE = "FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.user_id=%s AND oi.product_id=%s AND (o.payment_status='paid' OR o.status IN ('processing','shipped','completed')) AND o.status NOT IN ('cancelled','refunded')";

    private static function utf8Length(string $value): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
        $length = preg_match_all('/./us', $value);
        return $length === false ? 0 : $length;
    }

    public static function hasVerifiedPurchase(PDO $pdo, int $userId, int $productId): bool
    {
        $stmt = $pdo->prepare('SELECT 1 ' . sprintf(self::PURCHASE, ':user_id', ':product_id') . ' LIMIT 1');
        $stmt->execute(['user_id'=>$userId, 'product_id'=>$productId]);
        return (bool) $stmt->fetchColumn();
    }

    public static function submit(PDO $pdo, int $productId, int $userId, int $rating, string $comment): array
    {
        $comment = trim($comment);
        if ($rating < 1 || $rating > 5 || preg_match('//u', $comment) !== 1 || self::utf8Length($comment) < 5 || self::utf8Length($comment) > 1000) return ['ok'=>false,'message'=>'امتیاز و دیدگاه معتبر (۵ تا ۱۰۰۰ نویسه) وارد کنید.'];
        $stmt=$pdo->prepare("SELECT 1 FROM products p JOIN categories c ON c.id=p.category_id JOIN users u ON u.id=:user AND u.role='customer' AND u.is_active=1 WHERE p.id=:product AND p.is_active=1 AND c.is_active=1");
        $stmt->execute(['user'=>$userId,'product'=>$productId]);
        if (!$stmt->fetchColumn()) return ['ok'=>false,'message'=>'محصول یا حساب کاربری در دسترس نیست.'];
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM product_reviews WHERE user_id=? AND updated_at >= (NOW() - INTERVAL 1 HOUR)'); $stmt->execute([$userId]);
        if ((int)$stmt->fetchColumn() >= 10) return ['ok'=>false,'message'=>'تعداد دیدگاه‌های اخیر شما بیش از حد مجاز است. لطفاً بعداً تلاش کنید.'];
        $stmt=$pdo->prepare("INSERT INTO product_reviews (product_id,user_id,rating,comment,is_verified_buyer) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment),status='pending',is_verified_buyer=VALUES(is_verified_buyer),admin_note=NULL,moderated_at=NULL,updated_at=CURRENT_TIMESTAMP");
        $stmt->execute([$productId,$userId,$rating,$comment,(int)self::hasVerifiedPurchase($pdo,$userId,$productId)]); self::resetCache();
        return ['ok'=>true];
    }

    public static function resetCache(): void { self::$summaryCache=[]; }
    public static function primeSummaries(array $productIds): void
    {
        $ids=array_values(array_filter(array_unique(array_map('intval',$productIds)),static fn($id)=>$id>0 && !isset(self::$summaryCache[$id])));
        if (!$ids) return;
        foreach ($ids as $id) self::$summaryCache[$id]=['count'=>0,'avg'=>0.0,'stars'=>[5=>0,4=>0,3=>0,2=>0,1=>0]];
        $pdo=Database::connection(); if (!$pdo) return;
        $sql="SELECT product_id,COUNT(*) AS review_count,ROUND(AVG(rating),1) AS avg_rating,SUM(rating=5) s5,SUM(rating=4) s4,SUM(rating=3) s3,SUM(rating=2) s2,SUM(rating=1) s1 FROM product_reviews WHERE status='approved' AND product_id IN (".implode(',',array_fill(0,count($ids),'?')).") GROUP BY product_id";
        $stmt=$pdo->prepare($sql); $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) { $stars=[]; foreach ([5,4,3,2,1] as $i) $stars[$i]=(int)$row['s'.$i]; self::$summaryCache[(int)$row['product_id']]=['count'=>(int)$row['review_count'],'avg'=>(float)$row['avg_rating'],'stars'=>$stars]; }
    }
    public static function summaryForProduct(int $productId): array { self::primeSummaries([$productId]); return self::$summaryCache[$productId] ?? ['count'=>0,'avg'=>0.0,'stars'=>[5=>0,4=>0,3=>0,2=>0,1=>0]]; }
    public static function approvedForProduct(int $productId, int $limit=50): array
    {
        $pdo=Database::connection(); if (!$pdo) return []; $limit=max(1,min(100,$limit));
        $stmt=$pdo->prepare("SELECT r.id,r.rating,r.comment,r.is_verified_buyer,r.created_at,u.name AS author_name FROM product_reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? AND r.status='approved' ORDER BY r.moderated_at DESC,r.created_at DESC,r.id DESC LIMIT $limit"); $stmt->execute([$productId]); return $stmt->fetchAll();
    }
    public static function forUserAndProduct(int $userId,int $productId): ?array
    {
        $pdo=Database::connection(); if (!$pdo) return null;
        $stmt=$pdo->prepare('SELECT id,rating,comment,status,is_verified_buyer,admin_note,updated_at FROM product_reviews WHERE user_id=? AND product_id=?'); $stmt->execute([$userId,$productId]); $row=$stmt->fetch(); return is_array($row)?$row:null;
    }
    public static function pendingCount(PDO $pdo): int { return (int)$pdo->query("SELECT COUNT(*) FROM product_reviews WHERE status='pending'")->fetchColumn(); }
    public static function statusCounts(PDO $pdo): array
    {
        $counts=['pending'=>0,'approved'=>0,'rejected'=>0,'all'=>0]; foreach ($pdo->query('SELECT status,COUNT(*) n FROM product_reviews GROUP BY status')->fetchAll() as $r) { $counts[$r['status']]=(int)$r['n']; $counts['all']+=(int)$r['n']; } return $counts;
    }
    public static function pageForAdmin(PDO $pdo,string $status='pending',int $page=1,int $perPage=20): array
    {
        $status=in_array($status,['pending','approved','rejected','all'],true)?$status:'pending'; $page=max(1,$page); $perPage=max(1,min(100,$perPage)); $offset=($page-1)*$perPage;
        $where=$status==='all'?'':'WHERE r.status=:status'; $sql='SELECT r.*,p.name product_name,p.slug product_slug,u.name user_name,u.mobile user_mobile,EXISTS(SELECT 1 '.sprintf(self::PURCHASE,'r.user_id','r.product_id').") live_verified_buyer FROM product_reviews r JOIN products p ON p.id=r.product_id JOIN users u ON u.id=r.user_id $where ORDER BY r.created_at DESC,r.id DESC LIMIT $perPage OFFSET $offset";
        $stmt=$pdo->prepare($sql); $stmt->execute($status==='all'?[]:['status'=>$status]); return $stmt->fetchAll();
    }
    public static function approve(PDO $pdo,int $reviewId): bool
    {
        $pdo->beginTransaction(); try { $stmt=$pdo->prepare('SELECT user_id,product_id FROM product_reviews WHERE id=? FOR UPDATE'); $stmt->execute([$reviewId]); $row=$stmt->fetch(); if (!$row) { $pdo->rollBack(); return false; } $verified=self::hasVerifiedPurchase($pdo,(int)$row['user_id'],(int)$row['product_id']); $stmt=$pdo->prepare("UPDATE product_reviews SET status='approved',is_verified_buyer=?,admin_note=NULL,moderated_at=CURRENT_TIMESTAMP WHERE id=?"); $stmt->execute([(int)$verified,$reviewId]); $pdo->commit(); self::resetCache(); return true; } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    public static function reject(PDO $pdo,int $reviewId,?string $adminNote=null): bool
    {
        $note=trim($adminNote??''); if (preg_match('//u',$note)!==1 || self::utf8Length($note)>300) throw new DomainException('دلیل رد نامعتبر یا بیش از ۳۰۰ نویسه است.');
        $stmt=$pdo->prepare("UPDATE product_reviews SET status='rejected',admin_note=?,moderated_at=CURRENT_TIMESTAMP WHERE id=?"); $stmt->execute([$note===''?null:$note,$reviewId]); self::resetCache(); return $stmt->rowCount()>0;
    }
    public static function delete(PDO $pdo,int $reviewId): bool { $stmt=$pdo->prepare('DELETE FROM product_reviews WHERE id=?'); $stmt->execute([$reviewId]); self::resetCache(); return $stmt->rowCount()>0; }
}
