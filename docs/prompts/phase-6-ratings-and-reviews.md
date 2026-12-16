# Phase 6 — Product Star Ratings & Customer Reviews (with Admin Moderation & Verified-Buyer Badge)

## 1. Goal & Scope
Add a real, production-safe **star rating (1–5) and customer review** system matching the client's exact business rules:
1. **Only registered, logged-in, active customers** can submit (or edit) a review. Guests see a prompt linking to `/auth?return_to=...`.
2. **Admin moderation before publishing:** every new or edited review starts as `pending`. It stays completely hidden from the public and **excluded** from averages/counts until an admin approves it in `/admin/reviews`.
3. **Automatic verified-buyer vs. non-buyer badge on publish:** the server automatically checks real orders in `orders` + `order_items` (never user-supplied or manually toggleable by admin!) and renders a **distinct, eye-catching colored badge** on every published review:
   - **Verified buyer (`is_verified_buyer = 1`):** vibrant emerald-green badge — **«خریدار این محصول»**
   - **Non-buyer (`is_verified_buyer = 0`):** warm amber badge — **«خریداری نکرده»**
4. **No fake numbers:** products with **0 approved reviews** show **no** stars or `0.0` badge on listing cards.

*(Note: Keep `/admin/reviews` styling simple using existing `.admin-card` / `.admin-button` classes from `src/views/layouts/admin.php` — full admin/owner redesign happens in Phase 8.)*

---

## 2. Database Migration & Schema (MySQL 5.7 + MariaDB 10.11 compatible)
1. Create **`database/migrations/2026_12_17_0001_phase6_product_reviews.sql`** (idempotent, safe to run repeatedly on live MariaDB 10.11.19 and CI MySQL 5.7):
   ```sql
   -- Idempotent Phase 6 migration: product star ratings & moderated customer reviews.
   -- Compatible with MySQL 5.7+ and MariaDB 10.2+.
   CREATE TABLE IF NOT EXISTS `product_reviews` (
     `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
     `product_id` BIGINT UNSIGNED NOT NULL,
     `user_id` BIGINT UNSIGNED NOT NULL,
     `rating` TINYINT UNSIGNED NOT NULL,
     `comment` TEXT NOT NULL,
     `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
     `is_verified_buyer` TINYINT(1) NOT NULL DEFAULT 0,
     `admin_note` VARCHAR(300) NULL DEFAULT NULL,
     `moderated_at` TIMESTAMP NULL DEFAULT NULL,
     `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
     `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
     PRIMARY KEY (`id`),
     UNIQUE KEY `uq_product_reviews_product_user` (`product_id`, `user_id`),
     KEY `idx_product_reviews_product_status` (`product_id`, `status`, `created_at`),
     KEY `idx_product_reviews_status_created` (`status`, `created_at`),
     KEY `idx_product_reviews_user` (`user_id`),
     CONSTRAINT `fk_product_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
     CONSTRAINT `fk_product_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
   ```
2. Append the exact same `CREATE TABLE IF NOT EXISTS product_reviews (...)` block to **`database/schema.sql`** (before `SET FOREIGN_KEY_CHECKS = 1;` if present at the end) so fresh CI installs have it automatically.
3. Do **not** rely on MySQL `CHECK` constraints (ignored by MySQL 5.7) — enforce `rating BETWEEN 1 AND 5` strictly in PHP.
4. Do **not** alter `database/seed.sql` or `database/schema-contract.json` or any existing table columns/triggers.

---

## 3. Model — `src/models/Review.php` (register in `src/bootstrap.php`)
Remember `src/bootstrap.php` uses explicit `require_once` (no autoloader). Require `src/models/Review.php` and `src/controllers/ReviewController.php` in `src/bootstrap.php`.

Implement clean, static PDO methods (strictly prepared statements, following `src/models/Wishlist.php` conventions):
- **`hasVerifiedPurchase(PDO $pdo, int $userId, int $productId): bool`**
  - Checks real authenticated orders only (never match by phone number or guest orders with `user_id IS NULL`):
    ```sql
    SELECT 1
    FROM `orders` o
    INNER JOIN `order_items` oi ON oi.`order_id` = o.`id`
    WHERE o.`user_id` = :user_id
      AND oi.`product_id` = :product_id
      AND (o.`payment_status` = 'paid' OR o.`status` IN ('processing', 'shipped', 'completed'))
      AND o.`status` NOT IN ('cancelled', 'refunded')
    LIMIT 1
    ```
  - Returns `true` only if a row exists.
- **`submit(PDO $pdo, int $productId, int $userId, int $rating, string $comment): array`**
  - Validates `$rating` is int `1..5`, `$comment` is valid UTF-8, trimmed, length `5..1000` characters (`mb_strlen`).
  - Verifies the target product exists and is **publicly visible** (both `products.is_active = 1` and its `categories.is_active = 1`).
  - Simple spam guard: reject if the user has created/updated `>= 10` reviews in the last 1 hour (using `SELECT COUNT(*) FROM product_reviews WHERE user_id = :user_id AND updated_at >= (NOW() - INTERVAL 1 HOUR)`).
  - Computes initial `$verified = self::hasVerifiedPurchase($pdo, $userId, $productId) ? 1 : 0`.
  - Runs `INSERT ... ON DUPLICATE KEY UPDATE` (one review per user per product — editing re-queues for moderation):
    - Sets `rating`, `comment`, `status = 'pending'`, `is_verified_buyer = VALUES(is_verified_buyer)`, `admin_note = NULL`, `moderated_at = NULL`, `updated_at = CURRENT_TIMESTAMP`.
  - Clears per-request summary cache (`self::$summaryCache = []`).
- **`summaryForProduct(int $productId): array` & `primeSummaries(array $productIds): void`**
  - Per-request static cache `private static array $summaryCache = []`.
  - `primeSummaries(array $productIds)` fetches all uncached IDs in **one** batched `IN (...)` query (avoiding N+1 on home/catalog/wishlist/related cards!):
    ```sql
    SELECT `product_id`,
           COUNT(*) AS `review_count`,
           ROUND(AVG(`rating`), 1) AS `avg_rating`,
           SUM(CASE WHEN `rating` = 5 THEN 1 ELSE 0 END) AS `s5`,
           SUM(CASE WHEN `rating` = 4 THEN 1 ELSE 0 END) AS `s4`,
           SUM(CASE WHEN `rating` = 3 THEN 1 ELSE 0 END) AS `s3`,
           SUM(CASE WHEN `rating` = 2 THEN 1 ELSE 0 END) AS `s2`,
           SUM(CASE WHEN `rating` = 1 THEN 1 ELSE 0 END) AS `s1`
    FROM `product_reviews`
    WHERE `status` = 'approved' AND `product_id` IN (...)
    GROUP BY `product_id`
    ```
  - Any ID with no approved rows is cached as `['count' => 0, 'avg' => 0.0, 'stars' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]]`.
  - Also provide `resetCache(): void` for integration tests.
- **`approvedForProduct(int $productId, int $limit = 50): array`**
  - Returns `approved` reviews ordered by `r.moderated_at DESC, r.created_at DESC, r.id DESC`, joining `users u` to select `r.id, r.rating, r.comment, r.is_verified_buyer, r.created_at, u.name AS author_name`.
  - **Privacy:** never select or return `u.mobile` or `u.email` in the storefront method! In views, display `trim($authorName) !== '' ? $authorName : 'کاربر گیسو'`.
- **`forUserAndProduct(int $userId, int $productId): ?array`**
  - Returns the signed-in user's own review row (`id, rating, comment, status, is_verified_buyer, admin_note, updated_at`) so they see their status (`pending` / `approved` / `rejected` + `admin_note`) and can edit it.
- **Admin methods:**
  - `pendingCount(PDO $pdo): int`
  - `statusCounts(PDO $pdo): array` (`['pending' => int, 'approved' => int, 'rejected' => int, 'all' => int]`)
  - `pageForAdmin(PDO $pdo, string $status = 'pending', int $page = 1, int $perPage = 20): array`
    - Joins `products p` (`p.name AS product_name, p.slug AS product_slug`) and `users u` (`u.name AS user_name, u.mobile AS user_mobile`).
    - Also computes a live `live_verified_buyer` boolean via `EXISTS (...)` using the exact same purchase rule so admin sees the accurate current buyer status even before clicking Approve!
  - `approve(PDO $pdo, int $reviewId): bool`
    - Inside a transaction (or `SELECT` then `UPDATE`): fetches `(user_id, product_id)`, **recomputes** `$verified = self::hasVerifiedPurchase($pdo, $userId, $productId) ? 1 : 0` automatically right at publish time, updates `status = 'approved', is_verified_buyer = :verified, admin_note = NULL, moderated_at = CURRENT_TIMESTAMP`, clears summary cache, and returns `true` (or `false` if review not found).
  - `reject(PDO $pdo, int $reviewId, ?string $adminNote = null): bool`
    - Validates/trims optional `$adminNote` (max `300` UTF-8 chars; empty becomes `null`), updates `status = 'rejected', admin_note = :note, moderated_at = CURRENT_TIMESTAMP`, clears summary cache.
  - `delete(PDO $pdo, int $reviewId): bool`
    - Deletes by `id`, clears summary cache, returns whether a row was deleted.

---

## 4. Storefront Controller & Route — `src/controllers/ReviewController.php`
1. Add route in `public/index.php`:
   ```php
   $router->post('/product/{id}/review', [ReviewController::class, 'store']);
   ```
2. In `ReviewController::store(string $rawProductId)`:
   - Check `csrf_verify()` — if invalid, respond `419` with plain Persian message (`درخواست نامعتبر است. لطفاً دوباره تلاش کنید.`).
   - Validate `$rawProductId` as positive integer; look up the product (`products` active + `categories` active) to get its `slug` (404 if missing/inactive).
   - Check authenticated active customer (same pattern as `WishlistController` — confirm `$_SESSION['user_id']` is a positive int; if not, `flash_set('error', 'برای ثبت امتیاز و دیدگاه ابتدا وارد حساب کاربری شوید.');` and `redirect('/auth?return_to=' . rawurlencode('/product/' . $slug . '#reviews'));`).
   - Read `rating` (int) and `comment` (string) from `$_POST`.
   - Call `Review::submit($pdo, $productId, $userId, $rating, $comment)`.
   - On validation/rate-limit error: `flash_set('error', $result['message'])` and `redirect('/product/' . $slug . '#reviews')`.
   - On success: `flash_set('success', 'دیدگاه شما ثبت شد و پس از بررسی مدیریت منتشر می‌شود.')` and `redirect('/product/' . $slug . '#reviews')`.

*(Also verify `AuthController` safe redirect or `return_to` handling preserves `/product/{slug}` — if `AuthController` strips `#reviews`, that's fine; do not break auth redirect validation!)*

---

## 5. Storefront Views & Styling
1. **Prime batched review summaries** (zero N+1 queries!):
   - In `HomeController`, `CategoryController`, `ProductController` (`index` & `show` for `$product` + `$related`), and `WishlistController`, call `Review::primeSummaries($ids)` for the rendered product arrays.
2. **Product cards (`src/views/partials/product-card.php` & `src/views/partials/home-product-card.php`):**
   - Look up `$reviewSummary = Review::summaryForProduct((int) $product['id']);`.
   - **Only when `$reviewSummary['count'] > 0`**, render a compact single-line rating row below the product name (before price):
     ```php
     <div class="product-rating-mini" aria-label="امتیاز <?= e(fa_num($reviewSummary['avg'])) ?> از ۵ از <?= e(fa_num($reviewSummary['count'])) ?> دیدگاه">
         <span class="product-rating-mini__star" aria-hidden="true">★</span>
         <strong><?= e(fa_num(number_format($reviewSummary['avg'], 1, '.', ''))) ?></strong>
         <span>(<?= e(fa_num($reviewSummary['count'])) ?>)</span>
     </div>
     ```
   - When `count === 0`, output **nothing** (zero fake stars, zero visual clutter!).
3. **Product page (`src/views/pages/product.php`):**
   - In `ProductController::show()`, pass:
     - `'reviewSummary' => Review::summaryForProduct($productId)`
     - `'reviews' => Review::approvedForProduct($productId)`
     - `'myReview' => $userId > 0 ? Review::forUserAndProduct($userId, $productId) : null`
   - In `.product-info__meta`, if `$reviewSummary['count'] > 0`, show a clickable anchor `<a class="product-info__rating" href="#reviews">★ <?= ... ?> (<?= fa_num($count) ?> دیدگاه)</a>`.
   - Below `.product-desc` (before Related Products), add `<section class="product-reviews" id="reviews">`:
     - Clean editorial white card matching `.product-desc` (`border: 1px solid #E8E0F0; border-radius: 18px;`).
     - Heading: «امتیاز و دیدگاه کاربران» (with total approved count pill when `> 0`).
     - **Summary panel** (when `count > 0`): big average number (e.g. `۴.۸` / `از ۵`), 5 crisp SVG stars (filled in warm gold `#D99B26`, empty in `#E2DAE9`), total count, and 5-to-1 horizontal distribution bars (`#D99B26` fill on `#F1ECF6` track).
     - **Submit / edit form:**
       - If guest: calm callout `#FAF8FC` — «برای ثبت امتیاز و دیدگاه، لطفاً وارد حساب کاربری شوید.» + `<a class="btn btn--primary" href="<?= e(url('/auth?return_to=' . rawurlencode('/product/' . $product['slug']))) ?>">ورود / ثبت‌نام</a>`.
       - If logged in:
         - If `$myReview !== null`, show a clear status pill/banner:
           - `pending`: amber — «دیدگاه شما ثبت شده و در انتظار تأیید مدیریت است.»
           - `approved`: green — «دیدگاه شما منتشر شده است. در صورت ویرایش، دوباره برای بررسی ارسال می‌شود.»
           - `rejected`: red — «دیدگاه قبلی شما منتشر نشد.» + `admin_note` if non-empty + «می‌توانید آن را ویرایش و دوباره ارسال کنید.»
         - `<form method="post" action="<?= e(url('/product/' . (int) $product['id'] . '/review')) ?>" class="review-form">` with `csrf_field()`.
         - Accessible 1–5 star radio picker (`<fieldset class="star-picker">`, inputs `name="rating"` values `5` down to `1` arranged with `flex-direction: row-reverse; direction: ltr;` so CSS `:checked ~ label` and `:hover ~ label` highlight all stars up to the hovered/selected star with **zero JS**! Each label has `title` and accessible `sr-only`/`visually-hidden` text «۱ ستاره» … «۵ ستاره»).
         - `<textarea name="comment" minlength="5" maxlength="1000" required rows="4" placeholder="تجربه یا نظر خود درباره این محصول را بنویسید...">` prefilled with `$myReview['comment']` when editing.
         - Submit button (`#7E4FB8`, hover `#633599`): `«ثبت دیدگاه»` (or `«ویرایش و ارسال برای بررسی»` when `$myReview !== null`).
         - Subtle hint: «پس از تأیید مدیریت، دیدگاه شما همراه با وضعیت خریدتان (خریدار یا خریداری نکرده) نمایش داده می‌شود.»
     - **Approved reviews list:**
       - Empty state (when `reviews === []`): «هنوز دیدگاهی برای این محصول ثبت نشده است. اولین نفر باشید!»
       - Each review card (`.review-card`):
         - Header row: author name (or `کاربر گیسو` — **never** mobile/email!), Persian date (`fa_date($r['created_at'])`), and **eye-catching colored buyer badge**:
           - If `(int) $r['is_verified_buyer'] === 1`: `<span class="review-badge review-badge--buyer">✓ خریدار این محصول</span>` (emerald green: `background: #E6F7EE; color: #16653B; border: 1px solid #9ADBB8; font-weight: 800;`).
           - Else: `<span class="review-badge review-badge--nonbuyer">• خریداری نکرده</span>` (warm amber: `background: #FFF3DC; color: #8A4B00; border: 1px solid #F2C57C; font-weight: 800;`).
         - 5 SVG stars row reflecting `(int) $r['rating']`.
         - Comment text: `nl2br(e($r['comment']), false)` with `overflow-wrap: anywhere;`.
4. **Styling (`public/assets/css/style.css`):**
   - Append clean, compact, editorial CSS for `.product-rating-mini`, `.product-info__rating`, `.product-reviews`, `.review-summary`, `.review-bars`, `.review-form`, `.star-picker`, `.review-status-banner`, `.review-card`, `.review-badge--buyer`, `.review-badge--nonbuyer`.
   - Ensure full responsiveness and **zero horizontal overflow** at `360px`, `390px`, `768px`, and `1280px` (and keep `body.storefront` `<= 14.5px`).

---

## 6. Admin Moderation Panel (`/admin/reviews`)
1. Add routes in `public/index.php` (inside the `/admin` section):
   ```php
   $router->get('/admin/reviews', [AdminController::class, 'reviews']);
   $router->post('/admin/reviews/{id}/approve', [AdminController::class, 'approveReview']);
   $router->post('/admin/reviews/{id}/reject', [AdminController::class, 'rejectReview']);
   $router->post('/admin/reviews/{id}/delete', [AdminController::class, 'deleteReview']);
   ```
2. In `src/controllers/AdminController.php`:
   - Every handler starts with `$this->privateHeaders(); if (!$this->requireAdmin()) return;`.
   - Every POST handler verifies `admin_csrf_verify()` (returns `419` with `'درخواست نامعتبر است.'` on failure).
   - `reviews()`: validates `?status` in `['pending', 'approved', 'rejected', 'all']` (default `'pending'`), `?page` `>= 1`, loads `Review::statusCounts($pdo)` and `Review::pageForAdmin($pdo, $status, $page)`, renders `reviews-list` with title `'مدیریت دیدگاه‌ها | پنل مدیریت'`.
   - `approveReview($rawId)`: calls `Review::approve($pdo, $id)` (which **recomputes** `is_verified_buyer` automatically!), sets `$_SESSION['_admin_notice']`, redirects back to `/admin/reviews?status=...` (validated against the 4 allowed statuses!).
   - `rejectReview($rawId)`: reads optional `admin_note` from `$_POST`, calls `Review::reject($pdo, $id, $note)`, sets notice, redirects back.
   - `deleteReview($rawId)`: calls `Review::delete($pdo, $id)`, sets notice, redirects back.
   - In `renderPage()` (`dashboard` branch) & `AdminManagement::stats()` (or directly in `renderPage()` using `Review::pendingCount($pdo)`): pass **`pendingReviewsCount`** (do **not** overwrite `reviewCount`, which is used for receipt-review orders!).
3. In `src/views/admin/dashboard.php`:
   - In «خلاصه وضعیت», add `<p><a href="<?= e(url('/admin/reviews?status=pending')) ?>">دیدگاه‌های منتظر تأیید: <?= e(fa_num($pendingReviewsCount)) ?></a></p>`.
   - In `.admin-nav`, add `<a class="admin-button" href="<?= e(url('/admin/reviews')) ?>">مدیریت دیدگاه‌ها<?= !empty($pendingReviewsCount) ? e(' (' . fa_num($pendingReviewsCount) . ' منتظر تأیید)') : '' ?></a>`.
4. Create `src/views/admin/reviews-list.php`:
   - Follow existing `admin/users-list.php` / `admin/coupons-list.php` conventions (`admin-head`, `.admin-brand` link back to `/admin`, `admin-notice`, `admin-card`, `admin-button`, `admin_csrf_field()`, pagination).
   - Status filter tabs: `در انتظار تأیید (X)` | `تأییدشده (X)` | `ردشده (X)` | `همه (X)`.
   - For each review:
     - Product name (linked to `/product/{slug}` with `target="_blank" rel="noopener"`).
     - Customer name + mobile (`dir="ltr"`), date (`fa_datetime`), star rating (`★ X از ۵`), moderation status pill.
     - Colored buyer badge showing **current automatic verification** (`live_verified_buyer` when pending, `is_verified_buyer` when published — clearly stating «بررسی خودکار هنگام انتشار انجام می‌شود» — **no manual checkbox to spoof buyer status!**).
     - Full review comment (`nl2br(e(...), false)`).
     - Actions:
       - If not `approved`: **«تأیید و انتشار»** (`POST /admin/reviews/{id}/approve`).
       - If not `rejected`: compact inline form with optional `admin_note` input («دلیل رد (اختیاری)») + **«رد دیدگاه»** (`POST /admin/reviews/{id}/reject`).
       - **«حذف»** (`POST /admin/reviews/{id}/delete`) with `onsubmit="return confirm('این دیدگاه برای همیشه حذف شود؟')"`.
   - Keep admin `body` font-size `>= 14.5px` (do not add `body.storefront`).

---

## 7. Integration Test & Verification
1. Add **`tests/integration/phase6-reviews.php`** (following `tests/integration/phase4d-coupons.php` / `phase4f-checkout-receipt.php` conventions) and invoke it via one line `run_test tests/integration/phase6-reviews.php` inside **`.github/workflows/phase4a-tests.yml`** (do **not** create any new workflow file!).
   - Test:
     1. Running `database/migrations/2026_12_17_0001_phase6_product_reviews.sql` twice succeeds (idempotent).
     2. Invalid rating (`0`, `6`), too-short comment (`"خوب"`), and inactive product are rejected cleanly.
     3. Valid customer submission stores `status = 'pending'`; `approvedForProduct()` is empty and `summaryForProduct()` returns `count = 0, avg = 0.0`.
     4. Rejecting with `admin_note` hides it and persists `admin_note`; user editing the review resets `status = 'pending'` and clears `admin_note = NULL`.
     5. Approving a review from a user with **only** an `unpaid` or `cancelled` order sets `status = 'approved'` and **`is_verified_buyer = 0`**.
     6. Approving a review from a user who placed a **`paid` (and non-cancelled)** order — even **after** submitting the pending review — recomputes and sets **`is_verified_buyer = 1`**.
     7. `primeSummaries()` computes exact average & count across multiple products in one pass (ignoring `pending`/`rejected`).
     8. `delete()` removes the review and updates summary; `approvedForProduct()` never returns `mobile` or `email`.
2. Checklist before opening PR:
   - [ ] `php -l` passes on all new/modified PHP files.
   - [ ] Migration runs cleanly twice on MySQL 5.7 and matches `database/schema.sql`.
   - [ ] **`Phase 4A verification` (`phase4a`) is green** (including the new `phase6-reviews.php` and all existing Playwright browser tests!).
   - [ ] No horizontal overflow on `/product/{slug}` (with reviews, long comment, and star picker) and `/admin/reviews` at `360px`, `390px`, `768px`, and `1280px`.
   - [ ] Zero edits to checkout/cart/payment flows, gold announcement bar, mobile bottom nav, `/malek`, or `deploy/`.
