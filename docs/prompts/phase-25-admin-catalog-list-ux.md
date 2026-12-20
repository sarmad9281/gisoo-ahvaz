# Phase 25 — Admin catalog list UX + catalog photos off git

## 1. Goal
On `/admin/products` (laptop and phone):

1. **فعال / غیرفعال** on the row (product stays).
2. After list actions, **stay on the same page** (page 3 stays page 3).
3. Separate **حذف عکس‌ها**: drop that product’s gallery DB rows and unlink host files. Product stays. Deactivate stays its own button.
4. **Remove** `public/assets/img/ormus/` and `public/assets/img/cyspersa/` from **git**. Photos must live only under **`public_html/uploads/`** so the next cron does not restore them. Live photos must **not** vanish on the first deploy: copy host files into uploads **before** `public_html` is wiped.

Zero storefront redesign. Zero `/malek`. Zero schema/migrations. No bulk product delete.

## 2. Current
- List: only **ویرایش**. Table is awkward on phone.
- Pagination `?page=` size 20. Save/toggle bounce to page 1.
- Deploy `rrmdir_contents($publicHtml, ['uploads'])` then copies `public/` except `uploads/`. Git JPGs under `public/assets/img/*` are rewritten every cron.
- Managed admin uploads: `uploads/products/[64 hex].jpg` + `ProductImageStorage::deleteManagedIfUnreferenced`.

## 3. List actions (POST + CSRF)
Each row:

- `is_active=1` → **غیرفعال**; else **فعال**. POST `/admin/products/{id}/toggle-active`. Toggle `products.is_active` only. 404 if missing.
- **حذف عکس‌ها** POST `/admin/products/{id}/purge-images`. Confirm: `عکس‌های این کالا از هاست پاک شود؟ کالا باقی می‌ماند.`
  - DELETE all `product_images` for that id (including cover). Product / attributes / variants / orders unchanged. `is_active` unchanged.
  - Unlink only:
    - `uploads/products/[64 hex].jpg` via `deleteManagedIfUnreferenced`
    - `uploads/catalog/ormus/` or `uploads/catalog/cyspersa/` + basename `^[a-z0-9.-]+\.jpg$` under the real uploads directory. No `..`.
  - Success notice: `عکس‌های این کالا از گالری و هاست حذف شد.` Partial: `گالری خالی شد؛ بعضی فایل‌ها روی دیسک نرفتند.`
- Redirect all of the above to the **same** list URL (`filter`, `q`, `page`).

Phone `<720px`: stack card; name, price, stock, status; **ویرایش** + **فعال/غیرفعال** + **حذف عکس‌ها** tap targets `min-height: 44px`. No hover-only actions.

## 4. Keep pagination
- Product form hidden `return_page`, `return_filter`, `return_q` from list query when opening edit.
- `saveProduct` success/error that currently go to `/admin/products` must keep those params.
- New search or filter tab → page 1. Same search pagination unchanged.
- Clamp page with existing `min($page,$pages)`.

## 5. Off git / onto uploads (first deploy must migrate)
- `git rm` all files under `public/assets/img/ormus/` and `public/assets/img/cyspersa/`. Do not add catalog JPGs back to git.
- In `deploy/deploy_pull.php` (and the same step in `deploy/release.php` if that path also wipes `public_html`): **before** wiping webroot, if `public_html/assets/img/ormus` or `cyspersa` still exist, copy `*.jpg` into `public_html/uploads/catalog/ormus|cyspersa/` (mkdir 0755). Then wipe+copy as today (`uploads` kept).
- After copy, one SQL (run by deploy only if you already have a migrate hook; otherwise document a single phpMyAdmin statement in the PR — **prefer** a PHP update in the same deploy script after copy):

```sql
UPDATE product_images SET path = CONCAT('uploads/catalog/ormus/', SUBSTRING_INDEX(path,'/',-1))
WHERE path LIKE 'img/ormus/%';
UPDATE product_images SET path = CONCAT('uploads/catalog/cyspersa/', SUBSTRING_INDEX(path,'/',-1))
WHERE path LIKE 'img/cyspersa/%';
```

- Storefront already serves `uploads/` from public_html; if cover URLs assume `assets/`, fix **only** the image URL helper so `uploads/catalog/...` and `uploads/products/...` resolve. Do not restyle cards.
- After this, purge-images unlinks uploads copies; cron cannot resurrect git JPGs.

## 6. Guardrails
- No `innerHTML`. Admin font ≥ 14.5px. Playwright: logout, CSRF, `inventory_version`.
- No **حذف کالا** on the list.
- Do not unlink outside the two catalog folders and managed product hashes.
- Do not touch bottom nav / FAB.

## 7. Tests
- Toggle; stay on `page=3`.
- Purge: no `product_images` for id; file gone under uploads; product still listed; `is_active` unchanged.
- Mobile: three actions visible.
- Repo has no `public/assets/img/ormus` or `cyspersa` JPGs.
