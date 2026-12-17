# Phase 15 — Delete image files from disk + white product photo stage

## 1. Goal
When an admin **replaces** or **deletes** a product/category image (or deletes a product if that action exists), the **file on the host must be unlinked** so disk usage drops. Today `ProductImageStorage::deleteManagedIfUnreferenced()` always returns `false` and old `uploads/products/{64hex}.jpg` files can remain forever.

Also: product photos on the storefront sit on a **white** stage (`object-fit: contain` on `#fff`), not cropped dark fills.

**Do not** invent fake branded catalog photos (Lancôme/Dior/etc.) in this PR. Filling every live product image is a follow-up once GC is safe (live catalog is in the DB, not git).

## 2. Guardrails
- Zero schema/migrations/contract changes.
- Only unlink files matching `uploads/products/[a-f0-9]{64}.jpg` via existing `ProductImageStorage::deleteManaged()`. Never unlink `icons/3d`, receipts, or arbitrary paths.
- Unlink **after** the DB transaction commits successfully. If commit fails, keep the old file (current write-transaction behavior for the *new* file stays).
- Do not `unlink` if another `product_images.path` (or homepage/banner path) still references the same relative path (`COUNT(*)` **in the same committed transaction** before delete, or delete only the path just removed from DB).
- Receipts (`ReceiptStorage`) unchanged.
- Playwright: keep `form.add-to-cart`, image_action keep/delete, conflict notices. Add a test that replace/delete actually removes the file in CI uploads dir if feasible; otherwise unit-style integration in `tests/integration`.
- Zero `innerHTML`. `/malek` footer untouched.

## 3. Product images — actually delete files
In `AdminController::saveProduct` after successful commit, when `$oldImagePath` was replaced or `image_action=delete`: call `ProductImageStorage::deleteManaged($oldImagePath)` **if** no remaining row in `product_images` has that path.

`AdminController::deleteProductGalleryImage` / `AdminManagement::deleteGallery`: after deleting the DB row, unlink that path the same way.

If a **product delete** endpoint does not exist: **do not** add a full destructive product delete (orders/FK). Only GC files when the **image row** is removed. (Optional tiny follow-up, not this PR: deactivate product.)

Fix `deleteManagedIfUnreferenced` **or stop using it**; the real path is: known unreferenced managed jpg → `deleteManaged`. Do not leave a function that pretends to GC but always returns false without a comment pointing to the new call sites.

Homepage banner/highlight/story uploads: if they use the same `uploads/products/{hash}.jpg` pattern, unlink on replace/delete too. If they use another folder, apply the same “unlink after commit if unreferenced” rule for that managed folder only (do not invent a broad rm).

## 4. Category images
If category `image` is an uploaded managed file (not `icons/3d/*.svg`): on replace/clear in category save, unlink the old managed file the same way. Do **not** unlink bundled SVGs.

## 5. White stage (storefront CSS only)
For product cards, home cards, product gallery main image:

- Media background `#FFFFFF`
- Raster photos: `object-fit: contain` (not cover) so the product sits on white without cropping
- Keep `.product-card__media--svg` as `contain` + padding as now
- Do not make category **icon** tiles a huge white empty box; only product photos

## 6. Tests
- `php -l`
- Integration: write a fake managed jpg into the uploads dir, insert `product_images` row, run gallery delete or main replace, assert file is gone; assert a still-referenced file is **not** unlinked.
- Phase 4A green.

## 7. Out of scope
AI/stock dumps of 15 branded products, Enamad, footer, variants form.
