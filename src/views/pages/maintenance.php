<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>بازگشت به‌زودی | گیسو بیوتی</title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <style>
        body{min-height:100vh;margin:0;display:grid;place-items:center;padding:24px;box-sizing:border-box;background:#fff8fa;color:#35242c;font-family:inherit}
        .maintenance{width:min(560px,100%);box-sizing:border-box;text-align:center;padding:42px 32px;background:#fff;border:1px solid #f2dce5;border-radius:26px;box-shadow:0 20px 60px #9b47631a}
        .mark{margin:0 auto 18px;width:58px;height:58px;border-radius:20px;display:grid;place-items:center;background:#fff0f5;color:#d9437d;font-size:26px;font-weight:900}
        .brand{font-weight:800;color:#d9437d}.maintenance h1{font-size:27px;margin:12px 0}.maintenance p{white-space:pre-line;color:#806e75;line-height:2;margin:0}
    </style>
</head>
<body>
<main class="maintenance">
    <div class="mark" aria-hidden="true">گ</div>
    <div class="brand">گیسو بیوتی</div>
    <h1>به‌زودی بازمی‌گردیم</h1>
    <p><?= e($maintenanceMessage ?? 'فروشگاه گیسو بیوتی در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.') ?></p>
</main>
</body>
</html>
