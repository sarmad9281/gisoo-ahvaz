# Bugfix v2: cache-busting/path for DirectAdmin layout

Base: current `main` + your branch `arena/1668463a-gisoo-ahvaz` commit `e6bc244f828ec408b5a1d106a463945c3518bbf0`.
Do NOT merge. Fix on your branch, push new SHA.

## Blocker
`asset()` cache-busting and category-image file check fail on production split layout:
- prod code: `.../app/src/...`
- prod public: `.../public_html/assets/...`

Current code looks for `dirname(__DIR__) . '/public/assets/...'` (dev-only), so on prod:
- no `?v=` is appended to JS/CSS => stale-cache bug remains.
- `/categories` image `is_file()` fails => every category falls back to sparkle icon.

## Required fix
Make public-asset filesystem lookup layout-aware (for `filemtime` and any image-exists check).

Check candidates in order:
1. Dev layout: `dirname(__DIR__) . '/public/assets/' . $relativePath` (from `src/helpers.php`)
2. DirectAdmin split layout: `dirname(__DIR__, 2) . '/public_html/assets/' . $relativePath`
3. Fallback: `rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/assets/' . $relativePath`

Use the first existing file for `filemtime()`. If none exists, keep URL without `?v=`.

For `src/views/pages/categories.php`: either reuse the same helper logic (small helper like `public_asset_path()`/`public_asset_version()`), or remove the `is_file()` existence check and keep only the `..` / backslash guard + DB image path. Do not break category images.

## Keep unchanged
- `/categories` route behavior, tab bar links, no blue tap highlight, smaller tab/header, header hamburger still works.
- No regressions to `/malek`, maintenance guard, wishlist, cart badge.

## Checks
- `php -l` on changed PHP files (or node php-parser if php unavailable)
- `node --check public/assets/js/app.js`
- `git diff --check`
- Report new commit SHA.
