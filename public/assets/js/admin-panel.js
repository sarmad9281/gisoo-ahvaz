(() => {
  'use strict';
  document.documentElement.classList.add('has-panel-js');
  const sidebar = document.getElementById('panelSidebar');
  const overlay = document.getElementById('panelOverlay');
  const opener = document.querySelector('[data-panel-menu-open]');
  const media = window.matchMedia('(min-width: 960px)');
  const close = () => {
    const wasOpen = !!sidebar?.classList.contains('is-open');
    sidebar?.classList.remove('is-open');
    sidebar?.removeAttribute('role'); sidebar?.removeAttribute('aria-modal');
    if (overlay) overlay.hidden = true;
    document.body.classList.remove('panel-menu-open');
    opener?.setAttribute('aria-expanded', 'false');
    if (wasOpen) opener?.focus();
  };
  opener?.addEventListener('click', () => {
    if (!sidebar || !overlay || media.matches) return;
    sidebar.classList.add('is-open'); sidebar.setAttribute('role', 'dialog'); sidebar.setAttribute('aria-modal', 'true');
    overlay.hidden = false; document.body.classList.add('panel-menu-open'); opener.setAttribute('aria-expanded', 'true');
    sidebar.querySelector('[data-panel-menu-close]')?.focus();
  });
  document.querySelector('[data-panel-menu-close]')?.addEventListener('click', close);
  overlay?.addEventListener('click', close);
  document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
  media.addEventListener('change', close);
  document.querySelectorAll('[data-copy-text]').forEach(button => button.addEventListener('click', async () => {
    if (button.dataset.copyBusy || !navigator.clipboard?.writeText) return;
    button.dataset.copyBusy = '1'; const original = button.textContent;
    try { await navigator.clipboard.writeText(button.dataset.copyText || ''); button.textContent = 'کپی شد ✓'; }
    catch (_) { delete button.dataset.copyBusy; return; }
    setTimeout(() => { button.textContent = original; delete button.dataset.copyBusy; }, 1800);
  }));
  document.querySelectorAll('[data-variant-guide]').forEach(guide => {
    const type = guide.querySelector('[data-variant-type]');
    const row = guide.querySelector('[data-variant-unit-row]');
    const unit = guide.querySelector('[data-variant-unit]');
    const sync = () => {
      const choices = type.value === 'حجم' ? ['میلی‌لیتر', 'لیتر', ...(unit.querySelector('option[value="__original"]') ? ['__original'] : [])] : type.value === 'سایز' ? ['بدون واحد', 'سانتی‌متر', 'عدد'] : [];
      row.hidden = choices.length === 0;
      Array.from(unit.options).forEach(option => { option.hidden = choices.length > 0 && !choices.includes(option.value); });
      if (choices.length && !choices.includes(unit.value)) unit.value = choices[0];
    };
    type.addEventListener('change', sync); sync();
  });
  document.querySelectorAll('[data-print-page]').forEach(button => button.addEventListener('click', () => window.print()));
  const message = document.getElementById('site-lock-message'); const preview = document.querySelector('[data-lock-preview]');
  if (message && preview) { const sync = () => { preview.textContent = message.value.trim() || 'فروشگاه گیسو بیوتی در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.'; }; message.addEventListener('input', sync); sync(); }
  const product = document.querySelector('[data-deal-product]');
  const original = document.querySelector('[data-deal-price]');
  const sale = document.querySelector('[data-deal-sale]');
  const percent = document.querySelector('[data-deal-percent]');
  const image = document.querySelector('[data-deal-image]');
  if (product && original && sale && percent && image) {
    const fromSale = () => { const price = Number(original.value); percent.value = sale.value !== '' && Number(sale.value) > 0 && price > 0 ? Math.max(0, Math.min(99, Math.round((1 - Number(sale.value) / price) * 100))) : (sale.value !== '' && Number(sale.value) === 0 ? '0' : ''); };
    const select = () => { const option = product.selectedOptions[0]; original.value = option?.value ? option.dataset.price : ''; sale.value = option?.value ? option.dataset.sale : ''; image.hidden = !option?.dataset.image; if (option?.dataset.image) image.src = option.dataset.image; else image.removeAttribute('src'); fromSale(); };
    product.addEventListener('change', select);
    sale.addEventListener('input', fromSale);
    percent.addEventListener('input', () => { const price=Number(original.value), value=Number(percent.value); if (percent.value==='' || price<=0) sale.value=''; else if (value === 0) sale.value='0'; else if (Number.isInteger(value) && value>0 && value<=99) { sale.value=String(Math.round(price*(100-value)/100)); if (Number(sale.value) === 0) percent.value='0'; } });
    select();
  }
})();
