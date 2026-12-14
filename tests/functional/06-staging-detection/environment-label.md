# The environment label in the admin bar

- Area: 06 Staging detection
- Asana: https://app.asana.com/1/100438094841948/project/1210681019800745/task/1221015296311666
- Automate as: none
- Last run: 2026-12-11, A to G and 20e, 20f, 20a to 20d passed on the earlier copy; B (6a), the "still non-production" copy, changed after that run and has not been re-run (see the PR)

The plain-administrator and subscriber views are also covered by
`tests/presstest/environment_label_test.js`; this script covers what PressTest can't: a PIE admin
and an override user, the STAGING state, the protections filter, production, and the design.

## Precondition

A local site (PROJECT.md, Local copies). Run every `wp` command in Local's "Open site shell", from
the site's `app/public`. `<checkout>` is the checkout under test.

1. The site runs the code under test: `ls -l wp-content/mu-plugins/` shows
   `pie-custom-functions-mu.php` as a symlink into `<checkout>`, or the deployed copy there has
   `pie/environment.php` and `pie/environment-label.php` (SYSTEM.md, Known gotchas).
2. `wp plugin list --status=active` lists Disable Emails and User Switching.
3. Write down, to put back at the end:
   - ORIGINAL_LOCK: `wp option get pcf_siteurl`
   - ORIGINAL_CONFIRMED: `wp option get pcf_siteurl_confirmed` (`1`, or an error saying the
     option doesn't exist: a lock saved by an older version, unconfirmed)
   - SITE_URL: `wp option get siteurl`
4. Write down ENV_TYPE: `wp config get WP_ENVIRONMENT_TYPE` (an error saying it isn't defined
   means unset).
   Steps A to G expect ENV_TYPE unset or `local`. With `development` the pill is DEVELOPMENT, not
   LOCAL (Amendment 2026-12-10): set it to `local` (or remove it) for A to G, and do 20f for the
   development case; step 22a puts it back.
5. Users (S102):
   - PIE user: your own administrator login with an `@pie.co.de` email.
   - Override user: `wp user create pie-test-override pie-test-override@example.invalid
     --role=administrator --porcelain` prints OVERRIDE_ID. As the PIE user, open Users, edit that
     user, tick the PIE admin override box and click Update User. Check:
     `wp user meta get OVERRIDE_ID pie_admin_override` prints a value.
   - Plain administrator: `wp user create pie-test-plain pie-test-plain@example.invalid
     --role=administrator --porcelain` prints PLAIN_ID. No override.
6. Copy the harness: `cp <checkout>/tests/functional/06-staging-detection/environment-harness.php
   wp-content/mu-plugins/zz-pie-test-environment-harness.php`. With neither of its options set it
   changes nothing. `wp option get pie_test_environment_harness` and
   `wp option get pie_test_environment_protection` both say the option doesn't exist.

Browser at 1280px wide unless a step says otherwise. Log in as the PIE user. To view as another
user, use User Switching's "Switch To" on Users; "Switch back" afterwards.

## Steps

### A. As found: LOCAL

1. As the PIE user, open the home page (SITE_URL).
2. Hover over the label in the admin bar.
3. Open the dashboard (`/wp-admin/`) and repeat step 2.
4. On the dashboard, open DevTools → Network, reload, filter by "CSS", and write down the label's
   stylesheet (LABEL_CSS: the one not loaded on a page without the label; it is new in this
   step).

### B. The URL decides

5. `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'` and
   `wp option update pcf_siteurl_confirmed 1` (only a confirmed lock lets the URL decide;
   BRIEF.md, Amendments, 2026-12-11)
6. Reload the dashboard and hover over the label.
6a. Click "This is the live site…" and read the confirmation screen. Don't confirm. Click Cancel.
    (The site is URL-detected and also local, so it stays local after confirming.)

### C. STAGING

7. `wp option update pie_test_environment_harness staging`
8. Reload the home page and hover over the label; then the dashboard, and hover again.

### D. A protection line

9. `wp option update pie_test_environment_protection 'Emails blocked and logged'`
10. Reload the dashboard and hover over the label.
11. Click "This is the live site…" and read the confirmation screen. Don't confirm. Click Cancel.
12. `wp option delete pie_test_environment_protection`, reload, hover.

### E. Who sees "This is the live site…" (S102)

13. As the PIE user, hover over the label.
14. Switch To the override user (OVERRIDE_ID); hover over the label on the dashboard and on the
    home page. Switch back.
15. Switch To the plain administrator (PLAIN_ID); hover over the label on the dashboard and on the
    home page. Switch back.

### F. Production: no label, no stylesheet

16. `wp option update pcf_siteurl "$(wp eval 'echo \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key();')"`
    then `wp option update pie_test_environment_harness url-only` (now the URLs match, the site
    behaves as a production site on a normal host with no WP_ENVIRONMENT_TYPE).
17. As the PIE user, reload the home page and the dashboard. On each, DevTools → Network (CSS)
    after a reload, and View Source, searched for LABEL_CSS.

### G. The design, at 1280px, 768px and 320px

18. `wp option update pie_test_environment_harness staging`, then
    `wp option update pie_test_environment_protection 'Emails blocked and logged'`.
19. In Chrome DevTools' device toolbar, at each width (1280, 768, 320), on the dashboard as the
    PIE user: inspect the label, open the dropdown by hover, then Tab from the address bar to the
    label (focus), then hover the "This is the live site…" link. Compare computed styles with
    Expected, G.
20. `wp option delete pie_test_environment_harness` (LOCAL again). Repeat step 19 for the LOCAL
    pill; here the "Detected because" line shows, so also inspect its computed `color` against the
    dropdown text colour in Expected, G.
20e. The DEVELOPMENT pill: `wp option update pie_test_environment_harness development`, and
    `wp option update pie_test_environment_protection 'Emails blocked and logged'`. Repeat step 19
    (inspect the pill, hover, Tab to it, hover the link) at 1280, 768 and 320px, and at 1280px
    inspect the pill's computed `background-color` and `color`. Then
    `wp option delete pie_test_environment_harness`.
20f. The DEVELOPMENT environment from `WP_ENVIRONMENT_TYPE` (the real detection, not the harness):
    `wp config set WP_ENVIRONMENT_TYPE development` (put back at the end, step 22a), with no
    harness option set. Reload the dashboard and hover over the label.

20a. Admin colour scheme (the dropdown sits on the user's scheme, which isn't always dark):
    `wp option update pie_test_environment_harness staging`, and
    `wp option update pie_test_environment_protection 'Emails blocked and logged'`. Write down the
    PIE user's scheme: `wp user meta get <PIE user ID> admin_color` (ADMIN_COLOR). In Users →
    Profile → Admin Color Scheme choose **Light**, Update Profile.
20b. At 1280px on the dashboard, hover over the label. In DevTools inspect the dropdown wrapper
    (`#wp-admin-bar-pie-environment > .ab-sub-wrapper`) and its `.ab-submenu`: computed
    `background-color`; then the heading, the protection line, the "This is the live site…" link
    and the hint: computed `color`. The "Detected because" line isn't shown on the harness
    `staging` pill (no reason once the filter changes the environment); its colour is checked on
    the LOCAL pill in step 20, where it shows.
20c. Repeat 20b with the scheme **Blue**, then with **Default** (the "fresh" scheme).
20d. On each of Light, Blue and Default, Tab from the address bar to the label so the pill's link
    has focus. In DevTools inspect the link (`#wp-admin-bar-pie-environment > a`): computed
    `outline` and `box-shadow`. Look at the ring against the admin bar.

### Clean up

21. `rm wp-content/mu-plugins/zz-pie-test-environment-harness.php`
22. `wp option delete pie_test_environment_harness pie_test_environment_protection`
22a. ENV_TYPE as found (precondition 4): `wp config set WP_ENVIRONMENT_TYPE <ENV_TYPE>`, or
    `wp config delete WP_ENVIRONMENT_TYPE` if it was not defined.
23. `wp option update pcf_siteurl 'ORIGINAL_LOCK'` (the value from precondition 3), then
    `pcf_siteurl_confirmed` as found: `wp option update pcf_siteurl_confirmed 1` if
    ORIGINAL_CONFIRMED was `1`, else `wp option delete pcf_siteurl_confirmed`.
23a. `wp user meta update <PIE user ID> admin_color 'ADMIN_COLOR'` (the scheme from step 20a).
24. `wp user delete OVERRIDE_ID PLAIN_ID --reassign=<PIE user ID>`

## Expected

From BRIEF.md (Definition of done, items 2 to 6 and 11) and the step's DESIGN.md (Copy, States,
Layout per breakpoint); colours from the repo-root DESIGN.md.

- **A (1 to 3).** With ENV_TYPE unset or `local` (with `development` the pill is DEVELOPMENT:
  see 20f; Amendment 2026-12-10), on the home page and the dashboard, a node directly after the
  site name holds a pill reading `LOCAL`. Its dropdown shows, in order: `Local site: safe mode is on`; one
  "Detected because" line, the first of these that applies:
  - ORIGINAL_LOCK with `_[pcf_site_url]_` removed differs from SITE_URL **and** ORIGINAL_CONFIRMED
    is `1`: `Detected because the site URL differs from the live URL, <that URL>` (an unconfirmed
    lock doesn't decide; Amendment 2026-12-11);
  - ENV_TYPE is `local`: `Detected because WP_ENVIRONMENT_TYPE is set to local`;
  - otherwise: `Detected because the site address ends in .local or is localhost`.

  Then `Nothing has been changed on this site yet.`, and no `Made safe on this site:` line. Then
  a divider, the link `This is the live site…`, underlined, and under it `Shown to PIE admins
  only`.
- **A (4).** A stylesheet loads on both the front end and wp-admin (LABEL_CSS).
- **B (6).** Still `LOCAL` (the host ends in .local), and the line reads `Detected because the
  site URL differs from the live URL, https://example.com`.
- **B (6a).** The confirmation screen (BRIEF.md, Amendments, 2026-11-30): the opening sentence gives
  the URL reason; because the site stays local after confirming, it shows the extra note
  `Confirming registers this site's URL as the live URL, but the site will still be identified as
  local because <reason that remains>.` (when ENV_TYPE is `local`: `WP_ENVIRONMENT_TYPE is set to
  local in wp-config.php. If this is the live site, update WP_ENVIRONMENT_TYPE to production.`;
  otherwise `the site address ends in .local or is localhost.`; never the URL; BRIEF.md,
  Amendments, 2026-12-11, last row). The list heading, when the screen lists protections, is `These protections stay on:`, not
  `These protections will stop straight away:`. Cancel returns to the dashboard.
- **C (8).** On the home page and the dashboard the pill reads `STAGING`, amber, and the heading
  is `Staging site: safe mode is on`, and there is **no "Detected because" line**: the harness
  filter changes the detected `local` to `staging`, and then the reason is `''` (BRIEF.md, BQ3 e).
- **D (10).** `Made safe on this site:` then a line `Emails blocked and logged` with a tick before
  it; `Nothing has been changed on this site yet.` is gone.
- **D (11).** The confirmation screen lists `Emails blocked and logged`. The harness forces staging
  through the filter, so the site stays non-production after confirming and the heading is `These
  protections stay on:` (BRIEF.md, Amendments, 2026-11-30), not `These protections will stop
  straight away:`. Cancel returns to the dashboard.
- **D (12).** Back to `Nothing has been changed on this site yet.`
- **E (13, 14).** The PIE user and the override user see `This is the live site…` and `Shown to
  PIE admins only`.
- **E (15).** The plain administrator sees the pill and the rest of the dropdown, but neither
  `This is the live site…` nor `Shown to PIE admins only`, on either page.
- **F (17).** No label node after the site name, on either page; LABEL_CSS is neither requested
  nor in the source.
- **G (19, 20).** At 1280px (at 768px the bar is core's mobile bar, which starts below 782px: the
  bar and the node's link are 46px tall and the caret is hidden, as at 320px; every other value
  below is the same at 768px; Ada, 2026-11-30, DESIGN.md corrected):
  - The node's link is the bar's full 32px height; the pill inside it has `min-height` 24px,
    padding 0 10px, radius 3px, text 14px (0.875rem) weight 700, letter-spacing 0.04em,
    uppercase, then a 10px down-caret.
  - STAGING pill background `#f0c33c` (`{colors.env-staging}`), DEVELOPMENT `#c5a5f0`
    (`{colors.env-development}`), LOCAL `#72aee6`; pill text `#1d2327` on all three.
  - The dropdown opens below the node, left-aligned with it, 340px wide; background `#2c3338`,
    text `#f0f0f1`, 14px, line-height 1.5; padding 12px top and bottom, 16px at the sides; core's
    submenu shadow `0 3px 5px rgba(0,0,0,0.2)`.
  - 8px between a protection's tick and its text; the tick has `aria-hidden="true"`.
  - A 1px `#50575e` divider with 10px above and below, before the link.
  - The link is `#72aee6`, underlined, at least 32px tall; on hover `#9ec2e6`.
  - On focus the pill's link shows a two-tone ring, so it is visible on any admin bar colour
    (P33, 3:1): a dark `#1d2327` outline (2px, offset 1px) with a light `#f0f0f1` outer edge outside
    it (a `box-shadow` of `#f0f0f1`). Neither tone is `#72aee6`. The dropdown opens on hover and on
  Enter, as core's site-name item does, not on plain focus (Ada, 2026-11-30). For LOCAL and STAGING
  the node's `.ab-item` is a focusable `div role="menuitem" tabindex="0"`, not a link (agreed, BQ5).
  - The site name and every other admin bar item keep core's colours.

  - **G (20e), DEVELOPMENT, from the harness.** The pill reads `DEVELOPMENT`, background
    `#c5a5f0`, text `#1d2327`, with the same size, padding, radius and caret as the other two. The
    dropdown heading is `Development site: safe mode is on`; there is no "Detected because"
    line (the filter changed the environment, so the reason is `''`); `Made safe on this site:` then
    `Emails blocked and logged`. The pill's text/background contrast is 7.58:1, and the pill
    against the `#1d2327` bar 7.58:1 (handoff DESIGN.md). At 320px: no caret, the pill's link 46px
    tall, the dropdown no wider than the viewport.
  - **G (20f), DEVELOPMENT, from `WP_ENVIRONMENT_TYPE` set to `development`.** The same pill
    (`DEVELOPMENT`, `#c5a5f0`) and heading (`Development site: safe mode is on`). The "Detected
    because" line is `Detected because WP_ENVIRONMENT_TYPE is set to development`, unless
    ORIGINAL_LOCK differs from SITE_URL and ORIGINAL_CONFIRMED is `1`, when it is the URL line
    (a differing, confirmed URL decides first, and `env_type` then names the environment). No
    LOCAL pill.

  Colour schemes (20a to 20c), STAGING, 1280px: on **every** scheme (Light, Blue, Default) the
  dropdown and its submenu are `background-color: #2c3338` (`{colors.adminbar-submenu}`), the same
  as on the Default scheme, so every colour measured at 1280px still holds: heading and
  protection line `#f0f0f1`, link `#72aee6`, hint `#c3c4c7`. On Light, white on white (about
  1.1:1 for the heading) fails. On **every** scheme (Light, Blue, Default) the pill's focus ring is the
  two-tone ring above (dark `#1d2327` outline, light `#f0f0f1` outer edge, 20d), and the ring is
  clearly visible against the bar: on Light (a `#ffffff` bar) the dark outline carries it, on a
  dark bar the light outer edge does (P33, REVIEW-FEEDBACK Escalate 3: the ring was below 3:1 on
  Light with the one-tone ring).

  At 320px: the bar is 46px tall and shows icons; the label node shows after the site icon as
  the pill with its text, no caret, its link the full 46px; the dropdown opens no wider than the
  viewport (`max-width: 100vw`), nothing off screen and no horizontal scroll.

## Observe at

The admin bar on the front end and in wp-admin; DevTools (Elements → Computed, Network → CSS);
View Source; `wp option get`.

## Regression

- Core's admin bar items (site name, updates, comments, new content, my account) are where and
  as they were, at every width.
- `is_staging_site()` is unchanged: see `confirm-live-site.md`, Regression.
