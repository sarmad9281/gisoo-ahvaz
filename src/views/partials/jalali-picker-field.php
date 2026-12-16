<?php $pickerPairWith = $pickerPairWith ?? null; $pickerDisplay = Jalali::formatDateTime($pickerValue, true, true); ?>
<label class="admin-label"><?= e($pickerLabel) ?></label>
<div class="jwp-field">
    <input type="hidden" name="<?= e($pickerName) ?>" value="<?= e(Jalali::toInputValue($pickerValue)) ?>" data-jwp-value<?= $pickerRequired ? ' data-jwp-required="1"' : '' ?><?= $pickerPairWith ? ' data-jwp-after="' . e($pickerPairWith) . '"' : '' ?>>
    <button type="button" class="admin-input jwp-trigger" data-jwp-trigger data-jwp-label="<?= e($pickerLabel) ?>" data-jwp-now="<?= e(Jalali::nowInputValue()) ?>" aria-haspopup="dialog"><span data-jwp-display class="<?= $pickerDisplay === '' ? 'jwp-placeholder' : '' ?>"><?= e($pickerDisplay ?: 'انتخاب تاریخ و ساعت') ?></span><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/></svg></button>
    <?php if (!$pickerRequired): ?><button type="button" class="jwp-clear-inline" data-jwp-clear aria-label="پاک کردن" <?= $pickerDisplay === '' ? 'hidden' : '' ?>>×</button><?php endif; ?>
</div><p class="admin-error jwp-error" data-jwp-error hidden role="alert"></p>
