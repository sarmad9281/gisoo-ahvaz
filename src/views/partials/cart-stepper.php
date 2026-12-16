<?php
/**
 * Inline cart quantity stepper (+ count - / remove).
 * Inputs: $stepperProductId, $stepperQty, $stepperMax, $stepperReturnTo, $stepperVariant ('home'|'card'|'lg'), optional $stepperManagedByWrapper (bool).
 */
$stepperPid = (int) ($stepperProductId ?? 0);
$stepperCount = max(0, (int) ($stepperQty ?? 0));
$stepperLimit = max(1, min(99, (int) ($stepperMax ?? 1)));
$stepperBack = (string) ($stepperReturnTo ?? '/');
$stepperKind = in_array(($stepperVariant ?? 'card'), ['home', 'card', 'lg'], true) ? (string) $stepperVariant : 'card';
$stepperOuter = !empty($stepperManagedByWrapper);
$stepperIsRemove = $stepperCount <= 1;
$stepperAtMax = $stepperCount >= $stepperLimit;
?>
<div class="cart-stepper cart-stepper--<?= $stepperKind ?>"<?= $stepperOuter ? '' : ' data-cart-stepper' . ($stepperCount <= 0 ? ' hidden' : '') ?> role="group" aria-label="تعداد در سبد خرید">
    <form class="cart-stepper__form" method="post" action="<?= e(url('/cart/set')) ?>" data-cart-step-form="inc">
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= $stepperPid ?>">
        <?php if (!empty($stepperVariantId)): ?><input type="hidden" name="variant_id" value="<?= (int)$stepperVariantId ?>"><?php endif; ?>
        <input type="hidden" name="quantity" value="<?= min($stepperLimit, $stepperCount + 1) ?>">
        <input type="hidden" name="return_to" value="<?= e($stepperBack) ?>">
        <button type="submit" class="cart-stepper__btn cart-stepper__btn--plus" data-cart-inc aria-label="افزایش تعداد"<?= $stepperAtMax ? ' disabled' : '' ?>>+</button>
    </form>
    <span class="cart-stepper__value" data-cart-qty aria-live="polite"><?= fa_num($stepperCount) ?></span>
    <form class="cart-stepper__form" method="post" action="<?= e(url('/cart/set')) ?>" data-cart-step-form="dec">
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= $stepperPid ?>">
        <?php if (!empty($stepperVariantId)): ?><input type="hidden" name="variant_id" value="<?= (int)$stepperVariantId ?>"><?php endif; ?>
        <input type="hidden" name="quantity" value="<?= max(0, $stepperCount - 1) ?>">
        <input type="hidden" name="return_to" value="<?= e($stepperBack) ?>">
        <button type="submit" class="cart-stepper__btn cart-stepper__btn--minus<?= $stepperIsRemove ? ' is-remove' : '' ?>" data-cart-dec aria-label="<?= $stepperIsRemove ? 'حذف از سبد خرید' : 'کاهش تعداد' ?>">
            <span class="cart-stepper__minus-glyph" aria-hidden="true">−</span>
            <svg class="cart-stepper__trash-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
        </button>
    </form>
</div>
