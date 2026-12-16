<?php
$progressStep = max(1, min(3, (int) ($progressStep ?? 1)));
$progressPct = $progressStep === 1 ? 0 : ($progressStep === 2 ? 50 : 100);
?>
<nav class="checkout-progress" aria-label="مراحل سفارش" style="--progress-pct: <?= $progressPct ?>%">
    <span class="checkout-progress__track" aria-hidden="true"><span class="checkout-progress__fill" data-progress-fill></span></span>
    <?php foreach ([1 => 'نشانی', 2 => 'واریز و رسید', 3 => 'ثبت شد!'] as $number => $label): ?>
        <?php $isDone = $progressStep > $number || $progressStep === 3; $isCurrent = $progressStep === $number; ?>
        <div class="checkout-progress__item<?= $isDone ? ' is-done' : '' ?><?= $isCurrent ? ' is-current' : '' ?>"<?= $isCurrent ? ' aria-current="step"' : '' ?>>
            <span><?= e($isDone ? '✓' : fa_num($number)) ?></span>
            <b><?= e($label) ?></b>
        </div>
    <?php endforeach; ?>
</nav>
