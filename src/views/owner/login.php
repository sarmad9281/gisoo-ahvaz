<?php
/** @var bool $configured */
/** @var string|null $notice */
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'ورود مالک') ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <style>
        body{min-height:100vh;margin:0;display:grid;place-items:center;background:#fbf9fc;color:#2a1d33;font-family:inherit;padding:24px;box-sizing:border-box}
        .owner-card{width:min(440px,100%);box-sizing:border-box;background:#fff;border:1px solid #e6dcf0;border-radius:24px;padding:32px;box-shadow:0 18px 60px #77479b1a}
        .owner-brand{color:#865cb3;font-weight:800;font-size:14px}.owner-card h1{font-size:25px;margin:10px 0 8px}.owner-card p{color:#806e75;line-height:1.8;margin:0 0 20px}
        label{display:block;font-weight:700;margin:16px 0 7px}.owner-card input:not([type=hidden]){box-sizing:border-box;width:100%;border:1px solid #ddd0ea;border-radius:12px;padding:12px;font:inherit}
        .owner-button{width:100%;border:0;border-radius:12px;padding:13px;margin-top:22px;background:#936bbe;color:white;font:inherit;font-weight:800;cursor:pointer}
        .owner-notice{margin:16px 0;padding:12px;border-radius:12px;background: #FDECEC;color: #9E2A2A;line-height:1.8}.owner-home{display:block;margin-top:18px;text-align:center;color:#7f4fa3;text-decoration:none}
    </style>
</head>
<body>
<main class="owner-card">
    <div class="owner-brand">گیسو بیوتی · پنل مالک</div>
    <h1>ورود امن</h1>
    <p>برای مدیریت وضعیت فروشگاه، اطلاعات مالک را وارد کنید.</p>
    <?php if (!empty($notice)): ?><div class="owner-notice" role="alert"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($configured): ?>
        <form method="post" action="<?= e(url('/malek/login')) ?>" autocomplete="on">
            <?= csrf_field() ?>
            <label for="username">نام کاربری</label>
            <input id="username" name="username" autocomplete="username" required>
            <label for="password">گذرواژه</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
            <button class="owner-button" type="submit">ورود به پنل</button>
        </form>
    <?php else: ?>
        <div class="owner-notice" role="status">owner access is not configured</div>
    <?php endif; ?>
    <a class="owner-home" href="<?= e(url('/')) ?>">بازگشت به فروشگاه</a>
</main>
</body>
</html>
