<?php

declare(strict_types=1);

final class ReviewController extends Controller
{
    public function store(string $rawProductId): void
    {
        if (!csrf_verify()) { http_response_code(419); echo 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.'; return; }
        $id=filter_var($rawProductId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $pdo=Database::connection();
        if (!$pdo) { http_response_code(503); echo 'سرویس موقتاً در دسترس نیست.'; return; }
        if ($id===false) { http_response_code(404); return; }
        $stmt=$pdo->prepare('SELECT p.slug FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.is_active=1 AND c.is_active=1'); $stmt->execute([$id]); $slug=$stmt->fetchColumn();
        if (!is_string($slug)) { http_response_code(404); return; }
        $rawUser=$_SESSION['user_id']??null; $user=is_scalar($rawUser)?filter_var((string)$rawUser,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
        $target='/product/'.$slug.'#reviews';
        if ($user===false || !User::findActiveCustomerById((int)$user)) { flash_set('error','برای ثبت امتیاز و دیدگاه ابتدا وارد حساب کاربری شوید.'); redirect('/auth?return_to='.rawurlencode($target)); return; }
        $rawRating=$_POST['rating']??null; $rating=is_scalar($rawRating)?filter_var((string)$rawRating,FILTER_VALIDATE_INT):false;
        $comment=is_string($_POST['comment']??null)?$_POST['comment']:'';
        $result=Review::submit($pdo,(int)$id,(int)$user,$rating===false?0:(int)$rating,$comment);
        flash_set($result['ok']?'success':'error',$result['ok']?'دیدگاه شما ثبت شد و پس از بررسی مدیریت منتشر می‌شود.':$result['message']); redirect($target);
    }
}
