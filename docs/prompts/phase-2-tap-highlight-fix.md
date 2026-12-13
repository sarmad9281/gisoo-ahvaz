# Bugfix: remove mobile blue tap highlight site-wide

Base: current `main` (after PR #21). Small CSS fix only.

## Issue
Bottom tab bar blue tap highlight was fixed, but tapping any other link/button on the site still shows the default mobile blue highlight.

## Required fix
- Remove default mobile tap highlight globally for interactive elements (links/buttons/inputs/summary/labels etc.) in the shared CSS (e.g. `public/assets/css/style.css` base/reset area).
- Keep keyboard accessibility: do NOT remove `:focus-visible` outlines/styles.
- Keep existing button/link active/hover styles working.
- No JS changes, no markup changes unless absolutely necessary.

## Suggested approach
- Add a small global rule such as `a, button, input, select, textarea, label, summary { -webkit-tap-highlight-color: transparent; }` (or equivalent safe global rule) in base CSS.
- Verify it does not break visible focus for keyboard users.

## Checks
- `git diff --check`
- Manual: tap links/buttons/cards on mobile — no blue flash; keyboard focus still visible.
- No regressions to tab bar, header, drawer, forms.

## Deliverable
Commit on assigned arena branch, push, report SHA.
