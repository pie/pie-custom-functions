# Confirming a site is the live site

- Area: 06 Staging detection
- Asana: https://app.asana.com/1/100438094841948/project/1210681019800745/task/1221015296311666
- Automate as: none
- Last run: 2026-12-22, H (1 to 15) and the A, E, G regression passed on the local site (see the PR)

A PIE admin confirms a wrongly detected site is live, which re-baselines `pcf_siteurl` and marks
it confirmed (`pcf_siteurl_confirmed`); nobody else can. A live site whose lock was saved by an
older version (no `pcf_siteurl_confirmed`) can be confirmed too, by the screen's URL (G), and
from Tools → "Confirm live site", which is listed only there: for a PIE admin, on a production
site whose live URL is unconfirmed (H). The plain administrator's refusals, and the absence of the
Tools item for them, are also covered by `tests/presstest/environment_label_test.js`; this script
adds what PressTest can't: a PIE admin and an override user, the nonce, `pcf_siteurl`, and
production.

## Precondition

Do the Precondition of `environment-label.md` in this folder (code under test, safety plugins,
ORIGINAL_LOCK, ORIGINAL_CONFIRMED, SITE_URL, ENV_TYPE, the PIE, override and plain users, the
harness). Log in as the PIE user, browser at 1280px.

## Steps

### A. The plain administrator is refused (S102)

1. `wp option update pie_test_environment_harness url-only` and
   `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'` (STAGING, by URL).
2. As the PIE user, hover over the label and copy the address "This is the live site…" links to
   (CONFIRM_URL).
3. Switch To the plain administrator (PLAIN_ID). Open CONFIRM_URL.
4. Still as the plain administrator, on the dashboard, run in the DevTools console:
   `fetch('/wp-admin/admin-post.php', {method: 'POST', credentials: 'same-origin', body: new URLSearchParams({action: 'pie_environment_confirm_live'})}).then(r => r.text()).then(t => console.log(t.includes('Sorry, you are not allowed')))`
5. Switch back. `wp option get pcf_siteurl`.

### B. A PIE admin with a missing or bad nonce is refused

6. As the PIE user, open CONFIRM_URL. In DevTools → Elements, find the confirmation form's hidden
   nonce field (the hidden input whose name ends in `nonce`, normally `_wpnonce`) and change its
   value to `0000000000`. Click "Yes, this is the live site".
7. `wp option get pcf_siteurl`.
8. Open CONFIRM_URL again, delete the hidden nonce field in DevTools, click "Yes, this is the live
   site".
9. `wp option get pcf_siteurl`.

### C. A PIE admin confirms: the URL decided

10. As the PIE user, open the dashboard, hover over the label, click "This is the live site…".
11. Read the screen. Click Cancel.
12. Click "This is the live site…" again, then "Yes, this is the live site".
13. Reload the dashboard. Open the home page.
14. `wp option get pcf_siteurl`, `wp option get pcf_siteurl_confirmed`, and
    `wp eval 'echo \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key();'`.
15. Sequence, the site moves again: `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'`,
    reload the dashboard.

### D. The override user confirms: the URL didn't decide

16. `wp option delete pie_test_environment_harness`, then
    `wp option update pcf_siteurl "$(wp eval 'echo \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key();')"`
    (the URLs match; the site is LOCAL by WP_ENVIRONMENT_TYPE or by its .local host).
17. Switch To the override user (OVERRIDE_ID). Hover over the label, click "This is the live
    site…". Read the screen.
18. Click "Yes, this is the live site". Reload the dashboard.
19. Switch back. `wp option get pcf_siteurl`.

### D2. The URL decided, and the site stays non-production anyway

A site whose URL changed that is also local by `WP_ENVIRONMENT_TYPE` or its `.local` host. After
confirming it is still local, so the screen must not say the protections "will stop straight away".
With protections its list heading is "These protections stay on:" (BRIEF.md, Amendments, 2026-11-30:
the note shows, and the heading changes, whenever the site will still be non-production after
confirming, whatever the reason). Unit A has no protections, so here the screen shows no list
heading at all: it says "No protections are on." in the one paragraph (Ada, 2026-12-11, copy fix).
The local site is this case with the harness off.

19a. `wp option delete pie_test_environment_harness`, then
     `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'` and
     `wp option update pcf_siteurl_confirmed 1` (a confirmed lock that differs, so the URL
     decides; the site is also local by ENV_TYPE or its .local host). Without
     `pcf_siteurl_confirmed` the URL wouldn't decide (BRIEF.md, Amendments, 2026-12-11).
19b. Switch To the override user. Hover over the label, then click "This is the live site…". Read
     the screen.
19c. Click "Yes, this is the live site". Reload the dashboard.
19d. Switch back. `wp option get pcf_siteurl`.
19e. Repeat 19a to 19d once more as the PIE user, to confirm the note doesn't depend on who
     confirms.

### E. Production: nothing to confirm

20. `wp option update pie_test_environment_harness production` and
    `wp option update pcf_siteurl_confirmed 1` (a confirmed production site). As the PIE user open
    CONFIRM_URL.
21. `wp option update pie_test_environment_harness url-only` and
    `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'`. As the PIE user open
    CONFIRM_URL (the form shows). Leave it open, and in the shell:
    `wp option update pie_test_environment_harness production`. Now click "Yes, this is the live
    site".
22. `wp option get pcf_siteurl`.

### F. Confirming over https on an http `siteurl`

`get_site_url()` takes the request's scheme (https when `is_ssl()`), so a re-baseline built from it
would save an `https` URL on a site whose `siteurl` option is `http`, and the site would stay
detected as staging (BRIEF.md, Amendments, 2026-11-30: the reset saves the `siteurl` option's URL).
`tests/unit/environment/DuplicateSiteLockTest.php` covers this with stubs; this runs the real
WordPress functions. It changes no `siteurl` option: the script fakes one for its one process.

23. Note `ORIGINAL_LOCK` again if you've lost it (`wp option get pcf_siteurl`). Put the script
    below in `scheme-check.php` in the site folder, outside `wp-content`.
24. `wp eval-file scheme-check.php`. It prints five lines.
25. `rm scheme-check.php`, then `wp option update pcf_siteurl 'ORIGINAL_LOCK'`.

```php
<?php
// Pretend siteurl is http://example.test (this process only) and the request is over https.
add_filter( 'pre_option_siteurl', static fn() => 'http://example.test' );
$_SERVER['HTTPS'] = 'on';
// WP-CLI adds its own site_url filter (Runner.php:1699) that pins the scheme to http, which would
// hide the https request. Remove it so get_site_url() takes the request's scheme, as on a web request.
remove_all_filters( 'site_url' );
$fn = '\\Pie\\CustomFunctionsMUPlugin\\';

update_option( 'pcf_siteurl', 'https://li_[pcf_site_url]_ve.example.org' ); // a clone
echo '1 before, staging: ', var_export( call_user_func( $fn . 'is_staging_site' ), true ), "\n";
echo '2 key from the request: ', call_user_func( $fn . 'get_duplicate_site_lock_key' ), "\n";
echo '3 key from a URL: ', call_user_func( $fn . 'get_duplicate_site_lock_key', 'http://example.test' ), "\n";

call_user_func( $fn . 'reset_duplicate_site_url_lock' );
echo '4 saved: ', get_option( 'pcf_siteurl' ), "\n";
echo '5 after, staging: ', var_export( call_user_func( $fn . 'is_staging_site' ), true ), "\n";
```

### G. An unconfirmed live site (Amendment 2026-12-11, confirmed-lock rule)

A live site whose lock was saved by an older version of Hosting Companion: `pcf_siteurl` holds
another URL and there is no `pcf_siteurl_confirmed`. The URL doesn't decide, so it is production
and shows no label, but a PIE admin can still confirm it by the screen's URL. The harness's
`production` mode stands in for a live site on a normal host (the local site's host is `.local`).

25a. `wp option update pie_test_environment_harness production`,
     `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'`, then
     `wp option delete pcf_siteurl_confirmed`.
25b. As the PIE user, open the dashboard.
25c. Switch To the plain administrator (PLAIN_ID). Open CONFIRM_URL
     (`/wp-admin/admin.php?page=pie-environment-confirm-live`). Switch back.
     `wp option get pcf_siteurl` and `wp option get pcf_siteurl_confirmed`.
25d. Switch To the override user (OVERRIDE_ID). Open CONFIRM_URL. Read the screen. Click Cancel.
     Switch back.
25e. As the PIE user, open CONFIRM_URL. Read the screen. Click "Yes, this is the live site".
25f. `wp option get pcf_siteurl`, `wp option get pcf_siteurl_confirmed`, and
     `wp eval 'echo \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key();'`.
25g. As the PIE user, open CONFIRM_URL again (now a confirmed production site).

### H. The Tools menu item (Asana task 1221747979280256, step 1)

"Confirm live site" under Tools, for a PIE admin on a production site whose live URL is
unconfirmed, and for nobody else and no other site. On every other site the screen is still
reached by the admin-bar label's link or its address. As in G, the harness's `production` mode
stands in for a live site on a normal host.

H1. `wp option update pie_test_environment_harness production`,
    `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'`, then
    `wp option delete pcf_siteurl_confirmed` (production, lock saved by an older version).
H2. As the PIE user, open the dashboard. Hover over Tools in the left admin menu and read its
    submenu. Then hover over Settings and read its submenu.
H3. Click "Confirm live site" under Tools. Note the address bar, the page heading, and which
    left-menu item is highlighted.
H4. Open `/wp-admin/admin.php?page=pie-environment-confirm-live` (the typed address).
H5. Switch To the override user (OVERRIDE_ID). Open the dashboard and hover over Tools. Switch
    back.
H6. Switch To the plain administrator (PLAIN_ID). Open the dashboard and hover over Tools. Open
    `/wp-admin/tools.php` and read the Tools submenu in the left menu. Open DevTools → Network,
    then open `/wp-admin/admin.php?page=pie-environment-confirm-live`, then
    `/wp-admin/tools.php?page=pie-environment-confirm-live`, and note each page's status (the
    first, document, row). Switch back.
H7. `wp option get pcf_siteurl` and `wp option get pcf_siteurl_confirmed`.
H8. As the PIE user, open the dashboard, then Tools → "Confirm live site", then click "Yes, this
    is the live site".
H9. On the dashboard it lands on, read the notice, then hover over Tools.
H10. `wp option get pcf_siteurl`, `wp option get pcf_siteurl_confirmed`, and
     `wp eval 'echo \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key();'`.
H11. With DevTools → Network open, open `/wp-admin/admin.php?page=pie-environment-confirm-live`
     and note the page's status.
H12. Sequence, the lock unconfirmed again: `wp option delete pcf_siteurl_confirmed`, reload the
     dashboard and hover over Tools. Then `wp option update pcf_siteurl_confirmed 1`, reload the
     dashboard and hover over Tools.
H13. Staging: `wp option update pie_test_environment_harness staging` and
     `wp option delete pcf_siteurl_confirmed`. As the PIE user, open the dashboard and hover over
     Tools. Hover over the STAGING label, click "This is the live site…", and note the address
     bar and the page heading. Hover over Tools again. Click Cancel.
H14. Development: `wp option update pie_test_environment_harness development`, then H13's
     browser steps (the label reads DEVELOPMENT).
H15. Local: `wp option delete pie_test_environment_harness` (LOCAL, by ENV_TYPE `local` or the
     `.local` host), then H13's browser steps (the label reads LOCAL).

### Clean up

26. `rm wp-content/mu-plugins/zz-pie-test-environment-harness.php`
27. `wp option delete pie_test_environment_harness pie_test_environment_protection`
28. `wp option update pcf_siteurl 'ORIGINAL_LOCK'`
28a. `pcf_siteurl_confirmed` back as found: `wp option update pcf_siteurl_confirmed 1` if
     ORIGINAL_CONFIRMED was `1`, else `wp option delete pcf_siteurl_confirmed`.
29. `wp user delete OVERRIDE_ID PLAIN_ID --reassign=<PIE user ID>`

## Expected

From BRIEF.md (Decisions: "Re-baseline", "Confirmation screen"; Definition of done, items 6 to
10) and the step's DESIGN.md (States, Copy).

- **A (3).** Core's "Sorry, you are not allowed" screen; no form, no "Yes, this is the live site".
- **A (4).** The console prints `true`.
- **A (5).** `https://exam_[pcf_site_url]_ple.com`, unchanged.
- **B (6, 8).** Refused the same way as A: "Sorry, you are not allowed"; no success notice.
- **B (7, 9).** `https://exam_[pcf_site_url]_ple.com`, unchanged.
- **C (11).** A wp-admin screen with no menu entry of its own:
  - `h1` `Treat this site as the live site?`
  - `Hosting Companion thinks this is a staging site.` with "staging" in bold, and **no "because"
    clause**: with the `url-only` harness the detected environment is `local` and the harness filter
    changes it to `staging`, and when the filter changes the environment the reason is `''` (BRIEF.md,
    BQ3 e). The "because its URL has changed from the one it first saw" intro is for a site whose
    URL is the decider with no filter in play (see D2).
  - A table: `Saved live URL` | `https://example.com`; `This site's URL` | SITE_URL, in bold.
  - One paragraph: `If this really is the live site (for example it moved to https or a new domain),
    confirm below. No protections are on.` Unit A has no protections, so there is **no** `These
    protections stay on:` and no `will stop straight away:` sentence, and no list, and no separate
    `No protections are on.` paragraph (Ada, 2026-12-11, copy fix; the brief gives no copy for this
    case). With protections (a later unit, or a filter that adds one) the paragraph ends `confirm
    below. These protections stay on:` then the list: the heading is `stay on`, not `will stop
    straight away`, because the screen asks the filter what the site would be once the URL is saved,
    and the `url-only` harness answers from the *saved* `pcf_siteurl`, which still differs, so it
    says `staging` (BRIEF.md, Amendments, 2026-11-30: the note and the heading follow whenever the
    site will still be non-production after confirming).
  - `Don't do this on a staging, development or local copy:` in bold, then `it would start sending real emails
    and taking real payments.`
  - The extra note: `Confirming registers this site's URL as the live URL, but the site will
    still be identified as staging.` with "staging" in bold and **no "because" clause** and no
    `wp-config.php` hint. The detected
    environment once live is `local` (the `.local` host or `WP_ENVIRONMENT_TYPE`) and the harness
    filter changes it to `staging`; when the filter changes the environment, the reason is `''`,
    so no reason can contradict it (BRIEF.md, BQ3 e). This is a harness artefact, not a real
    staging clone: on a real site whose host isn't local-type the filter isn't involved. The
    no-note case (the URL was the only reason, so confirming turns protections off; with protections
    the heading is `will stop straight away`) can't be shown by this harness; it is covered by
    `ResolveEnvironmentTest::confirming_cases` in `tests/unit/environment/`.
  - A primary button `Yes, this is the live site` and a `Cancel` link. Cancel returns to the
    dashboard.
- **C (12).** The dashboard (`/wp-admin/`, `index.php`), with a green success notice: `This site
  is now treated as live. <SITE_URL> is saved as the live URL, and the staging protections are
  off.` No label after the site name.
- **C (13).** Still no label, on the dashboard and on the home page.
- **C (14).** `pcf_siteurl` and the key are identical, and are SITE_URL with `_[pcf_site_url]_`
  inserted (removing the marker gives SITE_URL). `pcf_siteurl_confirmed` is `1` (BRIEF.md,
  Amendments, 2026-12-11: the button sets it).
- **C (15).** The STAGING label is back: detection still works after a re-baseline.
- **D (17).** The screen opens for the override user; `local` in the opening sentence, followed by
  the reason phrase: `because the site address ends in .local or is localhost` (or `because
  WP_ENVIRONMENT_TYPE is set to <ENV_TYPE>` when ENV_TYPE is `local`; the URL
  table shows SITE_URL in both rows); and the extra note, with "local" in bold (BRIEF.md,
  Amendments, 2026-12-11, last row). When ENV_TYPE is `local`: `Confirming registers this site's
  URL as the live URL, but the site will still be identified as local because
  WP_ENVIRONMENT_TYPE is set to local in wp-config.php. If this is the live site, update
  WP_ENVIRONMENT_TYPE to production.` Otherwise (the `.local` host): `Confirming registers this
  site's URL as the live URL, but the site will still be identified as local because the site
  address ends in .local or is localhost.` (no comma before "because", no `wp-config.php` hint).
  The screen has no protections in Unit A, so it shows the one paragraph, `If this really is the
  live site (for example it moved to https or a new domain), confirm below. No protections are
  on.`, and no list heading. It never says `These protections will stop straight away:` (the site
  stays local after confirming; BRIEF.md, Amendments, 2026-11-30).
- **D (18).** The dashboard with a green success notice that follows BRIEF.md BQ3 (c): `<SITE_URL>
  is registered as the live URL, but the site is currently identified as local because <the same
  reason, as in D (17)>.` When ENV_TYPE is `local` the reason is `WP_ENVIRONMENT_TYPE is set to
  local in wp-config.php. If this is the live site, update WP_ENVIRONMENT_TYPE to production.`;
  otherwise `the site address ends in .local or is localhost.` It does not say "now treated as
  live" or "the staging protections are off". The LOCAL
  label still shows after the reload.
- **D (19).** SITE_URL with the marker inserted, as in C (14).
- **D2 (19b).** The opening sentence gives the URL reason: `Hosting Companion thinks this is a
  local site because its URL has changed from the one it first saw.` (URL table: `Saved live URL`
  `https://example.com`, `This site's URL` SITE_URL in bold). Because the site stays local, the
  screen shows the extra note, worded as in D (17): the `WP_ENVIRONMENT_TYPE is set to local in
  wp-config.php. If this is the live site, update WP_ENVIRONMENT_TYPE to production.` form when
  ENV_TYPE is `local`, otherwise the `the site address ends in .local or is localhost.` form. The reason is the one that remains after confirming, never the
  URL. With no protections (Unit A) the paragraph is `If this really is the live site (for example it
  moved to https or a new domain), confirm below. No protections are on.` and there is no list
  heading; with protections the heading would be `These protections stay on:` (BRIEF.md,
  Amendments, 2026-11-30: the site stays non-production after confirming). The screen never says
  `These protections will stop straight away:` while the note is shown.
- **D2 (19c).** Dashboard, green success notice, worded as in D (18): `<SITE_URL> is registered as
  the live URL, but the site is currently identified as local because <the same reason>.` Not
  "now treated as live". The
  LOCAL label still shows after the reload.
- **D2 (19d).** SITE_URL with the marker inserted, as in C (14).
- **D2 (19e).** The same as 19b to 19d for the PIE user.
- **E (20).** Refused: no form and nothing to confirm (a confirmed production site).
- **E (21).** Refused; no success notice.
- **E (22).** `https://exam_[pcf_site_url]_ple.com`, unchanged.
- **G (25b).** No label after the site name: the site is production (an unconfirmed lock doesn't
  decide), and nothing new shows in the admin bar (BRIEF.md, Amendments, 2026-12-11, (4): no new
  admin-bar state).
- **G (25c).** "Sorry, you are not allowed"; `pcf_siteurl` is `https://exam_[pcf_site_url]_ple.com`,
  unchanged, and `wp option get pcf_siteurl_confirmed` says the option doesn't exist (S102).
- **G (25d).** The screen opens for the override user (not refused, not "nothing to confirm"),
  with a "Yes, this is the live site" button. In place of the "Detected because …" wording it
  shows exactly: `This site's live address was saved by an older version of Hosting Companion and
  hasn't been confirmed yet.` No "because its URL has changed" wording. Cancel writes nothing.
- **G (25e).** The same screen for the PIE user. After "Yes, this is the live site": the
  dashboard with a green success notice reading exactly `This site is confirmed as the live site.
  <SITE_URL> is saved as the live URL.` (BRIEF.md, Amendments, 2026-12-11, success notice). It does
  not say "now treated as live" or "the staging protections are off". No label.
- **G (25f).** `pcf_siteurl` and the key are identical (SITE_URL with the marker inserted), and
  `pcf_siteurl_confirmed` is `1`.
- **G (25g).** Refused: no form and nothing to confirm, as E (20). A confirmed production site is
  refused; an unconfirmed one is not.

- **H (2).** Under Tools, an item reading exactly `Confirm live site` (BRIEF.md, step 1,
  Decisions: label and parent `tools.php`). No such item under Settings, or anywhere else in the
  menu.
- **H (3).** The address is `/wp-admin/tools.php?page=pie-environment-confirm-live` (WordPress's
  address for a Tools sub-page). The `h1` is `Treat this site as the live site?` and the screen is
  the one in G (25d): the older-version line and a "Yes, this is the live site" button. Tools is
  the open, highlighted menu, with "Confirm live site" as the current item.
- **H (4).** The same screen as H (3), not refused (BRIEF.md, Decisions: core resolves
  `admin.php?page=pie-environment-confirm-live` in both placements).
- **H (5).** The override user sees `Confirm live site` under Tools too: an override user is a PIE
  admin (S102; API.md, `can_confirm_live`).
- **H (6).** No `Confirm live site` under Tools, on the dashboard or on `tools.php`. Both
  addresses: `Sorry, you are not allowed to access this page.`, no form, and status `403`.
- **H (7).** `https://exam_[pcf_site_url]_ple.com`, unchanged, and `pcf_siteurl_confirmed` doesn't
  exist.
- **H (9).** The dashboard, with the green success notice as in G (25e): `This site is confirmed as
  the live site. <SITE_URL> is saved as the live URL.` Tools has no `Confirm live site` on this
  page already (BRIEF.md, Decisions: the menu is built after the save).
- **H (10).** As G (25f): `pcf_siteurl` and the key identical (SITE_URL with the marker
  inserted), `pcf_siteurl_confirmed` `1`.
- **H (11).** Refused: nothing to confirm, no form, status `409` (a confirmed production site;
  BRIEF.md, Decisions).
- **H (12).** With `pcf_siteurl_confirmed` deleted, `Confirm live site` is back under Tools; with
  it set to `1`, it is gone again.
- **H (13), (14), (15).** On each of staging, development and local: no `Confirm live site` under
  Tools, before or after opening the screen, though the lock is unconfirmed (BRIEF.md, Decisions:
  not `has_live_site_to_confirm()`). The label's "This is the live site…" link opens
  `/wp-admin/admin.php?page=pie-environment-confirm-live`, with the `h1` `Treat this site as the
  live site?` and a "Yes, this is the live site" button. Cancel returns to the dashboard.

- **F (24).** Exactly these five lines (`_[pcf_site_url]_` is the marker, in the middle of the URL):
  1. `1 before, staging: true`
  2. `2 key from the request: https://ex_[pcf_site_url]_ample.test` (the request's scheme: the trap
     the reset must avoid)
  3. `3 key from a URL: http://ex_[pcf_site_url]_ample.test` (the URL passed in is used as given)
  4. `4 saved: http://ex_[pcf_site_url]_ample.test` (the `siteurl` option's scheme, not the
     request's; `https://` here fails DoD 8)
  5. `5 after, staging: false`

## Observe at

The page; the left admin menu (H); the DevTools console, Elements and Network panels (the
document's status in H); `wp option get pcf_siteurl`; the output of `wp eval-file` (F).

## Regression

`is_staging_site()`, Contact Form 7's spam filter and multisite domain mapping keep working on a
clone (BRIEF.md, Decisions; SYSTEM.md, Fragile areas, 4). `is_staging_site()` compares URLs without
the scheme, the host's case or a trailing slash (Amendment 2026-12-10), and is not gated by
`pcf_siteurl_confirmed` (Amendment 2026-12-11, (3)): 1 gives the same answer with the option
present or deleted.

1. `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'`, then
   `wp eval 'var_dump( has_filter( "wpcf7_spam", "__return_false" ) );'` prints an `int` (the spam
   check is off on a clone). Run it with `pcf_siteurl_confirmed` set to `1`, then again after
   `wp option delete pcf_siteurl_confirmed`: an `int` both times.
2. `wp option update pcf_siteurl 'ORIGINAL_LOCK'`; if ORIGINAL_LOCK without the marker equals
   SITE_URL, the same command prints `bool(false)`.
3. Multisite domain mapping needs a multisite on a `staging.tempurl.host` host, which the local
   site isn't: checked by the diff instead (TEST-PLAN check 8: `staging_setup()` and
   `update_domain_mapping()` unchanged).
