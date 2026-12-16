# Phase 4B migration and operational constraints

Migration `database/migrations/2026_12_12_0001_phase4b_inventory_version.sql` adds `products.inventory_version` as unsigned BIGINT, non-null, default 0. Existing rows receive 0. Apply only after a tested backup and during maintenance, on a staging copy first; this repository task did not execute SQL against any database. Fresh installations get the same column from `database/schema.sql`.

Rollback on the same schema is `ALTER TABLE products DROP COLUMN inventory_version;` (MySQL 5.7+). This loses concurrency history, so first stop admin writes. Migration rollback has not been run in this workspace. Migration is independent; no product, category, order, trigger, or cron data changes are part of it.

## Upload deployment gate

Image upload/change/delete is intentionally not wired into the admin form. No secure image decoder/encoder availability, uploads execution denial, `/assets/` URL mapping, or durable shared storage across deploys has been verified on the target host. Keep image operations disabled until deployment proves all these controls; do not treat `public/uploads/.htaccess` as proof of host configuration. Existing image rows/files are untouched.

## Sales scope

This panel does not open checkout or modify order/payment/reservation behavior. Existing site-lock and Phase 4A `/malek` guards are not changed. Never use this change as authorization to enable sales.
