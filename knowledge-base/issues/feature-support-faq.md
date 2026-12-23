---
title: Feature requests and how-to answers
category: feature
status: resolved
tags: [feature-request, confirm-live, staging-detection, tools-menu]
first_seen: 2026-12-22
last_seen: 2026-12-22
sources:
  - asana:1221747979280256
---

## Symptoms

### Where does a PIE admin confirm the live site?
A PIE admin on a production site whose live URL hasn't been confirmed can't find the
"This is the live site" (confirm live) screen in the admin menus. On staging, development and
local sites the environment label in the admin bar links to it; on production there is no label,
so the screen could only be reached by typing its address.

## Cause
n/a: the confirm screen was registered with no menu entry (parent `options.php`), by design in
the staging-detection work, so on production it had no visible way in.

## Solution
Until the Tools link is released, a PIE admin reaches the screen by its address:
`/wp-admin/admin.php?page=pie-environment-confirm-live`.

On the development branch (not yet released), a "Confirm live site" item is listed under Tools,
only for a PIE admin with `manage_options` on a production site whose live URL is unconfirmed:
`should_list_confirm_live_page()` and `register_confirm_live_page()` in
`plugins/pie-custom-functions/pie/environment-label.php`. Nobody else, and no other site, sees
it; staging keeps the admin-bar link, and a confirmed production site still refuses the screen
with a 409.

## How to diagnose
- Is the user a PIE admin with `manage_options`? Client admins never see the screen.
- Is the site production (no environment label in the admin bar)? On a non-production site, use
  the label's link instead.
- Has the live URL already been confirmed? Then the screen refuses with a 409 and the Tools item
  is not listed.

## Notes
Feature requests are collected in this one entry; add each card to `sources`.
