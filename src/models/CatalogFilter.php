<?php

declare(strict_types=1);

/** Sanitized, bookmarkable filters for the public catalog. */
final class CatalogFilter
{
    private const PRICE = '(CASE WHEN p.sale_price_toman IS NOT NULL AND p.sale_price_toman > 0 AND p.sale_price_toman < p.price_toman THEN p.sale_price_toman ELSE p.price_toman END)';
    private static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $value)) return null;
        $value = trim($value);
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
        return $length !== false && $length >= 1 && $length <= $max ? $value : null;
    }
    private static function list(mixed $raw, int $maxLength, int $limit): array
    {
        $values = is_array($raw) ? $raw : [$raw]; $out = [];
        foreach ($values as $value) {
            $value = self::text($value, $maxLength);
            if ($value !== null && !in_array($value, $out, true)) $out[] = $value;
            if (count($out) >= $limit) break;
        }
        return $out;
    }
    private static function price(mixed $raw): ?int
    {
        if (!is_string($raw) && !is_int($raw)) return null;
        $value = strtr((string)$raw, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $value = str_replace([' ', "\t", "\n", "\r", ',', '٬', '_'], '', $value);
        if (!preg_match('/\A[0-9]+\z/D', $value)) return null;
        $value = ltrim($value, '0'); $value = $value === '' ? '0' : $value;
        if (strlen($value) > 12) return null;
        return (int)$value;
    }
    public static function parse(array $query, bool $allowCategory = true): array
    {
        $sort = $query['sort'] ?? 'newest';
        if (!is_string($sort) || !in_array($sort, ['newest','popular','cheapest','expensive'], true)) $sort = 'newest';
        $categories = $allowCategory ? self::list($query['category'] ?? [], 180, 20) : [];
        $brands = self::list($query['brand'] ?? [], 160, 30);
        $min = self::price($query['min_price'] ?? null); $max = self::price($query['max_price'] ?? null);
        if ($min !== null && $max !== null && $min > $max) [$min, $max] = [$max, $min];
        $attrs = []; $total = 0;
        if (is_array($query['attr'] ?? null)) foreach ($query['attr'] as $name => $raw) {
            $name = self::text($name, 120); if ($name === null || count($attrs) >= 15 || $total >= 60) continue;
            $values = self::list($raw, 255, min(25, 60 - $total));
            if ($values) { $attrs[$name] = $values; $total += count($values); }
        }
        $inStock = ($query['in_stock'] ?? null) === '1' || ($query['in_stock'] ?? null) === 1;
        $onSale = ($query['on_sale'] ?? null) === '1' || ($query['on_sale'] ?? null) === 1;
        return ['sort'=>$sort, 'categories'=>$categories, 'brands'=>$brands, 'min_price'=>$min, 'max_price'=>$max, 'in_stock'=>$inStock, 'on_sale'=>$onSale, 'attributes'=>$attrs, 'has_active'=>(bool)($categories || $brands || $min !== null || $max !== null || $inStock || $onSale || $attrs)];
    }
    public static function search(?int $categoryId, array $state): array
    {
        $pdo = Database::connection();
        if ($pdo === null) return self::sampleSearch($categoryId, $state);
        $base = ' FROM products p JOIN categories c ON c.id=p.category_id WHERE p.is_active=1 AND c.is_active=1';
        $baseParams = [];
        if ($categoryId !== null) { $base .= ' AND p.category_id=?'; $baseParams[] = $categoryId; }
        $query = static function (string $sql, array $params) use ($pdo): array { $q=$pdo->prepare($sql); $q->execute($params); return $q->fetchAll(PDO::FETCH_ASSOC); };
        $totals = $query('SELECT COUNT(*) AS total, MIN('.self::PRICE.') AS min_price, MAX('.self::PRICE.') AS max_price'.$base, $baseParams)[0];
        $facets = ['price'=>['min'=>$totals['min_price'] === null ? null : (int)$totals['min_price'], 'max'=>$totals['max_price'] === null ? null : (int)$totals['max_price']], 'categories'=>[], 'brands'=>[], 'attributes'=>[]];
        if ($categoryId === null) {
            foreach ($query('SELECT c.slug,c.name,COUNT(*) AS product_count'.$base.' GROUP BY c.id,c.slug,c.name,c.sort_order ORDER BY c.sort_order ASC,c.id ASC', $baseParams) as $r) $facets['categories'][]=['slug'=>$r['slug'],'name'=>$r['name'],'count'=>(int)$r['product_count']];
        }
        foreach ($query("SELECT TRIM(p.brand) AS brand_name, COUNT(*) AS product_count".$base." AND p.brand IS NOT NULL AND TRIM(p.brand) <> '' GROUP BY TRIM(p.brand) ORDER BY product_count DESC, brand_name ASC LIMIT 100", $baseParams) as $r) $facets['brands'][]=['value'=>$r['brand_name'],'count'=>(int)$r['product_count']];
        $attrBase = ' FROM product_attributes pa JOIN products p ON p.id=pa.product_id JOIN categories c ON c.id=p.category_id WHERE p.is_active=1 AND c.is_active=1';
        if ($categoryId !== null) $attrBase .= ' AND p.category_id=?';
        $groups=[];
        foreach ($query("SELECT pa.name,pa.value,COUNT(DISTINCT p.id) AS product_count".$attrBase." AND TRIM(pa.name) <> '' AND TRIM(pa.value) <> '' GROUP BY pa.name,pa.value ORDER BY pa.name ASC,product_count DESC,pa.value ASC LIMIT 1000", $baseParams) as $r) {
            $name=$r['name']; if (!isset($groups[$name]) && count($groups)>=20) continue;
            if (!isset($groups[$name])) $groups[$name]=[];
            if (count($groups[$name])<40) $groups[$name][]=['value'=>$r['value'],'count'=>(int)$r['product_count']];
        }
        foreach ($groups as $name=>$values) $facets['attributes'][]=['name'=>$name,'values'=>$values];
        $where=$base; $params=$baseParams;
        $in = static function (array $values): string { return implode(',', array_fill(0,count($values),'?')); };
        if ($categoryId === null && $state['categories']) { $where.=' AND c.slug IN ('.$in($state['categories']).')'; array_push($params,...$state['categories']); }
        if ($state['brands']) { $where.=" AND TRIM(COALESCE(p.brand,'')) IN (".$in($state['brands']).')'; array_push($params,...$state['brands']); }
        foreach (['min_price'=>'>=', 'max_price'=>'<='] as $key=>$op) if ($state[$key] !== null) { $where.=' AND '.self::PRICE.' '.$op.' ?'; $params[]=$state[$key]; }
        if ($state['in_stock']) $where.=' AND p.stock>0';
        if ($state['on_sale']) $where.=' AND p.sale_price_toman IS NOT NULL AND p.sale_price_toman>0 AND p.sale_price_toman<p.price_toman';
        foreach ($state['attributes'] as $name=>$values) { $where.=' AND EXISTS (SELECT 1 FROM product_attributes pa WHERE pa.product_id=p.id AND pa.name=? AND pa.value IN ('.$in($values).'))'; $params[]=$name; array_push($params,...$values); }
        $orders=['cheapest'=>self::PRICE.' ASC,p.id DESC','expensive'=>self::PRICE.' DESC,p.id DESC','popular'=>'p.is_featured DESC,p.created_at DESC,p.id DESC','newest'=>'p.created_at DESC,p.id DESC'];
        $sql='SELECT p.*,c.slug AS category_slug,c.name AS category_name,(SELECT pi.path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.sort_order ASC,pi.id ASC LIMIT 1) AS image'.$where.' ORDER BY '.($orders[$state['sort']] ?? $orders['newest']);
        return ['products'=>$query($sql,$params), 'base_total'=>(int)$totals['total'], 'facets'=>$facets];
    }
    private static function effectivePrice(array $row): int
    {
        if (function_exists('final_price')) return final_price($row);
        $p=(int)($row['price_toman']??0); $s=(int)($row['sale_price_toman']??0); return $s>0 && $s<$p ? $s : $p;
    }
    private static function sampleSearch(?int $categoryId, array $state): array
    {
        $all=class_exists('SampleData') ? SampleData::products() : [];
        $activeCategories=[]; if (class_exists('SampleData')) foreach (SampleData::categories() as $c) if ((int)($c['is_active']??1)===1) $activeCategories[(int)$c['id']]=$c;
        $base=array_values(array_filter($all,static fn($p)=>(int)($p['is_active']??0)===1 && isset($activeCategories[(int)$p['category_id']]) && ($categoryId===null || (int)$p['category_id']===$categoryId)));
        $prices=array_map([self::class,'effectivePrice'],$base); $categories=[]; $brands=[];
        foreach ($base as $p) { $slug=(string)($p['category_slug']??''); if ($categoryId===null) { if (!isset($categories[$slug])) $categories[$slug]=['slug'=>$slug,'name'=>$p['category_name']??$slug,'count'=>0,'sort'=>(int)($activeCategories[(int)$p['category_id']]['sort_order']??0),'id'=>(int)$p['category_id']]; $categories[$slug]['count']++; } $brand=trim((string)($p['brand']??'')); if ($brand!=='') $brands[$brand]=($brands[$brand]??0)+1; }
        $categories=array_values($categories); usort($categories,static fn($a,$b)=>[$a['sort'],$a['id']]<=>[$b['sort'],$b['id']]); foreach ($categories as &$c) { unset($c['sort'],$c['id']); } unset($c);
        $brandRows=[]; foreach ($brands as $name=>$count) $brandRows[]=['value'=>(string)$name,'count'=>$count]; usort($brandRows,static fn($a,$b)=>($b['count']<=>$a['count']) ?: strcmp($a['value'],$b['value']));
        $products=array_values(array_filter($base,static function($p) use($categoryId,$state) { $price=self::effectivePrice($p); $sale=(int)($p['sale_price_toman']??0); return !$state['attributes'] && ($categoryId!==null || !$state['categories'] || in_array($p['category_slug'],$state['categories'],true)) && (!$state['brands'] || in_array(trim((string)($p['brand']??'')),$state['brands'],true)) && ($state['min_price']===null || $price >= $state['min_price']) && ($state['max_price']===null || $price <= $state['max_price']) && (!$state['in_stock'] || (int)($p['stock']??0)>0) && (!$state['on_sale'] || ($sale>0 && $sale<(int)$p['price_toman'])); }));
        usort($products,static function($a,$b) use($state) { $sort=$state['sort']; if ($sort==='cheapest' || $sort==='expensive') { $cmp=self::effectivePrice($a)<=>self::effectivePrice($b); if ($cmp) return $sort==='cheapest'?$cmp:-$cmp; } if ($sort==='popular' && (int)($a['is_featured']??0)!==(int)($b['is_featured']??0)) return (int)$b['is_featured']<=>(int)$a['is_featured']; if ($sort==='newest'||$sort==='popular') { $cmp=strcmp((string)($b['created_at']??''),(string)($a['created_at']??'')); if ($cmp) return $cmp; } return (int)$b['id']<=>(int)$a['id']; });
        return ['products'=>$products,'base_total'=>count($base),'facets'=>['price'=>['min'=>$prices ? min($prices):null,'max'=>$prices ? max($prices):null],'categories'=>$categories,'brands'=>array_slice($brandRows,0,100),'attributes'=>[]]];
    }
    private static function params(array $state): array
    {
        $p=[]; if ($state['sort']!=='newest') $p['sort']=$state['sort'];
        foreach (['categories'=>'category','brands'=>'brand','attributes'=>'attr'] as $key=>$name) if ($state[$key]) $p[$name]=$state[$key];
        foreach (['min_price','max_price'] as $key) if ($state[$key]!==null) $p[$key]=$state[$key];
        foreach (['in_stock','on_sale'] as $key) if ($state[$key]) $p[$key]='1';
        return $p;
    }
    public static function buildUrl(string $basePath, array $state): string { $q=http_build_query(self::params($state),'','&',PHP_QUERY_RFC3986); return $basePath.($q!==''?'?'.$q:''); }
    public static function clearUrl(string $basePath, array $state): string { return self::buildUrl($basePath, self::parse(['sort'=>$state['sort']])); }
    public static function hiddenInputs(array $state, array $exclude=[]): array
    {
        $out=[]; foreach (self::params($state) as $name=>$value) { if (in_array($name,$exclude,true)) continue; if ($name==='attr') { foreach ($value as $key=>$values) foreach ($values as $v) $out[]=['name'=>'attr['.$key.'][]','value'=>(string)$v]; } elseif (is_array($value)) { foreach ($value as $v) $out[]=['name'=>$name.'[]','value'=>(string)$v]; } else $out[]=['name'=>$name,'value'=>(string)$value]; } return $out;
    }
    public static function activeChips(string $basePath, array $state, array $facets): array
    {
        $out=[]; $add=static function(string $label,array $s) use (&$out,$basePath): void { $out[]=['label'=>$label,'remove_url'=>self::buildUrl($basePath,$s),'remove_aria'=>'حذف فیلتر '.$label]; };
        foreach ($state['categories'] as $slug) { $name=$slug; foreach ($facets['categories'] as $c) if ($c['slug']===$slug) { $name=$c['name']; break; } $s=$state; $s['categories']=array_values(array_diff($s['categories'],[$slug])); $add('دسته: '.$name,$s); }
        foreach ($state['brands'] as $brand) { $s=$state; $s['brands']=array_values(array_diff($s['brands'],[$brand])); $add('برند: '.$brand,$s); }
        if ($state['min_price']!==null || $state['max_price']!==null) { $format=static function(int $n): string { $v=number_format($n); return function_exists('fa_num') ? (string)fa_num($v) : strtr($v,['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']); }; $min=$state['min_price']; $max=$state['max_price']; $label=$min!==null && $max!==null ? $format($min).' تا '.$format($max) : ($min!==null ? 'از '.$format($min) : 'تا '.$format($max)); $s=$state; $s['min_price']=$s['max_price']=null; $add('قیمت: '.$label.' تومان',$s); }
        foreach (['in_stock'=>'فقط موجود','on_sale'=>'فقط تخفیف‌دار'] as $key=>$label) if ($state[$key]) { $s=$state; $s[$key]=false; $add($label,$s); }
        foreach ($state['attributes'] as $name=>$values) foreach ($values as $value) { $s=$state; $s['attributes'][$name]=array_values(array_diff($values,[$value])); if (!$s['attributes'][$name]) unset($s['attributes'][$name]); $add($name.': '.$value,$s); }
        return $out;
    }
}
