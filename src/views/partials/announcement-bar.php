<?php
$announcementMessages = [
    'ارسال سریع در اهواز — همان روز یا حداکثر ۲۴ ساعت',
    'ضمانت اصالت کالا — اورجینال و باکیفیت',
    'ارسال به سراسر ایران با پست',
];
?>
<div class="announcement-bar" aria-label="اطلاعیه‌های فروشگاه">
    <div class="announcement-bar__track">
        <?php for ($halfIndex = 0; $halfIndex < 2; $halfIndex++): ?>
            <div class="announcement-bar__half">
                <?php for ($repeatIndex = 0; $repeatIndex < 3; $repeatIndex++): ?>
                    <?php foreach ($announcementMessages as $announcementMessage): ?>
                        <span class="announcement-bar__item"<?= $halfIndex === 0 && $repeatIndex === 0 ? '' : ' aria-hidden="true"' ?>><?= e($announcementMessage) ?></span>
                    <?php endforeach; ?>
                <?php endfor; ?>
            </div>
        <?php endfor; ?>
    </div>
</div>
