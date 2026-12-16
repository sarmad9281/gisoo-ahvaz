<?php
/** @var string $file */
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'پنل مدیریت | گیسو بیوتی') ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/jalali-wheel-picker.css')) ?>">
    <script defer src="<?= e(asset('js/jalali-wheel-picker.js')) ?>"></script>
    <style>
        :root{color-scheme:light}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#fbf9fc;color:#2a1d33;font-family:inherit}.admin-wrap{width:min(900px,calc(100% - 28px));margin:28px auto 56px}.admin-head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}.admin-brand{font-size:14px;font-weight:800;color: #6D4894}.admin-brand a{color:inherit;text-decoration:none}.admin-head h1{font-size:clamp(22px,5vw,30px);margin:7px 0 0}.admin-card{background:#fff;border:1px solid #e6dcf0;border-radius:20px;padding:clamp(17px,4vw,28px);margin:15px 0;box-shadow:0 14px 44px #77479b10}.admin-card h2{font-size:19px;margin:0 0 10px}.admin-card p{color: #746382;line-height:1.85;margin:8px 0}.admin-notice{margin:14px 0;padding:12px 14px;border-radius:12px;background:#eaf8f1;color:#28784f;line-height:1.8}.admin-error{margin:8px 0;color:#a33131;font-size:14px;line-height:1.7}.admin-alert{padding:12px;border-radius:12px;background: #FDECEC;color: #9E2A2A;line-height:1.8}.admin-label{display:block;font-weight:750;margin:17px 0 7px}.admin-input{display:block;width:100%;min-height:48px;border:1px solid #ddd0ea;border-radius:12px;padding:11px 13px;background:#fff;color:#2a1d33;font:inherit}.admin-input:focus{outline:3px solid #865cb33d;border-color:#865cb3}.admin-input--ltr{direction:ltr;text-align:left;unicode-bidi:plaintext}.admin-hint{font-size:13px;color: #746382;line-height:1.8}.admin-button{display:inline-flex;align-items:center;justify-content:center;min-height:46px;border:0;border-radius:12px;padding:10px 18px;background:#936bbe;color:#fff;font:inherit;font-weight:800;text-decoration:none;cursor:pointer}.admin-button--quiet{background:#f3edf9;color:#63408a}.admin-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.admin-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.admin-radio{display:flex;gap:10px;align-items:flex-start;padding:13px;border:1px solid #ddd0ea;border-radius:13px;margin:10px 0;line-height:1.75}.admin-radio input{margin-top:5px;accent-color: #8E65BA}.admin-value{font-weight:800;overflow-wrap:anywhere}.admin-status{display:inline-flex;padding:8px 12px;border-radius:999px;background: #F3EDF9;color: #63408A;font-weight:800}.admin-nav{display:flex;gap:10px;flex-wrap:wrap}.admin-nav a:not(.admin-button){color:#63408a}.admin-form{margin:0}@media(max-width:560px){.admin-wrap{width:calc(100% - 20px);margin-top:14px}.admin-grid{grid-template-columns:1fr}.admin-card{border-radius:16px}.admin-actions>*{flex:1 1 100%}}
    </style>
</head>
<body>
<main class="admin-wrap">
    <?php require $file; ?>
</main>
</body>
</html>
