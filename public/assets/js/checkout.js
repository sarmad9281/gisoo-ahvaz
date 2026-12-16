(() => {
  'use strict';

  const MAX_BYTES = 1572864;
  const ALLOWED_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
  const digits = (n) => String(n).replace(/\d/g, (x) => '۰۱۲۳۴۵۶۷۸۹'[Number(x)]);
  const money = (n) => digits(Math.max(0, Number(n) || 0).toLocaleString('en-US').replace(/,/g, '٬')) + ' تومان';
  const formatSize = (bytes) => bytes >= 1048576
    ? digits((bytes / 1048576).toFixed(2).replace(/\.?0+$/, '')) + ' مگابایت'
    : digits(Math.max(1, Math.ceil(bytes / 1024))) + ' کیلوبایت';

  async function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text);
      return;
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    const ok = document.execCommand('copy');
    ta.remove();
    if (!ok) throw new Error('copy-failed');
  }

  document.querySelectorAll('[data-copy]').forEach((button) => {
    let resetTimer = null;
    button.addEventListener('click', async () => {
      if (!button.dataset.copyLabel) button.dataset.copyLabel = button.textContent.trim();
      const value = button.dataset.copy || '';
      if (!value) return;
      try {
        await copyText(value);
        button.textContent = 'کپی شد ✓';
        button.classList.add('is-copied');
      } catch (_) {
        button.textContent = 'کپی ممکن نشد';
      }
      clearTimeout(resetTimer);
      resetTimer = setTimeout(() => {
        button.textContent = button.dataset.copyLabel;
        button.classList.remove('is-copied');
      }, 2000);
    });
  });

  const root = document.querySelector('[data-checkout]');
  if (!root) return;

  const form = root.querySelector('[data-shipping-form]');
  const receipt = root.querySelector('[data-receipt-form]');
  if (!form || !receipt) return;

  const stepOne = root.querySelector('[data-step-one]');
  const stepTwo = root.querySelector('[data-step-two]');
  const fileInput = receipt.elements.receipt;
  const receiptSubmit = receipt.querySelector('[type="submit"]');
  const shippingSubmit = form.querySelector('[type="submit"]');
  const uploadError = receipt.querySelector('[data-upload-error]');
  const uploadPreview = receipt.querySelector('[data-upload-preview]');
  const uploadHint = receipt.querySelector('[data-upload-hint]');
  const recipientDetails = root.querySelector('[data-recipient-details]');
  const recipientSummary = root.querySelector('[data-recipient-summary]');
  const couponDetails = root.querySelector('[data-coupon-details]');
  const noteDetails = root.querySelector('[data-note-details]');
  const summaryDetails = root.querySelector('.checkout-summary-details');
  const formError = root.querySelector('[data-form-error]');
  const couponMsg = root.querySelector('[data-coupon-message]');
  const progressNav = root.querySelector('.checkout-progress');
  const subtotal = Number(root.dataset.subtotal) || 0;
  const ahvazCost = Number(root.dataset.ahvaz) || 0;
  const postCost = Number(root.dataset.post) || 0;

  let discount = Number(root.dataset.initialDiscount) || 0;
  let objectUrl = null;

  if (recipientDetails && recipientDetails.dataset.compact === '1') {
    recipientDetails.open = false;
  }
  if (summaryDetails && window.matchMedia('(min-width: 900px)').matches) {
    summaryDetails.open = true;
  }

  function updateRecipientSummary() {
    if (!recipientSummary) return;
    const name = form.elements.recipient_name.value.trim();
    const mobile = form.elements.recipient_mobile.value.trim();
    const parts = [name, mobile].filter(Boolean);
    recipientSummary.textContent = parts.length ? 'گیرنده: ' + parts.join(' · ') : 'مشخصات گیرنده';
  }

  function setDiscountDisplay(value) {
    const row = root.querySelector('[data-live-discount-row]');
    const el = root.querySelector('[data-live-discount]');
    if (el) el.textContent = '− ' + money(value);
    if (row) row.hidden = value <= 0;
  }

  function updateSummary() {
    const isAhvaz = form.elements.province.value === 'خوزستان' && form.elements.city.value.trim() === 'اهواز';
    const cost = isAhvaz ? ahvazCost : postCost;
    const total = Math.max(0, subtotal + cost - discount);
    const liveShipping = root.querySelector('[data-live-shipping]');
    const liveTotal = root.querySelector('[data-live-total]');
    const liveTotalInner = root.querySelector('[data-live-total-inner]');
    if (liveShipping) liveShipping.textContent = money(cost);
    if (liveTotal) liveTotal.textContent = money(total);
    if (liveTotalInner) liveTotalInner.textContent = money(total);
    setDiscountDisplay(discount);
    root.querySelectorAll('[data-delivery]').forEach((btn) => {
      btn.classList.toggle('is-selected', (btn.dataset.delivery === 'ahvaz') === isAhvaz);
    });
  }

  function showStep(n) {
    stepOne.hidden = n !== 1;
    stepTwo.hidden = n !== 2;
    const subtitle = root.querySelector('[data-step-subtitle]');
    if (subtitle) {
      subtitle.textContent = n === 1
        ? 'فقط بگو بسته‌ت رو کجا بفرستیم'
        : 'یه قدم تا ثبت نهایی و آماده‌سازی بسته‌ت';
    }
    if (progressNav) {
      progressNav.style.setProperty('--progress-pct', n === 1 ? '0%' : '50%');
      progressNav.querySelectorAll('.checkout-progress__item').forEach((item, i) => {
        const isDone = i < n - 1;
        const isCurrent = i === n - 1;
        item.classList.toggle('is-done', isDone);
        item.classList.toggle('is-current', isCurrent);
        if (isCurrent) item.setAttribute('aria-current', 'step');
        else item.removeAttribute('aria-current');
        const badge = item.querySelector('span');
        if (badge) badge.textContent = isDone ? '✓' : digits(i + 1);
      });
    }
    root.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function showFormError(message) {
    if (!formError) return;
    formError.textContent = message;
    formError.hidden = !message;
  }

  form.elements.coupon_code.addEventListener('input', () => {
    discount = 0;
    if (couponMsg) { couponMsg.textContent = ''; couponMsg.hidden = true; couponMsg.classList.remove('is-error', 'is-ok'); }
    updateSummary();
  });

  ['recipient_name', 'recipient_mobile'].forEach((name) => {
    form.elements[name].addEventListener('input', updateRecipientSummary);
  });

  ['province', 'city'].forEach((name) => {
    form.elements[name].addEventListener('input', updateSummary);
    form.elements[name].addEventListener('change', updateSummary);
  });

  root.querySelectorAll('[data-delivery]').forEach((button) => {
    button.addEventListener('click', () => {
      if (button.dataset.delivery === 'ahvaz') {
        form.elements.province.value = 'خوزستان';
        form.elements.city.value = 'اهواز';
      } else {
        if (form.elements.city.value.trim() === 'اهواز') form.elements.city.value = '';
        if (form.elements.province.value === 'خوزستان' && form.elements.city.value.trim() === '') {
          form.elements.province.value = '';
        }
        form.elements.province.focus();
      }
      updateSummary();
    });
  });

  root.querySelectorAll('[data-saved-address]').forEach((button) => {
    button.addEventListener('click', () => {
      const d = button.dataset;
      const map = {
        recipient_name: 'name',
        recipient_mobile: 'mobile',
        province: 'province',
        city: 'city',
        postal_code: 'postal',
        address_line: 'address',
      };
      for (const [field, key] of Object.entries(map)) {
        form.elements[field].value = d[key] || '';
      }
      root.querySelectorAll('[data-saved-address]').forEach((b) => b.classList.toggle('is-selected', b === button));
      updateRecipientSummary();
      updateSummary();
    });
  });

  async function applyCoupon(clear) {
    if (clear) form.elements.coupon_code.value = '';
    const data = new FormData();
    data.append('_token', form.elements._token.value);
    data.append('coupon_code', form.elements.coupon_code.value);
    try {
      const response = await fetch(root.dataset.couponUrl, {
        method: 'POST',
        body: data,
        headers: { Accept: 'application/json' },
      });
      const result = await response.json();
      if (result.redirect) {
        window.location.href = result.redirect;
        return;
      }
      if (couponMsg) {
        couponMsg.hidden = false;
        couponMsg.classList.remove('is-error', 'is-ok');
      }
      if (!result.ok) {
        discount = 0;
        if (couponMsg) {
          couponMsg.textContent = result.error || 'کد معتبر نیست.';
          couponMsg.classList.add('is-error');
        }
      } else {
        discount = Number(result.discount) || 0;
        form.elements.coupon_code.value = result.code || '';
        if (couponMsg) {
          couponMsg.textContent = result.cleared ? 'کد تخفیف حذف شد.' : 'کد تخفیف اعمال شد ✓';
          couponMsg.classList.add('is-ok');
        }
      }
      updateSummary();
    } catch (_) {
      if (couponMsg) {
        couponMsg.hidden = false;
        couponMsg.textContent = 'ارتباط با سرور برقرار نشد.';
        couponMsg.classList.remove('is-ok');
        couponMsg.classList.add('is-error');
      }
    }
  }

  root.querySelector('[data-coupon-apply]')?.addEventListener('click', () => applyCoupon(false));
  root.querySelector('[data-coupon-clear]')?.addEventListener('click', () => applyCoupon(true));

  root.querySelector('[data-edit-address]')?.addEventListener('click', (event) => {
    event.preventDefault();
    showStep(1);
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    showFormError('');
    const prevLabel = shippingSubmit ? shippingSubmit.textContent : '';
    if (shippingSubmit) {
      shippingSubmit.disabled = true;
      shippingSubmit.textContent = 'در حال بررسی...';
    }
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { Accept: 'application/json' },
      });
      const r = await response.json();
      if (r.redirect) {
        window.location.href = r.redirect;
        return;
      }
      if (!r.ok) {
        const errs = r.errors || {};
        if ((errs.recipient_name || errs.recipient_mobile) && recipientDetails) recipientDetails.open = true;
        if (errs.coupon_code && couponDetails) couponDetails.open = true;
        if (errs.note && noteDetails) noteDetails.open = true;
        showFormError(Object.values(errs).join(' · ') || 'لطفاً فیلدهای مشخص‌شده را بررسی کنید.');
        return;
      }
      const oldAlert = root.querySelector('[data-step-two-alert]');
      if (oldAlert) oldAlert.remove();

      discount = Number(r.discount) || 0;
      updateSummary();
      receipt.elements.preview_token.value = r.preview_token;

      const previewAddress = root.querySelector('[data-preview-address]');
      if (previewAddress) {
        previewAddress.textContent = [
          r.address.recipient_name,
          r.address.province + '، ' + r.address.city,
          r.address.address_line,
          r.shipping.label,
        ].filter(Boolean).join(' · ');
      }
      const previewSubtotal = root.querySelector('[data-preview-subtotal]');
      const previewDiscount = root.querySelector('[data-preview-discount]');
      const previewDiscountRow = root.querySelector('[data-preview-discount-row]');
      const previewShipping = root.querySelector('[data-preview-shipping]');
      const previewTotal = root.querySelector('[data-preview-total]');
      if (previewSubtotal) previewSubtotal.textContent = money(r.subtotal);
      if (previewDiscount) previewDiscount.textContent = '− ' + money(discount);
      if (previewDiscountRow) previewDiscountRow.hidden = discount <= 0;
      if (previewShipping) previewShipping.textContent = money(r.shipping.cost);
      if (previewTotal) previewTotal.textContent = money(r.total);

      const copyTotalBtn = root.querySelector('[data-copy-total]');
      const copyCardBtn = root.querySelector('[data-copy-card]');
      const cardNumberEl = root.querySelector('[data-card-number]');
      const cardOwnerEl = root.querySelector('[data-card-owner]');
      if (copyTotalBtn) copyTotalBtn.dataset.copy = String(r.total);
      if (copyCardBtn) copyCardBtn.dataset.copy = r.card.number;
      if (cardNumberEl) cardNumberEl.textContent = r.card.number.replace(/(.{4})(?=.)/g, '$1 ');
      if (cardOwnerEl) cardOwnerEl.textContent = r.card.owner;

      showStep(2);
    } catch (_) {
      showFormError('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.');
    } finally {
      if (shippingSubmit) {
        shippingSubmit.disabled = false;
        shippingSubmit.textContent = prevLabel;
      }
    }
  });

  function checkFile() {
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = null;
    }
    const file = fileInput.files && fileInput.files[0];
    let message = '';
    if (file && file.size > MAX_BYTES) {
      message = 'حجم این تصویر بیشتر از ۱.۵ مگابایت است. لطفاً تصویر کم‌حجم‌تری (یا اسکرین‌شات) انتخاب کنید.';
    } else if (file && file.type && !ALLOWED_TYPES.has(file.type)) {
      message = 'فقط تصویر JPEG، PNG یا WebP معتبر انتخاب کنید.';
    }
    if (message) fileInput.value = '';
    const valid = Boolean(fileInput.files && fileInput.files[0]);
    if (uploadError) {
      uploadError.hidden = !message;
      uploadError.textContent = message;
    }
    if (uploadPreview) uploadPreview.hidden = !valid;
    if (receiptSubmit) receiptSubmit.disabled = !valid;
    if (uploadHint) uploadHint.hidden = valid;
    if (valid && uploadPreview) {
      const selected = fileInput.files[0];
      objectUrl = URL.createObjectURL(selected);
      const img = uploadPreview.querySelector('img');
      const nameEl = uploadPreview.querySelector('[data-upload-name]');
      if (img) img.src = objectUrl;
      if (nameEl) nameEl.textContent = selected.name + ' · ' + formatSize(selected.size);
    }
  }

  fileInput.addEventListener('change', checkFile);

  const dropzone = root.querySelector('[data-dropzone]');
  if (dropzone) {
    ['dragenter', 'dragover'].forEach((type) => {
      dropzone.addEventListener(type, (event) => {
        event.preventDefault();
        dropzone.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach((type) => {
      dropzone.addEventListener(type, () => dropzone.classList.remove('is-dragover'));
    });
    dropzone.addEventListener('drop', (event) => {
      event.preventDefault();
      if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length) {
        try {
          fileInput.files = event.dataTransfer.files;
          checkFile();
        } catch (_) {}
      }
    });
  }

  receipt.addEventListener('submit', () => {
    if (receiptSubmit) {
      receiptSubmit.disabled = true;
      receiptSubmit.textContent = 'در حال ثبت سفارش...';
    }
  });

  window.addEventListener('pagehide', () => {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
  });

  updateRecipientSummary();
  updateSummary();
  checkFile();
})();
