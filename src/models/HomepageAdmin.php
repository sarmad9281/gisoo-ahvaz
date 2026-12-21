<?php

declare(strict_types=1);

if (!class_exists('Jalali', false)) require_once __DIR__ . '/Jalali.php';

/** Transactional management of homepage content. */
final class HomepageAdmin
{
    public static function serverNow(PDO $pdo): string
    {
        $s=$pdo->prepare("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')"); $s->execute(); return Jalali::formatDateTime((string)$s->fetchColumn(), true, true);
    }
    public static function parseDateTime(mixed $raw): ?string
    {
        return Jalali::parseDateTime($raw);
    }

    public static function normalizeSortOrder(mixed $raw): int
    {
        if ($raw===null || $raw==='') return 0;
        if (!is_scalar($raw)) throw new DomainException('ترتیب نمایش معتبر نیست.');
        $v=Checkout::normalizeDigits(trim((string)$raw));
        if (preg_match('/^[0-9]{1,5}$/D',$v)!==1 || (int)$v>10000) throw new DomainException('ترتیب نمایش باید بین ۰ تا ۱۰۰۰۰ باشد.');
        return (int)$v;
    }
    public static function normalizeInternalLink(mixed $raw): ?string
    {
        $message='لینک بنر باید یک مسیر داخلی باشد و با / شروع شود (مثلاً /products).';
        if ($raw===null || $raw==='') return null;
        if (!is_scalar($raw)) throw new DomainException($message);
        $link=(string)$raw;
        if (preg_match('//u',$link)!==1 || preg_match('/[\x00-\x1F\x7F]/u',$link)) throw new DomainException($message);
        $link=trim($link); if ($link==='') return null;
        if (preg_match('/[\x00-\x1F\x7F]/u',$link) || str_contains($link,'\\') || Checkout::length($link)>255 || !str_starts_with($link,'/') || str_starts_with($link,'//')) throw new DomainException($message);
        return $link;
    }
    public static function normalizeBrandLink(mixed $raw): string
    {
        $link=self::normalizeInternalLink($raw);
        if ($link===null || preg_match('#^/products\?brand=([^&]+)$#D',$link,$match)!==1) throw new DomainException('لینک برند باید فیلتر برند فروشگاه باشد.');
        $name=urldecode($match[1]);
        if (!in_array($name,['سیسپرسا','اورموس','ریوایوال','نو آکنه'],true)) throw new DomainException('برند انتخاب‌شده معتبر نیست.');
        return '/products?brand='.rawurlencode($name);
    }
    public static function allBrands(PDO $pdo): array { Banner::seedBrands($pdo); return self::rows($pdo,"SELECT * FROM banners WHERE position='brands' ORDER BY sort_order,id"); }
    public static function normalizeText(mixed $raw, int $min, int $max, string $message, bool $required=true): ?string
    {
        if ($raw===null || $raw==='') { if (!$required) return null; throw new DomainException($message); }
        if (!is_scalar($raw)) throw new DomainException($message);
        $text=(string)$raw;
        if (preg_match('//u',$text)!==1 || preg_match('/[\x00-\x1F\x7F]/u',$text)) throw new DomainException($message);
        $text=trim($text); if ($text==='' && !$required) return null;
        if (preg_match('/[\x00-\x1F\x7F]/u',$text) || Checkout::length($text)<$min || Checkout::length($text)>$max) throw new DomainException($message);
        return $text;
    }
    private static function id(mixed $value, bool $allowZero=false): int
    {
        if (!is_scalar($value) || preg_match('/^[0-9]{1,18}$/D',(string)$value)!==1 || (!$allowZero && (int)$value<1)) throw new DomainException('شناسه معتبر نیست.');
        return (int)$value;
    }
    private static function active(mixed $value): int
    {
        if (!is_scalar($value) || !in_array((string)$value,['0','1'],true)) throw new DomainException('وضعیت معتبر نیست.');
        return (int)$value;
    }
    private static function runImage(PDO $pdo, ?string $path, callable $operation, array &$oldPaths): int
    {
        $tx=new ProductImageWriteTransaction();
        $locked=false;
        try {
            ProductImageStorage::lockReferences($pdo); $locked=true;
            if ($path !== null) ProductImageStorage::assertManagedExists($path);
            $pdo->beginTransaction(); $id=$operation(); $tx->commit($pdo);
            foreach ($oldPaths as $oldPath) ProductImageStorage::deleteManagedIfUnreferenced($pdo, $oldPath);
            return $id;
        }
        catch (Throwable $e) {
            $outcome=$tx->recoverAfterFailure($pdo,$path,0,$e);
            if ($outcome==='ambiguous') throw new DomainException(ProductImageWriteTransaction::failureNotice($outcome,''),0,$e);
            throw $e;
        } finally { if ($locked) ProductImageStorage::unlockReferences($pdo); }
    }
    private static function rows(PDO $pdo,string $sql,array $params=[]): array { $s=$pdo->prepare($sql); $s->execute($params); return $s->fetchAll(PDO::FETCH_ASSOC); }
    private static function one(PDO $pdo,string $sql,array $params): ?array { $s=$pdo->prepare($sql); $s->execute($params); $r=$s->fetch(PDO::FETCH_ASSOC); return is_array($r)?$r:null; }
    public static function allBanners(PDO $pdo): array { return self::rows($pdo,'SELECT *, (starts_at IS NOT NULL AND starts_at > NOW()) AS not_started, (ends_at IS NOT NULL AND ends_at < NOW()) AS is_expired FROM banners WHERE position <> \'brands\' ORDER BY position,sort_order,id DESC'); }
    public static function findBanner(PDO $pdo,int $id): ?array { return self::one($pdo,'SELECT * FROM banners WHERE id=:id',[':id'=>$id]); }
    public static function saveBanner(PDO $pdo,array $input,?string $uploadedImagePath): int
    {
        $oldPaths=[];
        return self::runImage($pdo,$uploadedImagePath,static function() use($pdo,$input,$uploadedImagePath,&$oldPaths): int {
            $id=self::id($input['id']??0,true); $title=self::normalizeText($input['title']??null,2,220,'عنوان بنر معتبر نیست.');
            $subtitle=self::normalizeText($input['subtitle']??null,0,500,'زیرعنوان معتبر نیست.',false);
            $position=$input['position']??null; $link=$position==='brands' ? self::normalizeBrandLink($input['link']??null) : self::normalizeInternalLink($input['link']??null);
            if (!in_array($position,['hero','promo','brands'],true)) throw new DomainException('جایگاه بنر معتبر نیست.');
            $sort=self::normalizeSortOrder($input['sort_order']??0); $active=self::active($input['is_active']??'0');
            $start=self::parseDateTime($input['starts_at']??null); $end=self::parseDateTime($input['ends_at']??null);
            if ($start!==null && $end!==null && $end<$start) throw new DomainException('تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.');
            if ($id===0 && !$uploadedImagePath && $position!=='brands') throw new DomainException('انتخاب تصویر برای بنر جدید الزامی است.');
            if ($id>0) { $old=self::one($pdo,'SELECT image FROM banners WHERE id=:id FOR UPDATE',[':id'=>$id]); if (!$old) throw new DomainException('بنر پیدا نشد.'); $image=$uploadedImagePath??$old['image']; if ($uploadedImagePath !== null && $uploadedImagePath !== $old['image']) $oldPaths[]=(string)$old['image']; }
            else $image=$uploadedImagePath ?? '';
            $params=[':title'=>$title,':subtitle'=>$subtitle,':link'=>$link,':position'=>$position,':sort'=>$sort,':active'=>$active,':start'=>$start,':end'=>$end,':image'=>$image];
            if ($id>0) { $stmt=$pdo->prepare('UPDATE banners SET title=:title,subtitle=:subtitle,link=:link,position=:position,sort_order=:sort,is_active=:active,starts_at=:start,ends_at=:end,image=:image WHERE id=:id'); $stmt->execute($params+[':id'=>$id]); }
            else { $stmt=$pdo->prepare('INSERT INTO banners(title,subtitle,link,position,sort_order,is_active,starts_at,ends_at,image) VALUES(:title,:subtitle,:link,:position,:sort,:active,:start,:end,:image)'); $stmt->execute($params); $id=(int)$pdo->lastInsertId(); }
            return $id;
        }, $oldPaths);
    }
    public static function allHighlights(PDO $pdo): array { return self::rows($pdo,'SELECT h.*, (SELECT COUNT(*) FROM homepage_stories s WHERE s.highlight_id=h.id) AS stories_count FROM homepage_highlights h ORDER BY h.sort_order,h.id'); }
    public static function findHighlight(PDO $pdo,int $id): ?array { return self::one($pdo,'SELECT * FROM homepage_highlights WHERE id=:id',[':id'=>$id]); }
    public static function storiesForHighlight(PDO $pdo,int $id): array { return self::rows($pdo,'SELECT * FROM homepage_stories WHERE highlight_id=:id ORDER BY sort_order,id',[':id'=>$id]); }
    public static function saveHighlight(PDO $pdo,array $input,?string $uploadedCoverPath): int
    {
        $oldPaths=[];
        return self::runImage($pdo,$uploadedCoverPath,static function() use($pdo,$input,$uploadedCoverPath,&$oldPaths): int {
            $id=self::id($input['id']??0,true); $title=self::normalizeText($input['title']??null,1,160,'عنوان هایلایت معتبر نیست.');
            $sort=self::normalizeSortOrder($input['sort_order']??0); $active=self::active($input['is_active']??'0');
            if (!$id && !$uploadedCoverPath) throw new DomainException('انتخاب کاور برای هایلایت جدید الزامی است.');
            if ($id) { $old=self::one($pdo,'SELECT cover_image FROM homepage_highlights WHERE id=:id FOR UPDATE',[':id'=>$id]); if (!$old) throw new DomainException('هایلایت پیدا نشد.'); $image=$uploadedCoverPath??$old['cover_image']; if ($uploadedCoverPath !== null && $uploadedCoverPath !== $old['cover_image']) $oldPaths[]=(string)$old['cover_image']; }
            else $image=$uploadedCoverPath;
            $params=[':title'=>$title,':sort'=>$sort,':active'=>$active,':image'=>$image];
            if ($id) { $s=$pdo->prepare('UPDATE homepage_highlights SET title=:title,sort_order=:sort,is_active=:active,cover_image=:image WHERE id=:id'); $s->execute($params+[':id'=>$id]); }
            else { $s=$pdo->prepare('INSERT INTO homepage_highlights(title,sort_order,is_active,cover_image) VALUES(:title,:sort,:active,:image)'); $s->execute($params); $id=(int)$pdo->lastInsertId(); }
            return $id;
        }, $oldPaths);
    }
    public static function addStory(PDO $pdo,int $highlightId,string $uploadedImagePath,?string $altText,int $sortOrder): int
    {
        $oldPaths=[];
        return self::runImage($pdo,$uploadedImagePath,static function() use($pdo,$highlightId,$uploadedImagePath,$altText,$sortOrder): int {
            $h=self::one($pdo,'SELECT id FROM homepage_highlights WHERE id=:id FOR UPDATE',[':id'=>$highlightId]); if (!$h) throw new DomainException('هایلایت پیدا نشد.');
            $s=$pdo->prepare('SELECT COUNT(*) FROM homepage_stories WHERE highlight_id=:id FOR UPDATE'); $s->execute([':id'=>$highlightId]); if ((int)$s->fetchColumn()>=10) throw new DomainException('هر هایلایت حداکثر ۱۰ اسلاید استوری می‌پذیرد.');
            if ($uploadedImagePath==='') throw new DomainException('انتخاب تصویر استوری الزامی است.');
            $alt=self::normalizeText($altText,0,255,'متن جایگزین معتبر نیست.',false); $sort=self::normalizeSortOrder($sortOrder);
            $s=$pdo->prepare('INSERT INTO homepage_stories(highlight_id,image_path,alt_text,sort_order,is_active) VALUES(:id,:image,:alt,:sort,1)'); $s->execute([':id'=>$highlightId,':image'=>$uploadedImagePath,':alt'=>$alt,':sort'=>$sort]); return (int)$pdo->lastInsertId();
        }, $oldPaths);
    }
    public static function deleteStory(PDO $pdo,int $highlightId,int $storyId): bool
    {
        ProductImageStorage::lockReferences($pdo);
        try {
            $pdo->beginTransaction();
            $s=$pdo->prepare('SELECT image_path FROM homepage_stories WHERE id=:story AND highlight_id=:highlight FOR UPDATE'); $s->execute([':story'=>$storyId,':highlight'=>$highlightId]); $path=$s->fetchColumn();
            if ($path === false) { $pdo->rollBack(); return false; }
            $s=$pdo->prepare('DELETE FROM homepage_stories WHERE id=:story AND highlight_id=:highlight'); $s->execute([':story'=>$storyId,':highlight'=>$highlightId]);
            if (!$pdo->commit()) throw new RuntimeException('Story commit not confirmed.');
            ProductImageStorage::deleteManagedIfUnreferenced($pdo,(string)$path); return true;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        finally { ProductImageStorage::unlockReferences($pdo); }
    }
    public static function allDeals(PDO $pdo): array { return self::rows($pdo,'SELECT d.*,p.name AS product_name,p.price_toman,p.sale_price_toman,p.stock,(SELECT pi.path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.sort_order,pi.id LIMIT 1) AS image,p.is_active AS product_is_active,(d.starts_at>NOW()) AS not_started,(d.ends_at<=NOW()) AS is_expired FROM homepage_deals d JOIN products p ON p.id=d.product_id ORDER BY d.sort_order,d.id DESC'); }
    public static function findDeal(PDO $pdo,int $id): ?array { return self::one($pdo,'SELECT * FROM homepage_deals WHERE id=:id',[':id'=>$id]); }
    public static function productOptionsForDeals(PDO $pdo): array { return self::rows($pdo,'SELECT p.id,p.name,p.price_toman,p.sale_price_toman,p.stock,p.is_active,(SELECT pi.path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.sort_order,pi.id LIMIT 1) AS image FROM products p ORDER BY p.is_active DESC,(p.sale_price_toman IS NOT NULL AND p.sale_price_toman>0 AND p.sale_price_toman<p.price_toman) DESC,p.id DESC'); }
    public static function saveDeal(PDO $pdo,array $input): int
    {
        $id=self::id($input['id']??0,true); $productId=self::id($input['product_id']??null); $start=self::parseDateTime($input['starts_at']??null); $end=self::parseDateTime($input['ends_at']??null);
        if (!$start || !$end || $end<=$start) throw new DomainException('تاریخ پایان باید بعد از تاریخ شروع باشد.');
        $sort=self::normalizeSortOrder($input['sort_order']??0); $active=self::active($input['is_active']??'0');
        $pdo->beginTransaction();
        try {
            $p=self::one($pdo,'SELECT price_toman,sale_price_toman FROM products WHERE id=:id FOR UPDATE',[':id'=>$productId]); if (!$p) throw new DomainException('محصول انتخاب‌شده پیدا نشد.');
            $price=(int)$p['price_toman'];
            $raw=$input['sale_price_toman']??'';
            if (!is_string($raw) && !is_int($raw)) throw new DomainException('قیمت تخفیف معتبر نیست.');
            $raw=Checkout::normalizeDigits(trim((string)$raw));
            if ($raw !== '' && (preg_match('/^[0-9]{1,12}$/D', $raw)!==1 || ((int)$raw > 0 && (int)$raw >= $price))) throw new DomainException('قیمت تخفیف باید عددی نامنفی و کمتر از قیمت اصلی باشد.');
            $sale=$raw === '' || (int)$raw === 0 ? null : (int)$raw;
            // Variant prices are authoritative at checkout and synchronize the product summary.
            $variant=self::one($pdo,'SELECT id FROM product_variants WHERE product_id=:id LIMIT 1',[':id'=>$productId]);
            if ($variant) {
                $currentSale = (int)($p['sale_price_toman'] ?? 0) === 0 ? null : (int)$p['sale_price_toman'];
                if ($sale !== $currentSale) throw new DomainException('تغییر قیمت تخفیف فقط برای کالای ساده مجاز است؛ قیمت کالای دارای تنوع را در بخش تنوع‌ها ویرایش کنید.');
                $sale = $p['sale_price_toman'] === null ? null : (int)$p['sale_price_toman'];
            }
            if ($sale !== ($p['sale_price_toman'] === null ? null : (int)$p['sale_price_toman'])) {
                $update=$pdo->prepare('UPDATE products SET sale_price_toman=:sale, inventory_version=inventory_version+1 WHERE id=:id'); $update->execute([':sale'=>$sale,':id'=>$productId]);
            }
            $percent=$sale===null || $sale===0 || $price<=0 ? 0 : max(0,min(99,(int)round(($price-$sale)*100/$price)));
            $params=[':product'=>$productId,':percent'=>$percent,':start'=>$start,':end'=>$end,':sort'=>$sort,':active'=>$active];
            if ($id) { if (!self::one($pdo,'SELECT id FROM homepage_deals WHERE id=:id FOR UPDATE',[':id'=>$id])) throw new DomainException('تخفیف ویژه پیدا نشد.'); $s=$pdo->prepare('UPDATE homepage_deals SET product_id=:product,discount_percent=:percent,starts_at=:start,ends_at=:end,sort_order=:sort,is_active=:active WHERE id=:id'); $s->execute($params+[':id'=>$id]); }
            else { $s=$pdo->prepare('INSERT INTO homepage_deals(product_id,discount_percent,starts_at,ends_at,sort_order,is_active) VALUES(:product,:percent,:start,:end,:sort,:active)'); $s->execute($params); $id=(int)$pdo->lastInsertId(); }
            $pdo->commit(); return $id;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if ($e instanceof PDOException && (string)($e->errorInfo[0]??'')==='23000' && (int)($e->errorInfo[1]??0)===1062) throw new DomainException('این محصول هم‌اکنون در فهرست تخفیف‌های ویژه وجود دارد؛ می‌توانید همان مورد را ویرایش کنید.',0,$e); throw $e; }
    }
    private static function toggle(PDO $pdo,string $table,int $id): ?bool
    {
        $pdo->beginTransaction(); try { $row=self::one($pdo,"SELECT is_active FROM `$table` WHERE id=:id FOR UPDATE",[':id'=>$id]); if (!$row) { $pdo->rollBack(); return null; } $active=(int)$row['is_active']!==1; $s=$pdo->prepare("UPDATE `$table` SET is_active=:active WHERE id=:id"); $s->execute([':active'=>$active?1:0,':id'=>$id]); $pdo->commit(); return $active; } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    private static function delete(PDO $pdo,string $table,int $id): bool { $s=$pdo->prepare("DELETE FROM `$table` WHERE id=:id"); $s->execute([':id'=>$id]); return $s->rowCount()===1; }
    private static function deleteImageOwner(PDO $pdo,string $table,string $column,int $id): bool
    {
        ProductImageStorage::lockReferences($pdo);
        try {
            $pdo->beginTransaction();
            $s=$pdo->prepare("SELECT `$column` FROM `$table` WHERE id=? FOR UPDATE"); $s->execute([$id]); $path=$s->fetchColumn();
            if ($path === false) { $pdo->rollBack(); return false; }
            $paths=[(string)$path];
            if ($table === 'homepage_highlights') {
                $stories=$pdo->prepare('SELECT image_path FROM homepage_stories WHERE highlight_id=? FOR UPDATE'); $stories->execute([$id]);
                foreach ($stories->fetchAll(PDO::FETCH_COLUMN) as $story) $paths[]=(string)$story;
            }
            $deleted=self::delete($pdo,$table,$id);
            if (!$pdo->commit()) throw new RuntimeException('Image owner commit not confirmed.');
            if ($deleted) foreach ($paths as $oldPath) ProductImageStorage::deleteManagedIfUnreferenced($pdo,$oldPath);
            return $deleted;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        finally { ProductImageStorage::unlockReferences($pdo); }
    }
    public static function toggleBanner(PDO $pdo,int $id): ?bool { return self::toggle($pdo,'banners',$id); }
    public static function deleteBanner(PDO $pdo,int $id): bool { return self::deleteImageOwner($pdo,'banners','image',$id); }
    public static function toggleHighlight(PDO $pdo,int $id): ?bool { return self::toggle($pdo,'homepage_highlights',$id); }
    public static function deleteHighlight(PDO $pdo,int $id): bool { return self::deleteImageOwner($pdo,'homepage_highlights','cover_image',$id); }
    public static function toggleDeal(PDO $pdo,int $id): ?bool { return self::toggle($pdo,'homepage_deals',$id); }
    public static function deleteDeal(PDO $pdo,int $id): bool { return self::delete($pdo,'homepage_deals',$id); }
}
