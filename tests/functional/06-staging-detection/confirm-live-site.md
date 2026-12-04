# Confirming a site is the live site

- Area: 06 Staging detection
- Asana: https://app.asana.com/1/100438094841948/project/1210681019800745/task/1221015296311666
- Automate as: none
- Last run: 2026-11-30, C (11) and F re-run after fix round 3: passed as the PIE user (see the PR)

A PIE admin confirms a wrongly detected site is live, which re-baselines `pcf_siteurl`; nobody
else can. The plain administrator's refusals are also covered by
`tests/presstest/environment_label_test.js`; this script adds what PressTest can't: a PIE admin
and an override user, the nonce, `pcf_siteurl`, and production.

## Precondition

Do the Precondition of `environment-label.md` in this folder (code under test, safety plugins,
ORIGINAL_LOCK, SITE_URL, ENV_TYPE, the PIE, override and plain users, the harness). Log in as the
PIE user, browser at 1280px.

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
14. `wp option get pcf_siteurl`, and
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
confirming it is still local, so the screen must not say the protections "will stop straight away":
its list heading is "These protections stay on:" (BRIEF.md, Amendments, 2026-11-30: the note shows,
and the heading changes, whenever the site will still be non-production after confirming,
whatever the reason). The local site is this case with the harness off.

19a. `wp option delete pie_test_environment_harness`, then
     `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'` (the URL differs, so the
     URL decides; the site is also local by ENV_TYPE or its .local host).
19b. Switch To the override user. Hover over the label, then click "This is the live site…". Read
     the screen.
19c. Click "Yes, this is the live site". Reload the dashboard.
19d. Switch back. `wp option get pcf_siteurl`.
19e. Repeat 19a to 19d once more as the PIE user, to confirm the note doesn't depend on who
     confirms.

### E. Production: nothing to confirm

20. `wp option update pie_test_environment_harness production`. As the PIE user open CONFIRM_URL.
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

### Clean up

26. `rm wp-content/mu-plugins/zz-pie-test-environment-harness.php`
27. `wp option delete pie_test_environment_harness pie_test_environment_protection`
28. `wp option update pcf_siteurl 'ORIGINAL_LOCK'`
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
  - `If this really is the live site (for example it moved to https or a new domain), confirm
    below. These protections stay on:` then the protections list (Unit A has none). The heading is
    `stay on`, not `will stop straight away`, because the screen asks the filter what the site
    would be once the URL is saved, and the `url-only` harness answers from the *saved*
    `pcf_siteurl`, which still differs, so it says `staging` (BRIEF.md, Amendments, 2026-11-30: the
    note and the heading follow whenever the site will still be non-production after confirming).
  - `Don't do this on a staging or local copy:` in bold, then `it would start sending real emails
    and taking real payments.`
  - The extra note: `Confirming saves this site's URL as the live URL, but this site will still
    be treated as staging.` with "staging" in bold and **no "because" clause**. The detected
    environment once live is `local` (the `.local` host or `WP_ENVIRONMENT_TYPE`) and the harness
    filter changes it to `staging`; when the filter changes the environment, the reason is `''`,
    so no reason can contradict it (BRIEF.md, BQ3 e). This is a harness artefact, not a real
    staging clone: on a real site whose host isn't local-type the filter isn't involved. The
    no-note case (the URL was the only reason, so confirming turns protections off, with heading
    `will stop straight away`) can't be shown by this harness; it is covered by
    `ResolveEnvironmentTest::confirming_cases` in `tests/unit/environment/`.
  - A primary button `Yes, this is the live site` and a `Cancel` link. Cancel returns to the
    dashboard.
- **C (12).** The dashboard (`/wp-admin/`, `index.php`), with a green success notice: `This site
  is now treated as live. <SITE_URL> is saved as the live URL, and the staging protections are
  off.` No label after the site name.
- **C (13).** Still no label, on the dashboard and on the home page.
- **C (14).** The two values are identical, and are SITE_URL with `_[pcf_site_url]_` inserted
  (removing the marker gives SITE_URL).
- **C (15).** The STAGING label is back: detection still works after a re-baseline.
- **D (17).** The screen opens for the override user; `local` in the opening sentence, followed by
  the reason phrase: `because the site address ends in .local or is localhost` (or `because
  WP_ENVIRONMENT_TYPE is set to <ENV_TYPE>` when ENV_TYPE is `local` or `development`; the URL
  table shows SITE_URL in both rows); and the extra note: `Confirming saves this site's URL as
  the live URL, but this site will still be treated as local, because <the same reason phrase>.`
  with "local" in bold.
  The list heading is `These protections stay on:`, not `These protections will stop straight
  away:` (the site stays local after confirming; BRIEF.md, Amendments, 2026-11-30).
- **D (18).** The dashboard with a green success notice that follows BRIEF.md BQ3 (c): `<SITE_URL>
  is saved as the live URL. This site is still treated as local, because <the same reason
  phrase>.` It does not say "now treated as live" or "the staging protections are off". The LOCAL
  label still shows after the reload.
- **D (19).** SITE_URL with the marker inserted, as in C (14).
- **D2 (19b).** The opening sentence gives the URL reason: `Hosting Companion thinks this is a
  local site because its URL has changed from the one it first saw.` (URL table: `Saved live URL`
  `https://example.com`, `This site's URL` SITE_URL in bold). Because the site stays local, the
  screen shows the extra note: `Confirming saves this site's URL as the live URL, but this site
  will still be treated as local, because <reason phrase>.`, where the phrase is `WP_ENVIRONMENT_TYPE
  is set to <ENV_TYPE>` when ENV_TYPE is `local` or `development`, otherwise `the site address
  ends in .local or is localhost`. The reason is the one that remains after confirming, never the
  URL. The list heading is `These protections stay on:` (BRIEF.md, Amendments, 2026-11-30: the site
  stays non-production after confirming), and the screen never says `These protections will stop
  straight away:` while the note is shown.
- **D2 (19c).** Dashboard, green success notice: `<SITE_URL> is saved as the live URL. This site
  is still treated as local, because <the same reason phrase>.` Not "now treated as live". The
  LOCAL label still shows after the reload.
- **D2 (19d).** SITE_URL with the marker inserted, as in C (14).
- **D2 (19e).** The same as 19b to 19d for the PIE user.
- **E (20).** Refused: no form and nothing to confirm.
- **E (21).** Refused; no success notice.
- **E (22).** `https://exam_[pcf_site_url]_ple.com`, unchanged.

- **F (24).** Exactly these five lines (`_[pcf_site_url]_` is the marker, in the middle of the URL):
  1. `1 before, staging: true`
  2. `2 key from the request: https://ex_[pcf_site_url]_ample.test` (the request's scheme: the trap
     the reset must avoid)
  3. `3 key from a URL: http://ex_[pcf_site_url]_ample.test` (the URL passed in is used as given)
  4. `4 saved: http://ex_[pcf_site_url]_ample.test` (the `siteurl` option's scheme, not the
     request's; `https://` here fails DoD 8)
  5. `5 after, staging: false`

## Observe at

The page; the DevTools console and Elements panel; `wp option get pcf_siteurl`; the output of
`wp eval-file` (F).

## Regression

`is_staging_site()`, Contact Form 7's spam filter and multisite domain mapping are unchanged
(BRIEF.md, Decisions; SYSTEM.md, Fragile areas, 4).

1. `wp option update pcf_siteurl 'https://exam_[pcf_site_url]_ple.com'`, then
   `wp eval 'var_dump( has_filter( "wpcf7_spam", "__return_false" ) );'` prints an `int` (the spam
   check is off on a clone).
2. `wp option update pcf_siteurl 'ORIGINAL_LOCK'`; if ORIGINAL_LOCK without the marker equals
   SITE_URL, the same command prints `bool(false)`.
3. Multisite domain mapping needs a multisite on a `staging.tempurl.host` host, which the local
   site isn't: checked by the diff instead (TEST-PLAN, `is_staging_site()` and its callers
   unchanged).
