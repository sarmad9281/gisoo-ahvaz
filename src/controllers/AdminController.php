<?php

declare(strict_types=1);

/** Independent Phase 4A admin authentication and the four approved settings only. */
final class AdminController extends Controller
{
    private const IDLE_SECONDS = 1800;
    private const ABSOLUTE_SECONDS = 28800;

    public function login(): void
    {
        $this->privateHeaders();
        $config = $this->adminConfig();
        if ($config === null) {
            $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return;
        }
        if ($this->isAuthenticated($config)) {
            redirect('/admin');
        }
        $notice = is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null;
        unset($_SESSION['_admin_notice']);
        $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => true, 'notice' => $notice]);
    }

    public function authenticate(): void
    {
        $this->privateHeaders();
        $config = $this->adminConfig();
        if ($config === null) {
            $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return;
        }
        if (!admin_csrf_verify()) {
            $this->renderPage('login', [
                'title' => 'ورود مدیر | گیسو بیوتی', 'configured' => true,
                'notice' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی و دوباره تلاش کنید.',
            ], 419);
            return;
        }

        $usernameRaw = $_POST['username'] ?? null;
        $passwordRaw = $_POST['password'] ?? null;
        $username = is_string($usernameRaw) ? substr(trim($usernameRaw), 0, 128) : '';
        $password = is_string($passwordRaw) ? $passwordRaw : '';
        try {
            $rateKeys = $this->rateKeys($username);
            if (AuthRateLimit::isBlocked('admin_login', $rateKeys)) {
                $this->loginError('تعداد تلاش‌های ورود زیاد است. کمی بعد دوباره تلاش کنید.', 429);
                return;
            }
            $validUser = hash_equals($config['username'], $username);
            $validPassword = strlen($password) <= 1024
                && password_verify(substr($password, 0, 1024), $config['password_hash']);
            if (!$validUser || !$validPassword) {
                AuthRateLimit::recordFailure('admin_login', $rateKeys);
                $blocked = AuthRateLimit::isBlocked('admin_login', $rateKeys);
                $this->loginError(
                    $blocked ? 'تعداد تلاش‌های ورود زیاد است. کمی بعد دوباره تلاش کنید.' : 'نام کاربری یا گذرواژه نادرست است.',
                    $blocked ? 429 : 401
                );
                return;
            }
            // Clear only this username bucket; resetting the shared IP bucket on a successful
            // login would let an attacker bypass IP throttling by signing in as the admin.
            AuthRateLimit::clear('admin_login', [$rateKeys[0]]);
        } catch (Throwable $exception) {
            error_log('Admin login storage unavailable (' . get_class($exception) . ').');
            $this->loginError('ورود امن موقتاً در دسترس نیست. کمی بعد دوباره تلاش کنید.', 503);
            return;
        }

        if (!Cart::regenerateSessionIdPreservingGuestCart()) {
            $this->loginError('ساخت نشست امن انجام نشد. دوباره تلاش کنید.', 503);
            return;
        }
        unset($_SESSION['_admin_csrf_token'], $_SESSION['_admin_notice']);
        $now = time();
        $_SESSION['admin_authenticated'] = true;
        $_SESSION['admin_identity'] = $config['fingerprint'];
        $_SESSION['admin_started_at'] = $now;
        $_SESSION['admin_last_activity'] = $now;
        admin_csrf_token();
        redirect('/admin');
    }

    public function logout(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        if (!admin_csrf_verify()) {
            $this->renderPage('dashboard', [
                'title' => 'پنل مدیریت | گیسو بیوتی', 'notice' => 'درخواست خروج نامعتبر است؛ صفحه را تازه‌سازی کنید.',
            ], 419);
            return;
        }
        $this->clearAdminSession();
        if (!Cart::regenerateSessionIdPreservingGuestCart()) {
            $this->renderPage('unavailable', ['title' => 'سرویس موقتاً در دسترس نیست | گیسو بیوتی'], 503);
            return;
        }
        unset($_SESSION['_admin_csrf_token']);
        $_SESSION['_admin_notice'] = 'از پنل مدیریت خارج شدید.';
        admin_csrf_token();
        redirect('/admin/login');
    }

    public function dashboard(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        $notice = is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null;
        unset($_SESSION['_admin_notice']);
        $this->renderPage('dashboard', ['title' => 'پنل مدیریت | گیسو بیوتی', 'notice' => $notice]);
    }

    public function settings(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        try {
            $this->renderSettings(AdminSettings::current(), [], 200);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin settings read failed.');
        }
    }

    public function saveSettings(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        if (!admin_csrf_verify()) {
            try {
                $this->renderSettings(AdminSettings::current(), ['_form' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'], 419);
            } catch (Throwable $exception) {
                $this->unavailable($exception, 'Admin settings CSRF response failed.');
            }
            return;
        }
        try {
            AdminSettings::save($_POST);
            $_SESSION['_admin_notice'] = 'تنظیمات ذخیره شد. فروش در این نسخه همچنان بسته است.';
            redirect('/admin/settings');
        } catch (AdminSettingsValidationException $exception) {
            try {
                $this->renderSettings(AdminSettings::current(), $exception->errors, 422, $_POST);
            } catch (Throwable $readException) {
                $this->unavailable($readException, 'Admin settings validation response failed.');
            }
        } catch (AdminSettingsCardChangeBlockedException $exception) {
            try {
                $this->renderSettings(AdminSettings::current(), ['card_action' => $exception->getMessage()], 409, $_POST);
            } catch (Throwable $readException) {
                $this->unavailable($readException, 'Admin card guard response failed.');
            }
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin settings transaction failed.');
        }
    }

    /** Phase 4B catalogue entry points; all remain behind the existing admin session and CSRF boundary. */
    public function products(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $pdo = Database::connection(); if ($pdo === null) throw new RuntimeException('DB unavailable');
            $q = trim(substr((string)($_GET['q'] ?? ''), 0, 100));
            $page = max(1, min(100000, (int)($_GET['page'] ?? 1))); $size = 20; $like = '%' . $q . '%';
            $count = $pdo->prepare('SELECT COUNT(*) FROM products p JOIN categories c ON c.id=p.category_id WHERE p.name LIKE :name_q OR p.sku LIKE :sku_q OR p.brand LIKE :brand_q');
            $count->execute([':name_q'=>$like,':sku_q'=>$like,':brand_q'=>$like]); $total=(int)$count->fetchColumn();
            $stmt=$pdo->prepare('SELECT p.id,p.name,p.sku,p.slug,p.stock,p.is_active,p.inventory_version,c.name category_name FROM products p JOIN categories c ON c.id=p.category_id WHERE p.name LIKE :name_q OR p.sku LIKE :sku_q OR p.brand LIKE :brand_q ORDER BY p.id DESC LIMIT :lim OFFSET :off');
            $stmt->bindValue(':name_q',$like);$stmt->bindValue(':sku_q',$like);$stmt->bindValue(':brand_q',$like); $stmt->bindValue(':lim',$size,PDO::PARAM_INT); $stmt->bindValue(':off',($page-1)*$size,PDO::PARAM_INT); $stmt->execute();
            $this->renderPage('catalog-list',['title'=>'محصولات | پنل مدیریت','rows'=>$stmt->fetchAll(),'kind'=>'products','q'=>$q,'page'=>$page,'pages'=>max(1,(int)ceil($total/$size))]);
        } catch(Throwable $e){$this->unavailable($e,'Admin product listing unavailable');}
    }

    public function productForm(string $id='0'): void
    {
        $this->privateHeaders(); if(!$this->requireAdmin())return;
        try{$pdo=Database::connection();if($pdo===null)throw new RuntimeException('DB unavailable');
            $row=['id'=>0,'name'=>'','category_id'=>'','brand'=>'','description'=>'','price_toman'=>'','sale_price_toman'=>'','stock'=>0,'is_active'=>1,'sku'=>'','inventory_version'=>0];
            if((int)$id>0){$s=$pdo->prepare('SELECT * FROM products WHERE id=:id');$s->execute([':id'=>(int)$id]);$row=$s->fetch();if(!$row){http_response_code(404);return;}}
            $cats=$pdo->query('SELECT id,name,is_active FROM categories ORDER BY name')->fetchAll();
            $this->renderPage('product-form',['title'=>'ویرایش محصول | پنل مدیریت','row'=>$row,'categories'=>$cats,'error'=>null]);
        }catch(Throwable $e){$this->unavailable($e,'Admin product form unavailable');}
    }

    public function saveProduct(): void
    {
        $this->privateHeaders();if(!$this->requireAdmin())return;
        if(!admin_csrf_verify()){http_response_code(419);echo 'درخواست نامعتبر است.';return;}
        foreach (['id','name','sku','category_id','price_toman','sale_price_toman','stock','inventory_version','brand','description'] as $field) {
            if (isset($_POST[$field]) && !is_scalar($_POST[$field])) { $_SESSION['_admin_notice']='دادهٔ ارسالی نامعتبر است.'; redirect('/admin/products'); return; }
        }
        $idRaw=(string)($_POST['id']??'0');$categoryRaw=(string)($_POST['category_id']??'');$versionRaw=(string)($_POST['inventory_version']??'');
        if(!ctype_digit($idRaw)||!ctype_digit($categoryRaw)||($idRaw!=='0'&&!ctype_digit($versionRaw))){$_SESSION['_admin_notice']='شناسه یا نسخهٔ محصول نامعتبر است.';redirect('/admin/products');return;}
        $id=(int)$idRaw;$name=trim((string)($_POST['name']??''));$sku=trim((string)($_POST['sku']??''));$category=(int)$categoryRaw;
        $price=filter_var($_POST['price_toman']??null,FILTER_VALIDATE_INT);$sale=trim((string)($_POST['sale_price_toman']??''));$stock=filter_var($_POST['stock']??null,FILTER_VALIDATE_INT);$active=isset($_POST['is_active'])?1:0;
        if($id<0||$name===''||strlen($name)>880||$sku===''||strlen($sku)>80||$category<1||$price===false||$price<0||$stock===false||$stock<0||($sale!==''&&(!ctype_digit($sale)|| (int)$sale<0||(int)$sale>(int)$price))){$_SESSION['_admin_notice']='فیلدهای محصول نامعتبر هستند؛ قیمت و موجودی باید عدد نامنفی باشند.';redirect('/admin/products');return;}
        try{$pdo=Database::connection();if($pdo===null)throw new RuntimeException('DB unavailable');
            if($id===0){$base=strtolower(preg_replace('/[^a-z0-9]+/','-',iconv('UTF-8','ASCII//TRANSLIT',$sku)?:$sku)??'');$slug=trim($base,'-');if($slug==='')$slug='item-'.bin2hex(random_bytes(5));
                $s=$pdo->prepare('INSERT INTO products(category_id,name,slug,sku,brand,description,price_toman,sale_price_toman,stock,is_active) VALUES(:cat,:name,:slug,:sku,:brand,:desc,:price,:sale,:stock,:active)');
                $s->execute([':cat'=>$category,':name'=>$name,':slug'=>substr($slug,0,220),':sku'=>$sku,':brand'=>substr((string)($_POST['brand']??''),0,160),':desc'=>substr((string)($_POST['description']??''),0,20000),':price'=>$price,':sale'=>$sale===''?null:(int)$sale,':stock'=>$stock,':active'=>$active]);
            }else{$pdo->beginTransaction();$old=$pdo->prepare('SELECT inventory_version FROM products WHERE id=:id FOR UPDATE');$old->execute([':id'=>$id]);$version=$old->fetchColumn();if($version===false)throw new RuntimeException('Product missing');
                $submitted=(int)($_POST['inventory_version']??-1);if((int)$version!==$submitted){$pdo->rollBack();$_SESSION['_admin_notice']='تعارض ویرایش: محصول توسط مدیر دیگری تغییر کرده است؛ صفحه را تازه کنید.';redirect('/admin/products');return;}
                $s=$pdo->prepare('UPDATE products SET category_id=:cat,name=:name,sku=:sku,brand=:brand,description=:desc,price_toman=:price,sale_price_toman=:sale,stock=:stock,is_active=:active,inventory_version=inventory_version+1 WHERE id=:id AND inventory_version=:version');
                $s->execute([':cat'=>$category,':name'=>$name,':sku'=>$sku,':brand'=>substr((string)($_POST['brand']??''),0,160),':desc'=>substr((string)($_POST['description']??''),0,20000),':price'=>$price,':sale'=>$sale===''?null:(int)$sale,':stock'=>$stock,':active'=>$active,':id'=>$id,':version'=>$submitted]);if($s->rowCount()!==1){$pdo->rollBack();$_SESSION['_admin_notice']='تعارض ویرایش؛ تغییرات ذخیره نشد.';redirect('/admin/products');return;}$pdo->commit();
            }
            $_SESSION['_admin_notice']='محصول ذخیره شد. مدیریت تصویر اصلی در این نسخه به‌دلیل نبود encoder امن غیرفعال است.';redirect('/admin/products');
        }catch(Throwable $e){if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();$msg=(string)$e->getCode()==='23000'?'SKU یا شناسهٔ یکتا تکراری است یا دسته معتبر نیست.':'ذخیره انجام نشد؛ ورودی را بررسی کنید.';$_SESSION['_admin_notice']=$msg;redirect('/admin/products');}
    }

    public function categories(): void
    {
        $this->privateHeaders();if(!$this->requireAdmin())return;
        try{$pdo=Database::connection();if($pdo===null)throw new RuntimeException('DB unavailable');$rows=$pdo->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) product_count FROM categories c ORDER BY c.sort_order,c.id')->fetchAll();$this->renderPage('catalog-list',['title'=>'دسته‌ها | پنل مدیریت','rows'=>$rows,'kind'=>'categories','q'=>'','page'=>1,'pages'=>1]);}catch(Throwable $e){$this->unavailable($e,'Admin categories unavailable');}
    }

    public function categoryForm(string $id='0'): void
    {
        $this->privateHeaders();if(!$this->requireAdmin())return;$row=['id'=>0,'name'=>'','description'=>'','is_active'=>1];
        try{$pdo=Database::connection();if($pdo===null)throw new RuntimeException('DB unavailable');if((int)$id){$s=$pdo->prepare('SELECT * FROM categories WHERE id=:id');$s->execute([':id'=>(int)$id]);$row=$s->fetch();if(!$row){http_response_code(404);return;}}$this->renderPage('category-form',['title'=>'دسته | پنل مدیریت','row'=>$row]);}catch(Throwable $e){$this->unavailable($e,'Admin category form unavailable');}
    }

    public function saveCategory(): void
    {
        $this->privateHeaders();if(!$this->requireAdmin())return;if(!admin_csrf_verify()){http_response_code(419);echo 'درخواست نامعتبر است.';return;}
        foreach (['id','name','description'] as $field) { if(isset($_POST[$field])&&!is_scalar($_POST[$field])) { $_SESSION['_admin_notice']='دادهٔ ارسالی نامعتبر است.'; redirect('/admin/categories'); return; } }
        $idRaw=(string)($_POST['id']??'0');if(!ctype_digit($idRaw)){$_SESSION['_admin_notice']='شناسهٔ دسته نامعتبر است.';redirect('/admin/categories');return;}
        $id=(int)$idRaw;$name=trim((string)($_POST['name']??''));$desc=substr((string)($_POST['description']??''),0,10000);$active=isset($_POST['is_active'])?1:0;
        if($id<0||$name===''||strlen($name)>640){$_SESSION['_admin_notice']='نام دسته نامعتبر است.';redirect('/admin/categories');return;}
        try{$pdo=Database::connection();if($pdo===null)throw new RuntimeException('DB unavailable');if($id){$s=$pdo->prepare('UPDATE categories SET name=:name,description=:description,is_active=:active WHERE id=:id');$s->execute([':name'=>$name,':description'=>$desc,':active'=>$active,':id'=>$id]);}else{$slug=strtolower(preg_replace('/[^a-z0-9]+/','-',iconv('UTF-8','ASCII//TRANSLIT',$name)?:'' )??'');$slug=trim($slug,'-')?:'category-'.bin2hex(random_bytes(5));$s=$pdo->prepare('INSERT INTO categories(name,slug,description,is_active) VALUES(:name,:slug,:description,:active)');$s->execute([':name'=>$name,':slug'=>substr($slug,0,170),':description'=>$desc,':active'=>$active]);}$_SESSION['_admin_notice']='دسته ذخیره شد؛ slug پس از ساخت تغییرناپذیر است.';}
        catch(Throwable $e){$_SESSION['_admin_notice']='ذخیره انجام نشد؛ احتمالاً slug تکراری است.';}redirect('/admin/categories');
    }

    private function requireAdmin(): bool
    {
        $config = $this->adminConfig();
        if ($config === null) {
            $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return false;
        }
        if (!$this->isAuthenticated($config)) {
            redirect('/admin/login');
        }
        return true;
    }

    /** @return array{username:string,password_hash:string,fingerprint:string}|null */
    private function adminConfig(): ?array
    {
        $username = config('admin.username', '');
        $hash = config('admin.password_hash', '');
        if (!is_string($username) || !is_string($hash)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,79}$/D', $username) !== 1
            || strlen($hash) < 20 || strlen($hash) > 255) {
            $this->clearAdminSession();
            return null;
        }
        $info = password_get_info($hash);
        if (!is_array($info) || !is_string($info['algoName'] ?? null) || ($info['algoName'] ?? 'unknown') === 'unknown') {
            $this->clearAdminSession();
            return null;
        }
        return [
            'username' => $username,
            'password_hash' => $hash,
            'fingerprint' => hash('sha256', $username . "\0" . $hash),
        ];
    }

    private function isAuthenticated(array $config): bool
    {
        if (($_SESSION['admin_authenticated'] ?? null) !== true) {
            return false;
        }
        $identity = $_SESSION['admin_identity'] ?? null;
        $started = filter_var($_SESSION['admin_started_at'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $last = filter_var($_SESSION['admin_last_activity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $now = time();
        if (!is_string($identity) || $started === false || $last === false
            || (int) $started > $now || (int) $last > $now || (int) $last < (int) $started
            || $now - (int) $started >= self::ABSOLUTE_SECONDS
            || $now - (int) $last >= self::IDLE_SECONDS
            || !hash_equals($config['fingerprint'], $identity)) {
            $this->clearAdminSession();
            $_SESSION['_admin_notice'] = 'نشست مدیر منقضی شده یا پیکربندی تغییر کرده است؛ دوباره وارد شوید.';
            return false;
        }
        $_SESSION['admin_last_activity'] = $now;
        return true;
    }

    /** @return list<string> */
    private function rateKeys(string $username): array
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new RuntimeException('Admin login requires a valid direct peer address.');
        }
        return array_values(array_unique([
            AuthRateLimit::fingerprint('admin_username', strtolower($username)),
            AuthRateLimit::fingerprint('admin_ip', $ip),
        ]));
    }

    private function loginError(string $notice, int $status): void
    {
        $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => true, 'notice' => $notice], $status);
    }

    /** @param array<string,mixed> $values @param array<string,string> $errors @param array<string,mixed> $old */
    private function renderSettings(array $values, array $errors, int $status, array $old = []): void
    {
        $this->renderPage('settings', [
            'title' => 'تنظیمات پرداخت و ارسال | گیسو بیوتی',
            'notice' => is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null,
            'errors' => $errors,
            'cardMasked' => AdminSettings::maskedCard($values['card_number'] ?? ''),
            'cardConfigured' => AdminSettings::cardPairConfigured($values['card_number'] ?? '', $values['card_owner'] ?? ''),
            'currentCardOwner' => is_string($values['card_owner'] ?? null) ? $values['card_owner'] : '',
            'cardAction' => ($old['card_action'] ?? null) === 'replace' ? 'replace' : 'keep',
            'shippingAhvaz' => $this->postedDisplay($old, 'shipping_ahvaz_cost', $values['shipping_ahvaz_cost'] ?? ''),
            'shippingPost' => $this->postedDisplay($old, 'shipping_post_cost', $values['shipping_post_cost'] ?? ''),
        ], $status);
    }

    private function postedDisplay(array $old, string $key, mixed $fallback): string
    {
        if (isset($old[$key]) && is_string($old[$key])) {
            return substr($old[$key], 0, 20);
        }
        return is_scalar($fallback) ? (string) $fallback : '';
    }

    private function renderPage(string $page, array $data, int $status = 200): void
    {
        http_response_code($status);
        extract($data, EXTR_SKIP);
        $file = __DIR__ . '/../views/admin/' . $page . '.php';
        if (!is_file($file)) {
            http_response_code(500);
            echo 'خطای داخلی سرور';
            return;
        }
        require __DIR__ . '/../views/layouts/admin.php';
    }

    private function privateHeaders(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
    }

    private function clearAdminSession(): void
    {
        unset($_SESSION['admin_authenticated'], $_SESSION['admin_identity'], $_SESSION['admin_started_at'], $_SESSION['admin_last_activity']);
    }

    private function unavailable(Throwable $exception, string $context): void
    {
        error_log($context . ' (' . get_class($exception) . ').');
        $this->privateHeaders();
        $this->renderPage('unavailable', ['title' => 'سرویس موقتاً در دسترس نیست | گیسو بیوتی'], 503);
    }
}
