# Phase 4B deployment gates, uploads, and rollback

## Inventory migration

`database/migrations/2026_12_12_0001_phase4b_inventory_version.sql` adds `products.inventory_version` as unsigned BIGINT, non-null, default 0. It checks `information_schema` and is safe to execute again on MySQL 5.7+; rows already present receive version 0. The fresh-install schema has the same column. The CI migration test uses a populated disposable database and exercises first apply, repeat apply, duplicate-column DDL failure, rollback, and data preservation.

Rollback is `ALTER TABLE products DROP COLUMN inventory_version;`. **Rollback ordering matters:** first stop admin writes and deploy the pre-Phase-4B application from the PR base revision `be4f4fe6698b39c045b15edf62a6abc631c41ea0` (or another verified revision that does not query/update `inventory_version`); only then drop the column. Never leave PR #66 code running after dropping the column: its admin list/edit/CAS SQL requires it and will fail. The rollback test validates schema/data only; CI does not execute the old application against the rolled-back schema. Production databases have not been inspected or modified.

## Product-image pipeline

The admin accepts one file as the primary cover: JPEG, PNG, or WebP; maximum input 5 MiB. It checks PHP upload status and actual byte size, `fileinfo` MIME, decoded image type/dimensions, an 8,000-pixel side limit, 24-million-pixel limit, and estimated available memory. GD decodes the bytes, downsamples to a maximum 4,000-pixel side, composites transparency on white, and writes a fresh JPEG (retrying lower quality until output is at most 5 MiB). Original metadata and appended/polyglot bytes are not copied. Missing GD/fileinfo/encoder, PHP upload limits, memory, storage, malformed content, or output errors fail closed and preserve the old DB row/file.

Stored files use random 256-bit names under `uploads/products/`; only the first `product_images` row is replaced/deleted. Other gallery rows remain. A new encoded file is written before the DB transaction; the main row changes in the same transaction as product edits; on transaction failure the new file is removed and the old path remains. The old file is unlinked only after commit and only if it matches this feature's strict generated path pattern. `asset('uploads/products/...')` maps to the public `/uploads/products/...` URL and filemtime versioning; ordinary `asset()` URLs remain under `/assets/`.

The repo deployment scripts and FTP workflow preserve/exclude runtime `uploads/` contents; a disposable CI test runs the shell deploy script against a temporary target with sentinel upload and config files. Apache `.htaccess` disables CGI/PHP handlers and assigns JPEGs to the static default handler. **Release blocker:** this does not prove the actual DirectAdmin server honors `.htaccess`/`AllowOverride`, PHP-FPM handler precedence, filesystem ownership/writability, web-root mapping, backup policy, or persistence after the operator's real deploy process. Verify these on a non-production staging host before enabling uploads in production. A non-Apache/Nginx host must configure equivalent static-only handling. Do not infer host safety from CI.

### Ambiguous image commit recovery

A product-image file is staged before the DB transaction commits. If `PDO::commit()` is attempted but does not return a positive acknowledgement, the application treats the result as **unknown**: it does not unlink either the staged new image or the prior image, logs the product ID and staged relative path, and asks the admin to refresh/check the product without immediately resubmitting. A best-effort rollback after an ambiguous commit is not considered proof that the commit did not happen. Thus a possible unreferenced file can remain; this is intentionally safer than a DB row pointing to a deleted image.

For an approved later reconciliation, compare the logged product ID/path with `SELECT id,path FROM product_images WHERE product_id = ?` and verify `SELECT COUNT(*) FROM product_images WHERE path = ?` before any cleanup. Keep any referenced file. The normal confirmed-commit cleanup checks all rows for references and retains the old file if the check fails or any reference remains. Do not infer a commit result from the browser message alone, and do not perform this reconciliation against production as part of CI.

## Category hierarchy and cart behavior

Categories can optionally have a parent. Server validation rejects missing/inactive parents and cycles; deactivating a parent is blocked while any active descendant exists. Disable active children first. This prevents an active child from remaining visible under a hidden parent. No category or product is hard-deleted.

Unavailable cart lines (inactive product/category or zero stock) are retained and counted, clearly identified as unavailable; products hidden by category/product status are redacted in cart UI, contribute no amount, and cannot be added or quantity-edited by direct POST. Explicit remove works; clear requires confirmation. Guest-to-customer merge keeps inactive/out-of-stock lines and sums quantities without clamping. A transactional merge failure leaves source rows intact, stores retryable guest IDs in session, and shows a notice; successful retry is attempted before serving the customer cart. No line is silently discarded.
