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
})();
