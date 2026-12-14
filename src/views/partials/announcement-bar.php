<?php
$announcementMessages = [
    'ارسال سریع در اهواز — همان روز یا حداکثر ۲۴ ساعت',
    'ضمانت اصالت کالا — اورجینال و باکیفیت',
    'ارسال به سراسر ایران با پست',
];
?>
<div class="announcement-bar" aria-label="اطلاعیه‌های فروشگاه">
    <div class="announcement-bar__track">
        <?php foreach ($announcementMessages as $announcementIndex => $announcementMessage): ?>
            <span class="announcement-bar__item<?= $announcementIndex === 0 ? ' is-active' : '' ?>"><?= e($announcementMessage) ?></span>
        <?php endforeach; ?>
    </div>
</div>
