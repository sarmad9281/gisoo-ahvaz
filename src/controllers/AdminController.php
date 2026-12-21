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

    public function orders(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $filter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : 'all';
            if (!in_array($filter, ['all','review','awaiting_payment','processing','shipped','completed','cancelled'], true)) $filter = 'all';
            $q = is_string($_GET['q'] ?? null) ? trim(Checkout::normalizeDigits(substr($_GET['q'], 0, 480))) : '';
            $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 1;
            $filterCounts = [];
            try { $pdo = Database::connection(); if ($pdo) $filterCounts = AdminManagement::orderFilterCounts($pdo); } catch (Throwable) {}
            $this->renderPage('orders-list', ['title'=>'مدیریت سفارش‌ها', 'orderPage'=>Order::pageForAdmin($filter, $q, (int)$page), 'filter'=>$filter, 'query'=>$q, 'filterCounts'=>$filterCounts]);
        } catch (Throwable $e) { $this->unavailable($e, 'Orders lookup failed'); }
    }

    public function orderDetail(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $order = $id ? Order::findByIdForAdmin((int)$id) : null;
            if (!$order) { http_response_code(404); echo 'سفارش پیدا نشد.'; return; }
            $notice = $_SESSION['_admin_notice'] ?? null; unset($_SESSION['_admin_notice']);
            $this->renderPage('order-detail', ['title'=>'جزئیات سفارش', 'order'=>$order, 'notice'=>$notice]);
        } catch (Throwable $e) { $this->unavailable($e, 'Order lookup failed'); }
    }

    public function orderReceipt(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $order = $id ? Order::findByIdForAdmin((int)$id) : null;
            $name = $order['payment_receipt_image'] ?? null;
            $path = is_string($name) ? ReceiptStorage::resolvePath($name) : null;
            if (!$path) { http_response_code(404); echo 'رسید پیدا نشد.'; return; }
            ReceiptStorage::send($path);
        } catch (Throwable $e) { $this->unavailable($e, 'Receipt lookup failed'); }
    }

    public function reviewOrderPayment(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); return; }
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        try {
            $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
            $reason = is_string($_POST['reject_reason'] ?? null) ? $_POST['reject_reason'] : '';
            OrderManagement::review((int)$id, $action, $reason);
            $_SESSION['_admin_notice'] = 'وضعیت پرداخت ثبت شد.';
        } catch (DomainException $e) { $_SESSION['_admin_notice'] = $e->getMessage(); }
        catch (Throwable $e) { $this->unavailable($e, 'Payment review failed'); return; }
        redirect('/admin/orders/' . $id);
    }

    public function updateOrderStatus(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); return; }
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        try {
            $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
            OrderManagement::changeStatus((int)$id, $status);
            $_SESSION['_admin_notice'] = 'وضعیت سفارش تغییر کرد.';
        } catch (DomainException $e) { $_SESSION['_admin_notice'] = $e->getMessage(); }
        catch (Throwable $e) { $this->unavailable($e, 'Order status update failed'); return; }
        redirect('/admin/orders/' . $id);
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
            $_SESSION['_admin_notice'] = 'تنظیمات ذخیره شد.';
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

    public function coupons(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $notice=is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null; unset($_SESSION['_admin_notice']);
            $this->renderPage('coupons-list',['title'=>'کدهای تخفیف','coupons'=>Coupon::all($pdo),'notice'=>$notice]);
        } catch (Throwable $e) { $this->unavailable($e,'Coupons unavailable'); }
    }

    public function couponForm(string $rawId='0'): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($id === false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $coupon=(int)$id ? Coupon::findById($pdo,(int)$id) : ['id'=>0,'code'=>'','type'=>'percent','value'=>'','min_order_toman'=>0,'max_uses'=>null,'starts_at'=>null,'ends_at'=>null,'is_active'=>1,'used_count'=>0];
            if (!$coupon) { http_response_code(404); return; }
            $notice=is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null; unset($_SESSION['_admin_notice']);
            $this->renderPage('coupon-form',['title'=>'کد تخفیف','coupon'=>$coupon,'notice'=>$notice,'serverNow'=>Coupon::serverNow($pdo)]);
        } catch (Throwable $e) { $this->unavailable($e,'Coupon form unavailable'); }
    }

    public function saveCoupon(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($_POST['id'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($id === false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            Coupon::save($pdo,$_POST); $_SESSION['_admin_notice']='کد تخفیف ذخیره شد.'; redirect('/admin/coupons');
        } catch (DomainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); redirect('/admin/coupons/' . ($id ? $id : 'new')); }
        catch (Throwable $e) { $this->unavailable($e,'Coupon save failed'); }
    }

    public function toggleCouponActive(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $active=Coupon::toggleActive($pdo,(int)$id); if ($active === null) { http_response_code(404); return; }
            $_SESSION['_admin_notice']=$active ? 'کد فعال شد.' : 'کد غیرفعال شد.'; redirect('/admin/coupons');
        } catch (Throwable $e) { $this->unavailable($e,'Coupon toggle failed'); }
    }

    public function deleteCoupon(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $result=Coupon::deleteIfUnused($pdo,(int)$id); if ($result === 'not_found') { http_response_code(404); return; }
            $_SESSION['_admin_notice']=$result === 'used' ? 'کد استفاده‌شده قابل حذف نیست.' : 'کد تخفیف حذف شد.'; redirect('/admin/coupons');
        } catch (Throwable $e) { $this->unavailable($e,'Coupon deletion failed'); }
    }

    public function homepage(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $tab=$_GET['tab']??'banners'; if ($tab === 'deals') redirect('/admin/deals'); if (!is_string($tab) || !in_array($tab,['banners','highlights'],true)) $tab='banners';
            $rows=match($tab) { 'highlights'=>HomepageAdmin::allHighlights($pdo), default=>HomepageAdmin::allBanners($pdo) };
            $notice=$_SESSION['_admin_notice']??null; unset($_SESSION['_admin_notice']);
            $this->renderPage('homepage',compact('tab','rows','notice')+['title'=>'محتوای صفحه اصلی']);
        } catch (Throwable $e) { $this->unavailable($e,'Homepage unavailable'); }
    }
    public function legacyDealRedirect(string $id=''): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !admin_csrf_verify()) { http_response_code(419); return; }
        redirect('/admin/deals');
    }
    public function deals(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $rows=HomepageAdmin::allDeals($pdo); $brands=HomepageAdmin::allBrands($pdo);
            $notice=$_SESSION['_admin_notice']??null; unset($_SESSION['_admin_notice']);
            $this->renderPage('deals',compact('rows','brands','notice')+['title'=>'تخفیف ویژه']);
        } catch (Throwable $e) { $this->unavailable($e,'Deals unavailable'); }
    }
    public function brandForm(string $rawId='0'): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]); if ($id===false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $item=$id ? HomepageAdmin::findBanner($pdo,$id) : ['id'=>0,'title'=>'','link'=>'','image'=>'','sort_order'=>0,'is_active'=>1];
            if (!$item || ($id && $item['position']!=='brands')) { http_response_code(404); return; }
            $notice=$_SESSION['_admin_notice']??null; unset($_SESSION['_admin_notice']);
            $this->renderPage('brand-form',compact('item','notice')+['title'=>'برند']);
        } catch (Throwable $e) { $this->unavailable($e,'Brand form unavailable'); }
    }
    public function saveBrand(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); return; }
        $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]); if ($id===false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            if ($id) { $old=HomepageAdmin::findBanner($pdo,$id); if (!$old || $old['position']!=='brands') { http_response_code(404); return; } }
            HomepageAdmin::saveBanner($pdo,array_replace($_POST,['position'=>'brands','subtitle'=>'','starts_at'=>'','ends_at'=>'']),$this->homepageUpload('image',false));
            $_SESSION['_admin_notice']='برند ذخیره شد.'; redirect('/admin/deals');
        } catch (DomainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); redirect('/admin/deals/brands/'.($id?:'new')); }
        catch (Throwable $e) { $this->unavailable($e,'Brand save failed'); }
    }
    private function brandAction(string $action,string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $item=HomepageAdmin::findBanner($pdo,$id); if (!$item || $item['position']!=='brands') { http_response_code(404); return; }
            $method=$action==='toggle'?'toggleBanner':'deleteBanner'; HomepageAdmin::$method($pdo,(int)$id);
            $_SESSION['_admin_notice']='تغییرات انجام شد.'; redirect('/admin/deals');
        } catch (Throwable $e) { $this->unavailable($e,'Brand action failed'); }
    }
    public function toggleBrand(string $id): void { $this->brandAction('toggle',$id); }
    public function deleteBrand(string $id): void { $this->brandAction('delete',$id); }
    private function homepageForm(string $type,string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]); if ($id===false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $defaults=['id'=>0,'title'=>'','subtitle'=>'','link'=>'','position'=>'hero','sort_order'=>0,'is_active'=>1,'starts_at'=>null,'ends_at'=>null,'product_id'=>0];
            $item=$id ? match($type) { 'banners'=>HomepageAdmin::findBanner($pdo,$id), 'highlights'=>HomepageAdmin::findHighlight($pdo,$id), 'deals'=>HomepageAdmin::findDeal($pdo,$id) } : $defaults;
            if (!$item) { http_response_code(404); return; }
            $notice=$_SESSION['_admin_notice']??null; unset($_SESSION['_admin_notice']);
            $data=['title'=>'محتوای صفحه اصلی','item'=>$item,'notice'=>$notice,'serverNow'=>HomepageAdmin::serverNow($pdo),'stories'=>$type==='highlights' && $id ? HomepageAdmin::storiesForHighlight($pdo,$id) : [],'products'=>$type==='deals' ? HomepageAdmin::productOptionsForDeals($pdo) : []];
            $this->renderPage(match($type) { 'banners'=>'homepage-banner-form','highlights'=>'homepage-highlight-form','deals'=>'homepage-deal-form' },$data);
        } catch (Throwable $e) { $this->unavailable($e,'Homepage form unavailable'); }
    }
    public function bannerForm(string $id='0'): void { $this->homepageForm('banners',$id); }
    public function highlightForm(string $id='0'): void { $this->homepageForm('highlights',$id); }
    public function dealForm(string $id='0'): void { $this->homepageForm('deals',$id); }
    private function homepageUpload(string $key,bool $required): ?string
    {
        $file=$_FILES[$key]??null;
        if ($file===null || (is_array($file) && ($file['error']??null)===UPLOAD_ERR_NO_FILE)) { if ($required) throw new DomainException('انتخاب تصویر الزامی است.'); return null; }
        if (!is_array($file) || ($file['error']??null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name'])) throw new DomainException('تصویر معتبر با حجم حداکثر ۵ مگابایت انتخاب کنید.');
        try { return ProductImageStorage::encodeUploadedTemp($file['tmp_name']); } catch (RuntimeException $e) { throw new DomainException($e->getMessage(),0,$e); }
    }
    private function homepageSave(string $type): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); return; }
        $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]); if ($id===false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            if ($type==='banners') HomepageAdmin::saveBanner($pdo,$_POST,$this->homepageUpload('image',!$id));
            elseif ($type==='highlights') HomepageAdmin::saveHighlight($pdo,$_POST,$this->homepageUpload('cover_image',!$id));
            else HomepageAdmin::saveDeal($pdo,$_POST);
            $_SESSION['_admin_notice']='تغییرات ذخیره شد.'; redirect($type==='deals' ? '/admin/deals' : '/admin/homepage?tab='.$type);
        } catch (DomainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); redirect(($type==='deals' ? '/admin/deals/' : '/admin/homepage/'.$type.'/').($id?:'new')); }
        catch (Throwable $e) { $this->unavailable($e,'Homepage save failed'); }
    }
    public function saveBanner(): void { $this->homepageSave('banners'); }
    public function saveHighlight(): void { $this->homepageSave('highlights'); }
    public function saveDeal(): void { $this->homepageSave('deals'); }
    private function homepageAction(string $type,string $action,string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $method=$action.match($type) { 'banners'=>'Banner','highlights'=>'Highlight','deals'=>'Deal' };
            $result=HomepageAdmin::$method($pdo,$id); if ($result===null || ($action==='delete' && !$result)) { http_response_code(404); return; }
            $_SESSION['_admin_notice']='تغییرات انجام شد.'; redirect($type==='deals' ? '/admin/deals' : '/admin/homepage?tab='.$type);
        } catch (Throwable $e) { $this->unavailable($e,'Homepage action failed'); }
    }
    public function toggleBannerActive(string $id): void { $this->homepageAction('banners','toggle',$id); }
    public function deleteBanner(string $id): void { $this->homepageAction('banners','delete',$id); }
    public function toggleHighlightActive(string $id): void { $this->homepageAction('highlights','toggle',$id); }
    public function deleteHighlight(string $id): void { $this->homepageAction('highlights','delete',$id); }
    public function toggleDealActive(string $id): void { $this->homepageAction('deals','toggle',$id); }
    public function deleteDeal(string $id): void { $this->homepageAction('deals','delete',$id); }
    public function addHighlightStory(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $alt=HomepageAdmin::normalizeText($_POST['alt_text']??null,0,255,'متن جایگزین معتبر نیست.',false); $sort=HomepageAdmin::normalizeSortOrder($_POST['sort_order']??0);
            $path=$this->homepageUpload('story_image',true); HomepageAdmin::addStory($pdo,$id,$path,$alt,$sort);
            $_SESSION['_admin_notice']='اسلاید اضافه شد.';
        } catch (DomainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); }
        catch (Throwable $e) { $this->unavailable($e,'Story save failed'); return; }
        redirect('/admin/homepage/highlights/'.$id);
    }
    public function deleteHighlightStory(string $rawId,string $rawStoryId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $storyId=filter_var($rawStoryId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id || !$storyId) { http_response_code(404); return; }
        try { $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable'); if (!HomepageAdmin::deleteStory($pdo,$id,$storyId)) { http_response_code(404); return; } $_SESSION['_admin_notice']='اسلاید حذف شد.'; redirect('/admin/homepage/highlights/'.$id); }
        catch (Throwable $e) { $this->unavailable($e,'Story deletion failed'); }
    }

    public function users(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $q=is_string($_GET['q'] ?? null) ? substr($_GET['q'],0,400) : '';
            if (preg_match('//u', $q) !== 1) $q='';
            $page=filter_var($_GET['page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 1;
            $notice=is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null; unset($_SESSION['_admin_notice']);
            $this->renderPage('users-list',['title'=>'مشتریان | پنل مدیریت','result'=>AdminManagement::customers($pdo,$q,(int)$page),'notice'=>$notice]);
        } catch (Throwable $e) { $this->unavailable($e,'Admin customers unavailable'); }
    }

    public function toggleUserActive(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $active=AdminManagement::toggleCustomer($pdo,(int)$id);
            if ($active === null) { http_response_code(404); return; }
            $_SESSION['_admin_notice']=$active ? 'حساب مشتری فعال شد.' : 'حساب مشتری غیرفعال شد و نشست‌های او پایان یافت.';
            redirect('/admin/users');
        } catch (Throwable $e) { $this->unavailable($e,'Admin customer update failed'); }
    }

    public function addProductAttribute(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); return; }
        $name = $_POST['attribute_name'] ?? $_POST['name'] ?? ''; $value = $_POST['attribute_value'] ?? $_POST['value'] ?? ''; $sortRaw = $_POST['attribute_sort_order'] ?? $_POST['sort_order'] ?? '0';
        $sort = is_scalar($sortRaw) ? filter_var($sortRaw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>-2147483648, 'max_range'=>2147483647]]) : false;
        if (!is_string($name) || !is_string($value) || $sort === false) {
            $_SESSION['_admin_notice'] = 'اطلاعات مشخصه معتبر نیست.'; redirect('/admin/products/' . $id); return;
        }
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $result = ProductAttribute::add($pdo, (int)$id, $name, $value, (int)$sort);
            $_SESSION[!empty($result['ok']) ? '_admin_success_notice' : '_admin_notice'] = !empty($result['ok']) ? 'مشخصه افزوده شد.' : ($result['message'] ?? 'ذخیره مشخصه ممکن نشد.');
        } catch (Throwable $e) { error_log('Attribute save failed: '.get_class($e)); $_SESSION['_admin_notice'] = 'ذخیره مشخصه ممکن نشد.'; }
        redirect('/admin/products/' . $id);
    }

    public function deleteProductAttribute(string $rawId, string $rawAttrId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $attrId = filter_var($rawAttrId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id || !$attrId) { http_response_code(404); return; }
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $deleted = ProductAttribute::delete($pdo, (int)$id, (int)$attrId);
            $_SESSION[$deleted ? '_admin_success_notice' : '_admin_notice'] = $deleted ? 'مشخصه حذف شد.' : 'مشخصه یافت نشد.';
        } catch (Throwable $e) { error_log('Attribute delete failed: '.get_class($e)); $_SESSION['_admin_notice'] = 'حذف مشخصه ممکن نشد.'; }
        redirect('/admin/products/' . $id);
    }

    public function saveProductVariant(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); return; }
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $input = $_POST;
            foreach (['option_name', 'label', 'color_hex', 'sku', 'price_toman', 'sale_price_toman', 'stock', 'sort_order', 'is_active', 'is_default'] as $field) {
                if (array_key_exists('variant_' . $field, $input)) $input[$field] = $input['variant_' . $field];
            }
            $type = $input['option_name'] ?? null;
            $value = $input['label'] ?? null;
            $variantId = filter_var($input['variant_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
            $types = ['حجم', 'سایز', 'رنگ', 'رایحه', 'نوع پوست'];
            $existing = $variantId ? ProductVariant::findById($pdo, (int)$variantId) : null;
            $legacy = is_array($existing) && (int)$existing['product_id'] === (int)$id && !in_array($existing['option_name'], $types, true) && $type === $existing['option_name'];
            if (!is_string($type) || (!in_array($type, $types, true) && !$legacy) || !is_string($value) || preg_match('//u', $value) !== 1 || trim($value) === '' || (self::utf8Length(trim($value)) > 40 && !(is_array($existing) && (int)$existing['product_id'] === (int)$id && $type === $existing['option_name'] && trim($value) === $existing['label']))) {
                $_SESSION['_admin_notice'] = 'نوع یا مقدار تنوع معتبر نیست.'; redirect('/admin/products/' . $id); return;
            }
            $value = trim($value);
            $unit = $input['variant_unit'] ?? ($type === 'حجم' ? 'میلی‌لیتر' : 'بدون واحد');
            if ($type === 'حجم' || $type === 'سایز') {
                $units = $type === 'حجم' ? ['میلی‌لیتر', 'لیتر'] : ['بدون واحد', 'سانتی‌متر', 'عدد'];
                $unchangedLegacyLabel = $unit === '__original' && is_array($existing) && (int)$existing['product_id'] === (int)$id && $type === $existing['option_name'] && $value === $existing['label'];
                if (!is_string($unit) || (!in_array($unit, $units, true) && !$unchangedLegacyLabel)) {
                    $_SESSION['_admin_notice'] = 'واحد تنوع معتبر نیست.'; redirect('/admin/products/' . $id); return;
                }
                if ($unit !== 'بدون واحد' && !$unchangedLegacyLabel) $value .= ' ' . $unit;
            }
            $input['label'] = $value;
            if (($input['use_color_picker'] ?? null) === '1') $input['color_hex'] = $input['picker_color'] ?? '';
            $result = ProductVariant::save($pdo, (int)$id, $input);
            $_SESSION[!empty($result['ok']) ? '_admin_success_notice' : '_admin_notice'] = !empty($result['ok']) ? 'تنوع ذخیره شد.' : ($result['message'] ?? 'ذخیره تنوع ممکن نشد.');
        } catch (Throwable $e) { error_log('Variant save failed: '.get_class($e)); $_SESSION['_admin_notice'] = 'ذخیره تنوع ممکن نشد.'; }
        redirect('/admin/products/' . $id);
    }

    public function toggleProductVariant(string $rawId, string $rawVariantId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $variantId = filter_var($rawVariantId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id || !$variantId) { http_response_code(404); return; }
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $active = ProductVariant::toggleActive($pdo, (int)$id, (int)$variantId);
            $_SESSION[$active === null ? '_admin_notice' : '_admin_success_notice'] = $active === null ? 'تنوع یافت نشد.' : ($active ? 'تنوع فعال شد.' : 'تنوع غیرفعال شد.');
        } catch (Throwable $e) { error_log('Variant toggle failed: '.get_class($e)); $_SESSION['_admin_notice'] = 'تغییر وضعیت تنوع ممکن نشد.'; }
        redirect('/admin/products/' . $id);
    }

    public function deleteProductVariant(string $rawId, string $rawVariantId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $variantId = filter_var($rawVariantId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id || !$variantId) { http_response_code(404); return; }
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $deleted = ProductVariant::delete($pdo, (int)$id, (int)$variantId);
            $_SESSION[$deleted ? '_admin_success_notice' : '_admin_notice'] = $deleted ? 'تنوع حذف شد.' : 'تنوع یافت نشد.';
        } catch (Throwable $e) { error_log('Variant delete failed: '.get_class($e)); $_SESSION['_admin_notice'] = 'حذف تنوع ممکن نشد.'; }
        redirect('/admin/products/' . $id);
    }

    public function addProductGalleryImage(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $stmt=$pdo->prepare('SELECT id FROM products WHERE id=:id'); $stmt->execute([':id'=>$id]);
            if (!$stmt->fetchColumn()) { http_response_code(404); return; }
            $images=AdminManagement::gallery($pdo,(int)$id);
            if (!$images) throw new DomainException('ابتدا از فرم بالا تصویر اصلی محصول را ثبت کنید.');
            if (count($images)>=9) throw new DomainException('گالری حداکثر ۸ تصویر اضافی می‌پذیرد.');
            $file=$_FILES['gallery_image'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) throw new DomainException('تصویر معتبر با حجم حداکثر ۵ مگابایت انتخاب کنید.');
            $path=ProductImageStorage::encodeUploadedTemp($file['tmp_name']);
            AdminManagement::addGallery($pdo,(int)$id,$path);
            $_SESSION['_admin_notice']='تصویر به گالری اضافه شد.';
        } catch (DomainException|GalleryCommitUncertainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); }
        catch (PDOException $e) { error_log('Gallery database error: ' . $e->getCode()); $_SESSION['_admin_notice']='ذخیره تصویر انجام نشد؛ لطفاً دوباره تلاش کنید.'; }
        catch (Throwable $e) { error_log('Gallery upload failed: ' . get_class($e)); $_SESSION['_admin_notice']='ذخیره تصویر ممکن نشد. نتیجه را بررسی و دوباره تلاش کنید.'; }
        redirect('/admin/products/' . $id);
    }

    public function deleteProductGalleryImage(string $rawId, string $rawImageId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $imageId=filter_var($rawImageId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !$imageId) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            if (!AdminManagement::deleteGallery($pdo,(int)$id,(int)$imageId)) { http_response_code(404); return; }
            $_SESSION['_admin_notice']='تصویر از گالری حذف شد.';
        } catch (DomainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); }
        catch (Throwable $e) { $this->unavailable($e,'Gallery deletion failed'); return; }
        redirect('/admin/products/' . $id);
    }

    private function productListReturn(array $source): string
    {
        if (!isset($source['return_page']) || $source['return_page'] === '') return '/admin/products';
        $filter = is_string($source['return_filter'] ?? null) ? $source['return_filter'] : 'all';
        if (!in_array($filter, ['all', 'low_stock', 'out_of_stock', 'inactive'], true)) $filter = 'all';
        $query = is_string($source['return_q'] ?? null) ? substr(trim($source['return_q']), 0, 100) : '';
        $page = filter_var($source['return_page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
        if ($page === 1 && $filter === 'all' && $query === '') return '/admin/products';
        return '/admin/products?' . http_build_query(['filter' => $filter, 'q' => $query, 'page' => $page]);
    }

    private function productFormReturn(int $id, array $source): string
    {
        $form = '/admin/products' . ($id > 0 ? '/' . $id : '/new');
        $list = $this->productListReturn($source);
        if (!str_contains($list, '?')) return $form;
        parse_str((string) parse_url($list, PHP_URL_QUERY), $context);
        return $form . '?' . http_build_query(['return_page' => $context['page'], 'return_filter' => $context['filter'], 'return_q' => $context['q']]);
    }

    public function toggleProductActive(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) { http_response_code(404); return; }
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            $stmt = $pdo->prepare('UPDATE products SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() !== 1) { http_response_code(404); return; }
            $_SESSION['_admin_notice'] = 'وضعیت محصول تغییر کرد.';
        } catch (Throwable $e) { $this->unavailable($e, 'Product status update failed'); return; }
        redirect($this->productListReturn($_POST));
    }

    public function purgeProductImages(string $rawId): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) { http_response_code(404); return; }
        $pdo = null; $locked = false; $paths = [];
        try {
            $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('DB unavailable');
            ProductImageStorage::lockReferences($pdo); $locked = true;
            $pdo->beginTransaction();
            $product = $pdo->prepare('SELECT id FROM products WHERE id=? FOR UPDATE'); $product->execute([$id]);
            if ($product->fetchColumn() === false) { $pdo->rollBack(); http_response_code(404); return; }
            $images = $pdo->prepare('SELECT path FROM product_images WHERE product_id=? FOR UPDATE'); $images->execute([$id]);
            $paths = $images->fetchAll(PDO::FETCH_COLUMN);
            $delete = $pdo->prepare('DELETE FROM product_images WHERE product_id=?'); $delete->execute([$id]);
            if (!$pdo->commit()) throw new RuntimeException('Image removal commit was not confirmed');
        } catch (Throwable $e) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
            $this->unavailable($e, 'Product image purge failed'); return;
        } finally { if ($locked && $pdo instanceof PDO) ProductImageStorage::unlockReferences($pdo); }
        foreach (array_unique($paths) as $path) {
            ProductImageStorage::deleteManagedIfUnreferenced($pdo, (string)$path);
            ProductImageStorage::deleteCatalogIfUnreferenced($pdo, (string)$path);
        }
        $_SESSION['_admin_notice'] = 'عکس‌های کالا حذف شد؛ کالا باقی ماند.';
        redirect($this->productListReturn($_POST));
    }

    /** Phase 4B catalogue entry points; all remain behind the existing admin session and CSRF boundary. */
    public function products(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        try {
            $pdo = Database::connection(); if ($pdo === null) throw new RuntimeException('DB unavailable');
            $q = trim(substr(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', 0, 100));
            $filter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : 'all';
            if (!in_array($filter, ['all', 'low_stock', 'out_of_stock', 'inactive'], true)) $filter = 'all';
            if ($filter === 'all' && ($_GET['low_stock'] ?? null) === '1') $filter = 'low_stock';
            $lowStock = $filter === 'low_stock';
            $page = max(1, min(100000, (int)($_GET['page'] ?? 1))); $size = 20; $like = '%' . $q . '%';
            $filterWhere = ['all'=>'', 'low_stock'=>' AND p.is_active=1 AND p.stock<=5', 'out_of_stock'=>' AND p.is_active=1 AND p.stock=0', 'inactive'=>' AND p.is_active=0'];
            $where = '(p.name LIKE :name_q OR p.sku LIKE :sku_q OR p.brand LIKE :brand_q)' . $filterWhere[$filter];
            $count = $pdo->prepare('SELECT COUNT(*) FROM products p JOIN categories c ON c.id=p.category_id WHERE ' . $where);
            $count->execute([':name_q'=>$like,':sku_q'=>$like,':brand_q'=>$like]); $total=(int)$count->fetchColumn();
            $pages=max(1,(int)ceil($total/$size)); $page=min($page,$pages);
            $stmt=$pdo->prepare('SELECT p.id,p.name,p.sku,p.slug,p.stock,p.is_active,p.is_featured,p.price_toman,p.sale_price_toman,p.inventory_version,c.name category_name,c.slug category_slug, (SELECT pi.path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.sort_order ASC, pi.id ASC LIMIT 1) AS cover_image FROM products p JOIN categories c ON c.id=p.category_id WHERE ' . $where . ' ORDER BY p.id DESC LIMIT :lim OFFSET :off');
            $stmt->bindValue(':name_q',$like);$stmt->bindValue(':sku_q',$like);$stmt->bindValue(':brand_q',$like); $stmt->bindValue(':lim',$size,PDO::PARAM_INT); $stmt->bindValue(':off',($page-1)*$size,PDO::PARAM_INT); $stmt->execute();
            $this->renderPage('catalog-list',['title'=>'محصولات | پنل مدیریت','rows'=>$stmt->fetchAll(),'kind'=>'products','q'=>$q,'lowStock'=>$lowStock,'productFilter'=>$filter,'total'=>$total,'page'=>$page,'pages'=>$pages]);
        } catch(Throwable $e){$this->unavailable($e,'Admin product listing unavailable');}
    }

    public function productForm(string $id = '0'): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) return;
        try {
            $pdo = Database::connection();
            if ($pdo === null) throw new RuntimeException('DB unavailable');
            $row = [
                'id' => 0, 'name' => '', 'category_id' => '', 'brand' => '', 'description' => '', 'short_description' => '', 'is_featured' => 0,
                'price_toman' => '', 'sale_price_toman' => '', 'stock' => 0, 'is_active' => 1,
                'sku' => '', 'inventory_version' => 0, 'main_image' => null,
            ];
            if ((int) $id > 0) {
                $stmt = $pdo->prepare(
                    'SELECT p.*,
                       (SELECT pi.path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.sort_order,pi.id LIMIT 1) AS main_image
                     FROM products p WHERE p.id=:id LIMIT 1'
                );
                $stmt->execute([':id' => (int) $id]);
                $found = $stmt->fetch();
                if (!is_array($found)) { http_response_code(404); return; }
                $row = $found;
            }
            $images = (int)$row['id'] > 0 ? AdminManagement::gallery($pdo, (int)$row['id']) : [];
            $galleryImages = array_slice($images, 1);
            $productId = (int) $row['id'];
            $attributes = $productId > 0 ? ProductAttribute::forProduct($productId) : [];
            $variants = $productId > 0 ? ProductVariant::allForProduct($pdo, $productId) : [];
            $attributeNameSuggestions = ProductAttribute::distinctNames($pdo);
            $categories = $pdo->query('SELECT id,name,parent_id,is_active FROM categories ORDER BY name')->fetchAll();
            $notice = is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null;
            $successNotice = is_string($_SESSION['_admin_success_notice'] ?? null) ? $_SESSION['_admin_success_notice'] : null;
            unset($_SESSION['_admin_notice'], $_SESSION['_admin_success_notice']);
            $this->renderPage('product-form', [
                'title' => $row['id'] ? 'ویرایش محصول | پنل مدیریت' : 'محصول جدید | پنل مدیریت',
                'row' => $row, 'categories' => $categories, 'galleryImages' => $galleryImages, 'error' => null, 'notice' => $notice,
                'attributes' => $attributes, 'attributeNameSuggestions' => $attributeNameSuggestions,
                'variants' => $variants, 'hasVariants' => count($variants) > 0, 'successNotice' => $successNotice,
                'returnList' => $this->productListReturn($_GET), 'returnContext' => $_GET,
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin product form unavailable');
        }
    }

    public function saveProduct(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) return;
        $contentLength = filter_var($_SERVER['CONTENT_LENGTH'] ?? null, FILTER_VALIDATE_INT);
        $postLimit = self::iniSizeBytes((string) ini_get('post_max_size'));
        if ($contentLength !== false && $postLimit > 0 && $contentLength > $postLimit) {
            http_response_code(413);
            echo 'درخواست بزرگ‌تر از سقف پیکربندی سرور است؛ تصویر قبلی حفظ شد.';
            return;
        }
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        foreach (['id','name','sku','category_id','price_toman','sale_price_toman','stock','inventory_version','brand','description','short_description','image_action','is_active','is_featured'] as $field) {
            if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                $_SESSION['_admin_notice'] = 'دادهٔ ارسالی نامعتبر است.';
                redirect('/admin/products');
            }
        }
        $idRaw = (string) ($_POST['id'] ?? '0');
        $categoryRaw = (string) ($_POST['category_id'] ?? '');
        $versionRaw = (string) ($_POST['inventory_version'] ?? '');
        $id = ctype_digit($idRaw) ? (int) $idRaw : -1;
        $categoryId = ctype_digit($categoryRaw) ? (int) $categoryRaw : 0;
        if ($id < 0 || $categoryId < 1 || ($id > 0 && !ctype_digit($versionRaw))) {
            $_SESSION['_admin_notice'] = 'شناسه یا نسخهٔ محصول نامعتبر است.';
            redirect('/admin/products');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $autoSku = $id === 0 && $sku === '';
        if ($autoSku) $sku = 'GS' . strtoupper(bin2hex(random_bytes(4)));
        $brand = trim((string) ($_POST['brand'] ?? ''));
        $description = (string) ($_POST['description'] ?? '');
        $shortDescription = trim((string) ($_POST['short_description'] ?? ''));
        $featured = (string) ($_POST['is_featured'] ?? '') === '1' ? 1 : 0;
        $price = filter_var($_POST['price_toman'] ?? null, FILTER_VALIDATE_INT);
        $saleRaw = trim((string) ($_POST['sale_price_toman'] ?? ''));
        $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
        $active = (string) ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
        $imageAction = (string) ($_POST['image_action'] ?? 'keep');
        if ($imageAction !== 'keep' && $imageAction !== 'delete') {
            $_SESSION['_admin_notice'] = 'عملیات تصویر نامعتبر است.';
            redirect($this->productFormReturn($id, $_POST));
        }
        if ($id === 0 && $imageAction === 'delete') {
            $_SESSION['_admin_notice'] = 'برای محصول جدید تصویری برای حذف وجود ندارد.';
            redirect('/admin/products/new');
        }
        if ($name === '' || preg_match('//u', $name) !== 1 || self::utf8Length($name) > 220
            || $sku === '' || preg_match('//u', $sku) !== 1 || self::utf8Length($sku) > 80
            || preg_match('//u', $brand) !== 1 || self::utf8Length($brand) > 160
            || preg_match('//u', $shortDescription) !== 1 || self::utf8Length($shortDescription) > 500
            || strlen($description) > 20000 || preg_match('//u', $description) !== 1
            || $price === false || $price < 0 || $stock === false || $stock < 0
            || ($saleRaw !== '' && (!ctype_digit($saleRaw) || (int) $saleRaw < 0 || (int) $saleRaw > (int) $price))) {
            $_SESSION['_admin_notice'] = 'فیلدها نامعتبر یا بیش از حد بزرگ‌اند؛ موجودی و قیمت باید عدد نامنفی باشند.';
            redirect($this->productFormReturn($id, $_POST));
        }

        $newImagePath = null;
        $oldImagePath = null;
        $pdo = null;
        $writeTransaction = new ProductImageWriteTransaction();
        $imageLockHeld = false;
        try {
            $upload = $_FILES['main_image'] ?? null;
            if ($upload !== null && !is_array($upload)) {
                throw new RuntimeException('ساختار فایل بارگذاری‌شده نامعتبر است؛ تصویر قبلی حفظ شد.');
            }
            $uploadError = is_array($upload) ? (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            $hasUpload = $uploadError !== UPLOAD_ERR_NO_FILE;
            if ($hasUpload) {
                $serverUploadLimit = self::iniSizeBytes((string) ini_get('upload_max_filesize'));
                $serverPostLimit = self::iniSizeBytes((string) ini_get('post_max_size'));
                if (($serverUploadLimit > 0 && $serverUploadLimit < ProductImageStorage::MAX_UPLOAD_BYTES)
                    || ($serverPostLimit > 0 && $serverPostLimit < ProductImageStorage::MAX_UPLOAD_BYTES + 65_536)) {
                    throw new RuntimeException('تنظیم upload_max_filesize/post_max_size سرور برای پذیرش کامل ۵ مگابایت کافی نیست؛ تصویر قبلی حفظ شد.');
                }
                if ($uploadError !== UPLOAD_ERR_OK) {
                    $message = $uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE
                        ? 'حجم تصویر از سقف مجاز سرور/فرم بیشتر است؛ تصویر قبلی حفظ شد.'
                        : 'بارگذاری تصویر کامل نشد؛ تصویر قبلی حفظ شد.';
                    throw new RuntimeException($message);
                }
                $tmpName = $upload['tmp_name'] ?? null;
                $reportedSize = filter_var($upload['size'] ?? null, FILTER_VALIDATE_INT);
                if ($reportedSize !== false && $reportedSize > ProductImageStorage::MAX_UPLOAD_BYTES) {
                    throw new RuntimeException('حجم تصویر باید حداکثر ۵ مگابایت باشد؛ تصویر قبلی حفظ شد.');
                }
                if (!is_string($tmpName) || !is_uploaded_file($tmpName) || $reportedSize === false || $reportedSize < 1) {
                    throw new RuntimeException('فایل باید تصویر واقعی JPEG، PNG یا WebP باشد؛ تصویر قبلی حفظ شد.');
                }
                if ($imageAction === 'delete') {
                    throw new RuntimeException('هم‌زمانی حذف و جایگزینی تصویر مجاز نیست؛ تصویر قبلی حفظ شد.');
                }
                $newImagePath = ProductImageStorage::encodeUploadedTemp($tmpName);
            }

            $pdo = Database::connection();
            if ($pdo === null) throw new RuntimeException('DB unavailable');
            ProductImageStorage::lockReferences($pdo); $imageLockHeld = true;
            if ($newImagePath !== null) ProductImageStorage::assertManagedExists($newImagePath);
            if (!$pdo->beginTransaction()) throw new RuntimeException('شروع تراکنش پایگاه داده تأیید نشد؛ تصویر قبلی حفظ شد.');
            if ($id === 0) {
                $insert = $pdo->prepare(
                    'INSERT INTO products(category_id,name,slug,sku,brand,description,short_description,is_featured,price_toman,sale_price_toman,stock,is_active)
                     VALUES(:category,:name,:slug,:sku,:brand,:description,:short_description,:featured,:price,:sale,:stock,:active)'
                );
                for ($attempt = 0; ; $attempt++) {
                    $slugBase = strtolower(preg_replace('/[^a-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $sku) ?: $sku) ?? '');
                    $slug = trim($slugBase, '-') ?: 'item-' . bin2hex(random_bytes(5));
                    try {
                        $insert->execute([
                            ':category'=>$categoryId, ':name'=>$name, ':slug'=>substr($slug,0,220), ':sku'=>$sku,
                            ':brand'=>$brand, ':description'=>$description, ':short_description'=>$shortDescription === '' ? null : $shortDescription, ':featured'=>$featured, ':price'=>$price,
                            ':sale'=>$saleRaw === '' ? null : (int) $saleRaw, ':stock'=>$stock, ':active'=>$active,
                        ]);
                        break;
                    } catch (PDOException $e) {
                        if (!$autoSku || ($e->errorInfo[1] ?? null) !== 1062) throw $e;
                        if ($attempt >= 7) throw new DomainException('ساخت SKU یکتا پس از چند تلاش ممکن نشد؛ دوباره تلاش کنید.');
                        $sku = 'GS' . strtoupper(bin2hex(random_bytes(4)));
                    }
                }
                $id = (int) $pdo->lastInsertId();
            } else {
                $lock = $pdo->prepare('SELECT inventory_version FROM products WHERE id=:id FOR UPDATE');
                $lock->execute([':id'=>$id]);
                $currentVersion = $lock->fetchColumn();
                if ($currentVersion === false) {
                    $pdo->rollBack();
                    throw new DomainException('محصول دیگر وجود ندارد؛ هیچ تغییری ذخیره نشد.');
                }
                $submittedVersion = (int) $versionRaw;
                if ((int) $currentVersion !== $submittedVersion) {
                    $pdo->rollBack();
                    throw new DomainException('تعارض ویرایش: محصول توسط مدیر دیگری تغییر کرده است. صفحه را تازه کنید؛ تغییرات شما ذخیره نشد.');
                }
                $main = $pdo->prepare('SELECT id,path FROM product_images WHERE product_id=:id ORDER BY sort_order,id LIMIT 1 FOR UPDATE');
                $main->execute([':id'=>$id]);
                $mainImage = $main->fetch();
                if (is_array($mainImage)) $oldImagePath = (string) $mainImage['path'];
                $update = $pdo->prepare(
                    'UPDATE products SET category_id=:category,name=:name,sku=:sku,brand=:brand,description=:description,short_description=:short_description,is_featured=:featured,
                       price_toman=:price,sale_price_toman=:sale,stock=:stock,is_active=:active,
                       inventory_version=inventory_version+1
                     WHERE id=:id AND inventory_version=:version'
                );
                $update->execute([
                    ':category'=>$categoryId, ':name'=>$name, ':sku'=>$sku, ':brand'=>$brand, ':description'=>$description, ':short_description'=>$shortDescription === '' ? null : $shortDescription, ':featured'=>$featured,
                    ':price'=>$price, ':sale'=>$saleRaw === '' ? null : (int) $saleRaw, ':stock'=>$stock, ':active'=>$active,
                    ':id'=>$id, ':version'=>$submittedVersion,
                ]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    throw new DomainException('تعارض ویرایش؛ هیچ تغییری ذخیره نشد. صفحه را تازه کنید.');
                }
                if (class_exists(ProductVariant::class, false) && ProductVariant::hasAny($pdo, $id)) {
                    ProductVariant::syncProductSummary($pdo, $id);
                }
                if ($imageAction === 'delete') {
                    if (is_array($mainImage)) {
                        $delete = $pdo->prepare('DELETE FROM product_images WHERE id=:id AND product_id=:product_id');
                        $delete->execute([':id'=>(int)$mainImage['id'], ':product_id'=>$id]);
                    }
                } elseif ($newImagePath !== null) {
                    if (is_array($mainImage)) {
                        $replace = $pdo->prepare('UPDATE product_images SET path=:path,alt=:alt WHERE id=:id AND product_id=:product_id');
                        $replace->execute([':path'=>$newImagePath, ':alt'=>$name, ':id'=>(int)$mainImage['id'], ':product_id'=>$id]);
                    } else {
                        $replace = $pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(:product_id,:path,:alt,0)');
                        $replace->execute([':product_id'=>$id, ':path'=>$newImagePath, ':alt'=>$name]);
                    }
                }
            }
            if ($id > 0 && $newImagePath !== null && (int) ($_POST['id'] ?? 0) === 0) {
                $insertImage = $pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(:product_id,:path,:alt,0)');
                $insertImage->execute([':product_id'=>$id, ':path'=>$newImagePath, ':alt'=>$name]);
            }
            $writeTransaction->commit($pdo);
            if ($oldImagePath !== null && ($newImagePath !== null || $imageAction === 'delete')) {
                // False also means the file remains referenced; both are safe.
                ProductImageStorage::deleteManagedIfUnreferenced($pdo, $oldImagePath);
            }
            ProductImageStorage::unlockReferences($pdo); $imageLockHeld = false;
            $_SESSION['_admin_notice'] = $newImagePath !== null
                ? 'محصول ذخیره و تصویر اصلی با بازکدگذاری امن جایگزین شد.'
                : ($imageAction === 'delete' ? 'محصول ذخیره شد و پیوند تصویر اصلی حذف شد؛ تصاویر دیگر دست‌نخورده‌اند.' : 'محصول ذخیره شد.');
            redirect($this->productListReturn($_POST));
        } catch (DomainException $exception) {
            $outcome = $writeTransaction->recoverAfterFailure($pdo, $newImagePath, $id, $exception);
            if ($imageLockHeld && $pdo instanceof PDO) { ProductImageStorage::unlockReferences($pdo); $imageLockHeld = false; }
            $_SESSION['_admin_notice'] = $this->productWriteFailureMessage($outcome, $exception->getMessage());
            redirect($this->productFormReturn($id, $_POST));
        } catch (PDOException $exception) {
            $outcome = $writeTransaction->recoverAfterFailure($pdo, $newImagePath, $id, $exception);
            if ($imageLockHeld && $pdo instanceof PDO) { ProductImageStorage::unlockReferences($pdo); $imageLockHeld = false; }
            error_log('Admin product database save failed (' . $exception->getCode() . ').');
            $ordinaryMessage = (string) $exception->getCode() === '23000'
                ? 'SKU تکراری است یا دستهٔ انتخاب‌شده معتبر نیست؛ تغییرات ذخیره نشد و تصویر قبلی حفظ شد.'
                : 'ذخیره انجام نشد؛ تغییرات قبلی و تصویر اصلی حفظ شدند.';
            $_SESSION['_admin_notice'] = $this->productWriteFailureMessage($outcome, $ordinaryMessage);
            redirect($this->productFormReturn($id, $_POST));
        } catch (RuntimeException $exception) {
            $outcome = $writeTransaction->recoverAfterFailure($pdo, $newImagePath, $id, $exception);
            if ($imageLockHeld && $pdo instanceof PDO) { ProductImageStorage::unlockReferences($pdo); $imageLockHeld = false; }
            $_SESSION['_admin_notice'] = $this->productWriteFailureMessage($outcome, $exception->getMessage());
            redirect($this->productFormReturn($id, $_POST));
        } catch (Throwable $exception) {
            $outcome = $writeTransaction->recoverAfterFailure($pdo, $newImagePath, $id, $exception);
            if ($imageLockHeld && $pdo instanceof PDO) { ProductImageStorage::unlockReferences($pdo); $imageLockHeld = false; }
            error_log('Admin product save failed (' . get_class($exception) . ').');
            $ordinaryMessage = (string) $exception->getCode() === '23000'
                ? 'SKU تکراری است یا دستهٔ انتخاب‌شده معتبر نیست؛ تغییرات ذخیره نشد و تصویر قبلی حفظ شد.'
                : 'ذخیره انجام نشد؛ تغییرات قبلی و تصویر اصلی حفظ شدند.';
            $_SESSION['_admin_notice'] = $this->productWriteFailureMessage($outcome, $ordinaryMessage);
            redirect($this->productFormReturn($id, $_POST));
        }
    }

    public function categories(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) return;
        try {
            $pdo = Database::connection();
            if ($pdo === null) throw new RuntimeException('DB unavailable');
            $rows = $pdo->query(
                'SELECT c.*, parent.name AS parent_name,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS product_count
                 FROM categories c LEFT JOIN categories parent ON parent.id=c.parent_id
                 ORDER BY c.sort_order,c.id'
            )->fetchAll();
            $this->renderPage('catalog-list', [
                'title'=>'دسته‌ها | پنل مدیریت','rows'=>$rows,'kind'=>'categories','q'=>'','page'=>1,'pages'=>1,
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin categories unavailable');
        }
    }

    public function categoryForm(string $id = '0'): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) return;
        $row = ['id'=>0,'name'=>'','description'=>'','is_active'=>1,'parent_id'=>null,'slug'=>''];
        try {
            $pdo = Database::connection();
            if ($pdo === null) throw new RuntimeException('DB unavailable');
            if ((int) $id > 0) {
                $stmt = $pdo->prepare('SELECT * FROM categories WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>(int)$id]);
                $found = $stmt->fetch();
                if (!is_array($found)) {
                    http_response_code(404);
                    $this->renderPage('category-form', [
                        'title'=>'دسته پیدا نشد','row'=>$row,'parents'=>[],'error'=>'این دسته وجود ندارد یا حذف شده است.',
                    ], 404);
                    return;
                }
                $row = $found;
            }
            $parents = $pdo->query('SELECT id,name,is_active FROM categories ORDER BY name')->fetchAll();
            $notice = is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null;
            unset($_SESSION['_admin_notice']);
            $this->renderPage('category-form', [
                'title'=>'دسته | پنل مدیریت','row'=>$row,'parents'=>$parents,'notice'=>$notice,'error'=>null,
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin category form unavailable');
        }
    }

    public function saveCategory(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        foreach (['id','name','description','parent_id','is_active'] as $field) {
            if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                $this->renderCategoryPostError('مقادیر فرم باید متن ساده باشند.', 422);
                return;
            }
        }
        $idRaw = (string) ($_POST['id'] ?? '0');
        $parentRaw = (string) ($_POST['parent_id'] ?? '');
        if (!ctype_digit($idRaw) || ($parentRaw !== '' && !ctype_digit($parentRaw))) {
            $this->renderCategoryPostError('شناسه یا دستهٔ والد نامعتبر است.', 422);
            return;
        }
        $id = (int) $idRaw;
        $parentId = $parentRaw === '' ? null : (int) $parentRaw;
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = (string) ($_POST['description'] ?? '');
        $active = (string) ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
        if ($id < 0 || $name === '' || preg_match('//u', $name) !== 1 || self::utf8Length($name) > 160
            || strlen($description) > 10000 || preg_match('//u', $description) !== 1) {
            $this->renderCategoryPostError('نام/توضیحات خالی، نامعتبر یا بیش از حد بزرگ است. نام حداکثر ۱۶۰ نویسه و توضیحات حداکثر ۱۰٬۰۰۰ بایت باشد.', 422);
            return;
        }

        $pdo = null;
        $lockAcquired = false;
        $releaseLock = static function () use (&$pdo, &$lockAcquired): void {
            if (!$lockAcquired || !$pdo instanceof PDO) return;
            $lockAcquired = false;
            try {
                if (!CategoryHierarchyLock::release($pdo)) {
                    error_log('Category hierarchy advisory lock was not released by this connection.');
                }
            } catch (Throwable $exception) {
                error_log('Category hierarchy advisory lock release failed (' . get_class($exception) . ').');
            }
        };
        $rollback = static function () use (&$pdo): void {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                try { $pdo->rollBack(); }
                catch (Throwable $exception) { error_log('Category hierarchy rollback failed (' . get_class($exception) . ').'); }
            }
        };
        $reject = function (string $message, int $status) use ($rollback, $releaseLock): void {
            $rollback();
            $releaseLock();
            $this->renderCategoryPostError($message, $status);
        };

        try {
            $pdo = Database::connection();
            if ($pdo === null) throw new RuntimeException('DB unavailable');
            // Acquire one shared mutex before reading any hierarchy state. Every
            // supported parent/active mutation goes through this route and lock.
            if (!CategoryHierarchyLock::acquire($pdo, 5)) {
                $reject('قفل ساختار دسته پس از ۵ ثانیه آزاد نشد؛ تغییری ذخیره نشده است. چند لحظه بعد دوباره تلاش کنید.', 503);
                return;
            }
            $lockAcquired = true;
            if (!$pdo->beginTransaction()) throw new RuntimeException('شروع تراکنش ساختار دسته تأیید نشد.');

            if ($id > 0) {
                $exists = $pdo->prepare('SELECT id FROM categories WHERE id=:id');
                $exists->execute([':id'=>$id]);
                if ($exists->fetchColumn() === false) {
                    $reject('دستهٔ مورد ویرایش دیگر وجود ندارد؛ رکورد تازه‌ای ساخته نشد.', 404);
                    return;
                }
            }
            if ($parentId !== null) {
                $parent = $pdo->prepare('SELECT id,is_active FROM categories WHERE id=:id');
                $parent->execute([':id'=>$parentId]);
                $parentRow = $parent->fetch();
                if (!is_array($parentRow) || (int)$parentRow['is_active'] !== 1) {
                    $reject('دستهٔ والد باید موجود و فعال باشد.', 422);
                    return;
                }
                if ($parentId === $id || ($id > 0 && $this->isCategoryDescendant($pdo, $parentId, $id))) {
                    $reject('این والد باعث چرخهٔ والد/فرزند می‌شود؛ تغییر ذخیره نشد.', 422);
                    return;
                }
            }
            if ($id > 0 && $active === 0 && $this->hasActiveCategoryDescendant($pdo, $id)) {
                $reject('ابتدا همهٔ زیردسته‌های فعال را غیرفعال کنید؛ دسته و محصولاتش تغییر نکردند.', 409);
                return;
            }
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE categories SET parent_id=:parent,name=:name,description=:description,is_active=:active WHERE id=:id');
                $stmt->execute([':parent'=>$parentId,':name'=>$name,':description'=>$description,':active'=>$active,':id'=>$id]);
            } else {
                $slugBase = strtolower(preg_replace('/[^a-z0-9]+/','-',iconv('UTF-8','ASCII//TRANSLIT',$name) ?: '') ?? '');
                $slug = trim($slugBase, '-') ?: 'category-' . bin2hex(random_bytes(5));
                $stmt = $pdo->prepare('INSERT INTO categories(parent_id,name,slug,description,is_active) VALUES(:parent,:name,:slug,:description,:active)');
                $stmt->execute([':parent'=>$parentId,':name'=>$name,':slug'=>substr($slug,0,170),':description'=>$description,':active'=>$active]);
            }
            if (!$pdo->commit()) throw new RuntimeException('ذخیرهٔ تغییر دسته تأیید نشد.');
            $_SESSION['_admin_notice'] = 'دسته ذخیره شد؛ slug ثابت است. دستهٔ والد تنها پس از غیرفعال‌شدن همهٔ زیردسته‌های فعال قابل غیرفعال‌سازی است.';
            $releaseLock();
            redirect('/admin/categories');
        } catch (PDOException $exception) {
            $rollback();
            $releaseLock();
            $driverCode = (int) ($exception->errorInfo[1] ?? 0);
            $deadlock = (string) $exception->getCode() === '40001' || $driverCode === 1213;
            $message = (string) $exception->getCode() === '23000'
                ? 'دادهٔ دسته با رکورد موجود تداخل دارد؛ هیچ تغییری ذخیره نشد.'
                : ($deadlock
                    ? 'تغییر هم‌زمان دسته‌ها با بن‌بست پایگاه داده روبه‌رو شد؛ تراکنش بازگشت داده شد. چند لحظه بعد دوباره تلاش کنید.'
                    : 'ذخیره دسته انجام نشد؛ اطلاعات واردشده حفظ شدند.');
            $this->renderCategoryPostError($message, $deadlock ? 503 : 409);
        } catch (Throwable $exception) {
            $rollback();
            $releaseLock();
            error_log('Admin category save failed (' . get_class($exception) . ').');
            $this->renderCategoryPostError('ذخیره دسته انجام نشد؛ اطلاعات واردشده حفظ شدند.', 503);
        } finally {
            $rollback();
            $releaseLock();
        }
    }

    private function renderCategoryPostError(string $message, int $status): void
    {
        try {
            $pdo = Database::connection();
            if ($pdo === null) throw new RuntimeException('DB unavailable');
            $idRaw = is_scalar($_POST['id'] ?? null) ? (string)$_POST['id'] : '0';
            $id = ctype_digit($idRaw) ? (int)$idRaw : 0;
            $row = ['id'=>$id,'name'=>'','description'=>'','parent_id'=>null,'is_active'=>0,'slug'=>''];
            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT * FROM categories WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>$id]);
                $found = $stmt->fetch();
                if (is_array($found)) $row = $found;
            }
            foreach (['name','description','parent_id'] as $field) {
                if (array_key_exists($field, $_POST) && is_scalar($_POST[$field])) $row[$field] = $_POST[$field];
            }
            $row['is_active'] = (string) ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
            $parents = $pdo->query('SELECT id,name,is_active FROM categories ORDER BY name')->fetchAll();
            $this->renderPage('category-form', [
                'title'=>'دسته | پنل مدیریت','row'=>$row,'parents'=>$parents,'notice'=>null,'error'=>$message,
            ], $status);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin category validation response failed');
        }
    }

    private function isCategoryDescendant(PDO $pdo, int $candidateParentId, int $categoryId): bool
    {
        $seen = [];
        $current = $candidateParentId;
        $stmt = $pdo->prepare('SELECT parent_id FROM categories WHERE id=:id');
        while ($current > 0 && !isset($seen[$current])) {
            if ($current === $categoryId) return true;
            $seen[$current] = true;
            $stmt->execute([':id'=>$current]);
            $parentId = $stmt->fetchColumn();
            if ($parentId === false || $parentId === null) return false;
            $current = (int)$parentId;
        }
        return $current > 0;
    }

    private function hasActiveCategoryDescendant(PDO $pdo, int $categoryId): bool
    {
        $queue = [$categoryId];
        $seen = [$categoryId=>true];
        $stmt = $pdo->prepare('SELECT id,is_active FROM categories WHERE parent_id=:parent_id');
        while ($queue !== []) {
            $parentId = array_shift($queue);
            $stmt->execute([':parent_id'=>$parentId]);
            foreach ($stmt->fetchAll() as $child) {
                $childId = (int)$child['id'];
                if ((int)$child['is_active'] === 1) return true;
                if (!isset($seen[$childId])) { $seen[$childId] = true; $queue[] = $childId; }
            }
        }
        return false;
    }

    private function productWriteFailureMessage(string $outcome, string $ordinaryMessage): string
    {
        return ProductImageWriteTransaction::failureNotice($outcome, $ordinaryMessage);
    }

    private static function utf8Length(string $value): int
    {
        $matches = preg_match_all('/./us', $value);
        return $matches === false ? PHP_INT_MAX : $matches;
    }

    private static function iniSizeBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') return 0;
        if (preg_match('/^([0-9]+)\s*([KMG])?$/iD', $value, $match) !== 1) return 0;
        $number = (int) $match[1];
        return match (strtoupper($match[2] ?? '')) {
            'G' => $number * 1024 * 1024 * 1024,
            'M' => $number * 1024 * 1024,
            'K' => $number * 1024,
            default => $number,
        };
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
            'salesEnabled' => $old !== [] ? (($old['sales_enabled'] ?? null) === '1') : (($values['sales_enabled'] ?? false) === true),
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

    public function reviews(): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        $status=$this->reviewStatus($_GET['status'] ?? null);
        $rawPage=$_GET['page'] ?? 1; $page=is_scalar($rawPage)?filter_var((string)$rawPage,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
        try { $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('database unavailable'); $page=$page===false?1:(int)$page; $counts=Review::statusCounts($pdo); $rows=Review::pageForAdmin($pdo,$status,$page); $notice=$_SESSION['_admin_notice']??null; unset($_SESSION['_admin_notice']); $this->renderPage('reviews-list',compact('status','page','counts','rows','notice')+['title'=>'مدیریت دیدگاه‌ها | پنل مدیریت']); } catch (Throwable $e) { $this->unavailable($e,'reviews'); }
    }
    private function reviewStatus(mixed $value): string { return is_string($value) && in_array($value,['pending','approved','rejected','all'],true) ? $value : 'pending'; }
    public function approveReview(string $rawId): void { $this->reviewAction($rawId,'approve'); }
    public function rejectReview(string $rawId): void { $this->reviewAction($rawId,'reject'); }
    public function deleteReview(string $rawId): void { $this->reviewAction($rawId,'delete'); }
    private function reviewAction(string $rawId,string $action): void
    {
        $this->privateHeaders(); if (!$this->requireAdmin()) return;
        if (!admin_csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است.'; return; }
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $status=$this->reviewStatus($_POST['status']??null);
        if ($id===false) { http_response_code(404); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('database unavailable');
            $note=$_POST['admin_note']??''; if (!is_string($note)) throw new DomainException('دلیل رد نامعتبر است.');
            $ok=match($action) { 'approve'=>Review::approve($pdo,(int)$id), 'reject'=>Review::reject($pdo,(int)$id,$note), 'delete'=>Review::delete($pdo,(int)$id) };
            $_SESSION['_admin_notice']=$ok?'دیدگاه به‌روزرسانی شد.':'دیدگاه پیدا نشد.';
        } catch (DomainException $e) { $_SESSION['_admin_notice']=$e->getMessage(); } catch (Throwable $e) { $this->unavailable($e,'review moderation'); return; }
        redirect('/admin/reviews?status='.$status);
    }

    private function renderPage(string $viewName, array $data, int $httpStatus = 200): void
    {
        $data['adminPage'] = $viewName;
        $data['useShell'] = !in_array($viewName, ['login', 'unavailable'], true);
        if ($data['useShell']) {
            $stats = array_fill_keys(['reviewCount','processingCount','lowStockCount','activeProductsCount','customersCount'], 0);
            $pendingReviewsCount = 0;
            $shellSalesEnabled = false;
            $data['insights'] = ['paidRevenueTotal'=>0, 'paidRevenue30d'=>0, 'paidOrders30d'=>0, 'shippedCount'=>0, 'outOfStockCount'=>0, 'activeCouponsCount'=>0, 'recentOrders'=>[], 'lowStockProducts'=>[]];
            try { $shellSalesEnabled = Checkout::salesEnabled(); } catch (Throwable) {}
            try {
                $pdo = Database::connection();
                if ($pdo) {
                    $stats = AdminManagement::stats($pdo);
                    try { $pendingReviewsCount = Review::pendingCount($pdo); } catch (Throwable) {}
                    if ($viewName === 'dashboard') $data['insights'] = AdminManagement::dashboardInsights($pdo);
                }
            } catch (Throwable) {}
            $data += ['salesEnabled' => $shellSalesEnabled];
            $data['shellSalesEnabled'] = $shellSalesEnabled;
            $data = array_merge($stats, $data);
            $data['pendingReviewsCount'] = $pendingReviewsCount;
            $data['navBadges'] = ['review'=>$stats['reviewCount'], 'reviews'=>$pendingReviewsCount, 'low_stock'=>$stats['lowStockCount']];
            $data['currentJalaliDate'] = fa_date(gmdate('Y-m-d\TH:i:s\Z'), true);
        }
        http_response_code($httpStatus);
        extract($data, EXTR_SKIP);
        $file = __DIR__ . '/../views/admin/' . $viewName . '.php';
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
