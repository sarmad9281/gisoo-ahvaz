<?php

declare(strict_types=1);

/** Coupon validation, administration, and current-read evaluation. */
final class Coupon
{
    public static function normalizeCode(string $raw): string
    {
        return strtoupper(trim(Checkout::normalizeDigits($raw)));
    }

    public static function calculateDiscount(string $type, int $value, int $subtotal): int
    {
        if ($subtotal <= 0) return 0;
        if ($type === 'fixed') return min(max(0, $value), $subtotal);
        if ($type !== 'percent') return 0;
        $pct = min(100, max(0, $value));
        return intdiv($subtotal, 100) * $pct + intdiv(($subtotal % 100) * $pct, 100);
    }

    public static function evaluate(PDO $pdo, string $rawCode, int $subtotal, bool $forUpdate = false): array
    {
        $code = self::normalizeCode($rawCode);
        if ($code === '') return ['ok'=>false, 'error'=>'کد تخفیف را وارد کنید.'];
        $sql = 'SELECT id,code,type,value,min_order_toman,max_uses,used_count,starts_at,ends_at,is_active,
                (starts_at IS NOT NULL AND starts_at > NOW()) AS not_started,
                (ends_at IS NOT NULL AND ends_at < NOW()) AS is_expired
                FROM coupons WHERE code=:code LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt=$pdo->prepare($sql); $stmt->execute([':code'=>$code]); $row=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (int)$row['is_active'] !== 1) return ['ok'=>false,'error'=>'کد تخفیف معتبر یا فعال نیست.'];
        if ((int)$row['not_started'] === 1) return ['ok'=>false,'error'=>'زمان استفاده از این کد تخفیف هنوز شروع نشده است.'];
        if ((int)$row['is_expired'] === 1) return ['ok'=>false,'error'=>'مهلت استفاده از این کد تخفیف به پایان رسیده است.'];
        if ($row['max_uses'] !== null && (int)$row['used_count'] >= (int)$row['max_uses']) return ['ok'=>false,'error'=>'ظرفیت استفاده از این کد تخفیف تکمیل شده است.'];
        if ($subtotal < (int)$row['min_order_toman']) return ['ok'=>false,'error'=>'حداقل مبلغ خرید برای این کد ' . toman((int)$row['min_order_toman']) . ' است.'];
        return ['ok'=>true,'coupon'=>$row,'code'=>(string)$row['code'],'discount_toman'=>self::calculateDiscount((string)$row['type'],(int)$row['value'],$subtotal)];
    }

    public static function all(PDO $pdo): array
    {
        $stmt=$pdo->prepare('SELECT *, (starts_at IS NOT NULL AND starts_at > NOW()) AS not_started, (ends_at IS NOT NULL AND ends_at < NOW()) AS is_expired FROM coupons ORDER BY id DESC');
        $stmt->execute(); return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findById(PDO $pdo, int $id): ?array
    {
        $stmt=$pdo->prepare('SELECT * FROM coupons WHERE id=:id LIMIT 1'); $stmt->execute([':id'=>$id]); $row=$stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public static function serverNow(PDO $pdo): string
    {
        $stmt=$pdo->prepare("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')"); $stmt->execute(); return (string)$stmt->fetchColumn();
    }

    private static function integer(mixed $value, int $min, int $max, string $message): int
    {
        if (!is_string($value) && !is_int($value)) throw new DomainException($message);
        $value=Checkout::normalizeDigits(trim((string)$value));
        if (preg_match('/^[0-9]{1,10}$/D',$value)!==1 || (int)$value < $min || (int)$value > $max) throw new DomainException($message);
        return (int)$value;
    }

    private static function date(mixed $raw): ?string
    {
        if (!is_string($raw) && $raw !== null) throw new DomainException('تاریخ واردشده معتبر نیست.');
        $raw=trim((string)$raw); if ($raw==='') return null;
        if (str_contains($raw, "\0")) throw new DomainException('تاریخ واردشده معتبر نیست.');
        foreach (['!Y-m-d\\TH:i','!Y-m-d\\TH:i:s','!Y-m-d H:i','!Y-m-d H:i:s'] as $format) {
            $date=DateTimeImmutable::createFromFormat($format,$raw); $errors=DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && $date->format(substr($format,1)) === $raw) return $date->format('Y-m-d H:i:s');
        }
        throw new DomainException('تاریخ واردشده معتبر نیست.');
    }

    public static function save(PDO $pdo, array $input): int
    {
        foreach (['id','code','type','value','min_order_toman','max_uses','starts_at','ends_at','is_active'] as $key) {
            if (isset($input[$key]) && !is_scalar($input[$key])) throw new DomainException('اطلاعات واردشده معتبر نیست.');
        }
        $id=self::integer($input['id'] ?? '0',0,PHP_INT_MAX,'شناسه معتبر نیست.');
        $code=self::normalizeCode((string)($input['code'] ?? ''));
        if (preg_match('/^[A-Z0-9_-]{3,40}$/D',$code)!==1) throw new DomainException('کد باید ۳ تا ۴۰ حرف انگلیسی، عدد، خط تیره یا زیرخط باشد.');
        $type=(string)($input['type'] ?? '');
        if (!in_array($type,['fixed','percent'],true)) throw new DomainException('نوع تخفیف معتبر نیست.');
        $value=self::integer($input['value'] ?? '',1,$type==='percent'?100:1000000000,'مقدار تخفیف معتبر نیست.');
        $minimum=self::integer($input['min_order_toman'] ?? '0',0,1000000000,'حداقل خرید معتبر نیست.');
        $maxRaw=trim((string)($input['max_uses'] ?? ''));
        $max=$maxRaw === '' ? null : self::integer($maxRaw,1,100000000,'سقف استفاده معتبر نیست.');
        $start=self::date($input['starts_at'] ?? null); $end=self::date($input['ends_at'] ?? null);
        if ($start !== null && $end !== null && $end < $start) throw new DomainException('تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.');
        $activeRaw=(string)($input['is_active'] ?? '0');
        if (!in_array($activeRaw, ['0','1'], true)) throw new DomainException('وضعیت کد معتبر نیست.');
        $active=$activeRaw === '1' ? 1 : 0;
        $params=[':code'=>$code,':type'=>$type,':value'=>$value,':minimum'=>$minimum,':max'=>$max,':start'=>$start,':end'=>$end,':active'=>$active];
        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $stmt=$pdo->prepare('SELECT used_count FROM coupons WHERE id=:id FOR UPDATE'); $stmt->execute([':id'=>$id]); $used=$stmt->fetchColumn();
                if ($used === false) throw new DomainException('کد تخفیف پیدا نشد.');
                if ($max !== null && $max < (int)$used) throw new DomainException('سقف استفاده نمی‌تواند کمتر از تعداد استفاده فعلی باشد.');
                $stmt=$pdo->prepare('UPDATE coupons SET code=:code,type=:type,value=:value,min_order_toman=:minimum,max_uses=:max,starts_at=:start,ends_at=:end,is_active=:active WHERE id=:id');
                $stmt->execute($params+[':id'=>$id]);
            } else {
                $stmt=$pdo->prepare('INSERT INTO coupons(code,type,value,min_order_toman,max_uses,starts_at,ends_at,is_active) VALUES(:code,:type,:value,:minimum,:max,:start,:end,:active)');
                $stmt->execute($params); $id=(int)$pdo->lastInsertId();
            }
            $pdo->commit(); return $id;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && (string)($e->errorInfo[0] ?? '') === '23000' && (int)($e->errorInfo[1] ?? 0) === 1062) throw new DomainException('این کد تخفیف قبلاً ثبت شده است.',0,$e);
            throw $e;
        }
    }

    public static function toggleActive(PDO $pdo, int $id): ?bool
    {
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT is_active FROM coupons WHERE id=:id FOR UPDATE'); $stmt->execute([':id'=>$id]); $value=$stmt->fetchColumn();
            if ($value === false) { $pdo->rollBack(); return null; }
            $active=(int)$value !== 1; $stmt=$pdo->prepare('UPDATE coupons SET is_active=:active WHERE id=:id'); $stmt->execute([':active'=>$active?1:0,':id'=>$id]);
            $pdo->commit(); return $active;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function deleteIfUnused(PDO $pdo, int $id): string
    {
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT used_count FROM coupons WHERE id=:id FOR UPDATE'); $stmt->execute([':id'=>$id]); $used=$stmt->fetchColumn();
            if ($used === false) { $pdo->rollBack(); return 'not_found'; }
            if ((int)$used > 0) { $pdo->rollBack(); return 'used'; }
            $stmt=$pdo->prepare('DELETE FROM coupons WHERE id=:id'); $stmt->execute([':id'=>$id]); $pdo->commit(); return 'deleted';
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
