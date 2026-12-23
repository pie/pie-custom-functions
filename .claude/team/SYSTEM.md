# How PIE Hosting Companion behaves

Drafted by `/ada:onboard` from the code and its history; **corrected by a developer**. Anything
marked *(unverified)* is a reading of the code nobody has confirmed yet. The team trusts this file,
so a wrong line here becomes wrong code: fix it, don't work round it.

Paths are relative to `plugins/pie-custom-functions/`. **main** is `pie-custom-functions.php`,
**MU** is `pie-custom-functions-mu.php`, **env** is `pie/environment.php` and **env-label** is
`pie/environment-label.php`. The code is plain namespaced functions; there are no
classes.

## The model

Two entry points:

- **The normal plugin** (main) is what WordPress installs and updates. It deploys the MU files,
  runs the update checker and hides the MU entry from the plugins list. It does nothing else.
- **The MU loader** (MU) is the copy in `wp-content/mu-plugins/`, plus the `pie/` folder next to
  it. All the features run from there (MU:42-49). It checks PHP 8.0 first and only shows a notice
  on older PHP (MU:27-40).

What it stores (no custom tables, no transients, no REST routes):

| Key | Kind | Written | Read | What |
|---|---|---|---|---|
| `pie_custom_functions_version` | option | main:138 | main:292 | The version last deployed to `mu-plugins` |
| `pie_admin_role_cleanup_done` | option | MU:76 | MU:63 | One-off migration flag for removing the legacy `pie_admin` role |
| `pcf_siteurl` | option | MU:263 (`set_duplicate_site_url_lock()`, `add_option`, only when it is missing); MU:278 (`reset_duplicate_site_url_lock()`, `update_option`, from the "This is the live site" confirmation) | MU:331 (`is_staging_site()`); env:61 (`get_live_site_url()`) | The live site URL with `_[pcf_site_url]_` inserted at its midpoint, for staging detection. The MU file writes the marker as a literal (MU:313) and `is_staging_site()` strips its own literal; `get_live_site_url()` strips `LIVE_URL_MARKER` (env:50) |
| `pcf_siteurl_confirmed` | option | MU:264 (`set_duplicate_site_url_lock()`, `add_option`, only in the request that adds `pcf_siteurl`); MU:279 (`reset_duplicate_site_url_lock()`, `update_option`). Nothing else; an upgrade writes nothing | MU:293 (`is_live_url_confirmed()`), called by env:234 (`get_resolved_environment()`), env-label:256 (`should_list_confirm_live_page()`) and env-label:310 (`has_live_site_to_confirm()`) | `'1'` when the live URL in `pcf_siteurl` is confirmed. Missing on a lock saved by an older version (unconfirmed): `get_environment()` then ignores the URL check. `is_staging_site()` doesn't read it |
| `pie_csp_header` | option | Settings API (sec:112) | sec:30 | The CSP header value |
| `pie_update_watchdog` | option, autoload off | wd:65, 112-114, 138-142 | wd | Map of update key → `{type, name, started_at}` |
| `pie_admin_override` | user meta | adm:63 (set) / adm:65 (delete) | MU:135 | Makes a non-`@pie.co.de` user a PIE admin |

Constants:

- `PIE_CSP_HEADER` in `wp-config.php` overrides the `pie_csp_header` option (sec:26).
- `WPMUDEV_LIMIT_TO_USER` is defined by the plugin (MU:158).
- The watchdog uses namespaced `const`s: `OPTION_KEY`, `STUCK_MINUTES = 15`, `CRON_HOOK`
  (wd:18-20).

Filters the plugin offers:

- `pie_hosting_companion_is_pie_admin` (MU:137)
- `pie_hosting_companion_environment` (env:313, in `filter_environment()`): the environment, given
  the detected one and the resolved array. A value other than `production`, `staging`,
  `development` or `local` is logged (`[PIE Environment]`) and the detected one is used. It also runs on the confirmation
  screen, on the environment the site would be detected as once its URL is the live URL
  (`get_environment_once_live()`). When it changes the environment, the reason and detail given
  out are `''`, so no "because" phrase is shown (`filter_resolved_environment()`).
- `pie_hosting_companion_environment_protections` (env:368): the lines under "Made safe on this
  site:", an array of strings, empty in Unit A. Units B to E each add theirs.
- `pie_update_watchdog_alert_email` (wd:165)
- `PIE\Redirections\filters\redirect_rules` (redir:82)
- `PIE\Redirections\filters\redirect_url` (redir:325)

## What fires when

| When | Hook → callback | Writes / does |
|---|---|---|
| Activation | `register_activation_hook` → `pie_custom_functions_init(true)` (main:26) | Deploys the MU files; `wp_die()` on failure |
| Every request, `plugins_loaded` | `pie_custom_functions_load_composer` (main:29) | Loads `vendor/autoload.php` and builds the update checker (main:42-50) |
| Every request, `plugins_loaded` | `update_check` (main:30, 286-298) | If the stored version is below the header version, redeploys |
| MU load, top level | `get_users( search '*@pie.co.de' )` (MU:149-158) | Defines `WPMUDEV_LIMIT_TO_USER` |
| MU load, top level | `set_duplicate_site_url_lock()` (MU:172) | Adds `pcf_siteurl` if missing, and `pcf_siteurl_confirmed` with it; writes nothing when `pcf_siteurl` is there |
| MU load, top level | `is_staging_site()` (MU:174) | On staging, hooks the two staging callbacks below |
| `init` | `migrate_remove_pie_admin_role` (MU:78) | Removes the `pie_admin` role once |
| `user_has_cap` | `grant_pie_admin_caps` (MU:102) | Gives PIE admins every administrator cap |
| `wpcf7_spam`, staging only | `__return_false` (MU:177) | Turns off Contact Form 7's spam check |
| `admin_init`, staging only | `staging_setup` (MU:180) | Multisite domain mapping |
| Profile screens | `render_` / `save_pie_admin_override_field` (adm:30-31, 68-69) | `pie_admin_override` meta |
| `load-plugins.php` | `pie_register_hidden_plugins_filter` (util:70-71) | Adds the `all_plugins` filter |
| `admin_init` | `pie_block_hidden_plugin_pages` (util:97) | 403 for a hidden `?page=` slug |
| `admin_menu`, priority 999 | `pie_remove_hidden_plugin_menu_pages` (util:98) | Removes hidden menus |
| `wp_headers` | `add_csp_to_wp_headers` (sec:54) | CSP on the front end |
| `admin_init`, `login_init` | `send_csp_header` (sec:77-78) | CSP in admin and on login |
| `admin_init`, `admin_menu` | `register_csp_settings`, `register_settings_page` (sec:123, 150) | Settings > Pie Security Headers |
| `parse_request`, priority 1 | `handle_redirects` (redir:411) | Redirects, then `exit` |
| `upgrader_pre_install` | `record_update_start` (wd:22) | Watchlist entry and a single cron event 15 minutes on |
| `upgrader_process_complete` | `record_update_complete` (wd:23) | Clears the entry and the event |
| `pie_update_watchdog_check` (cron) | `check_stuck_update` (wd:24) | Removes the entry and emails the alert |
| `admin_bar_menu`, priority 31 | `add_environment_node` (env-label:40) | When the site isn't production, the label after the site name (core's is at 30) |
| `wp_enqueue_scripts`, `admin_enqueue_scripts` | `enqueue_environment_styles` (env-label:41-42) | `pie/css/environment.css`, only while the admin bar shows on a site that isn't production |
| `admin_menu` | `register_confirm_live_page` (env-label:43) | PIE admins only: the confirmation screen, under Tools as "Confirm live site" when `should_list_confirm_live_page()` (env-label:255), otherwise with no menu entry (parent `options.php`) |
| `load-<the suffix add_submenu_page() returns>`: `load-tools_page_pie-environment-confirm-live` under Tools, `load-admin_page_pie-environment-confirm-live` otherwise | `check_confirm_live_page`, hooked inside `register_confirm_live_page()` (env-label:289), not at file load: WordPress builds the load hook from the parent | Refuses the screen before output: not allowed, or production with a confirmed live URL |
| `admin_post_pie_environment_confirm_live` (no `nopriv`) | `handle_confirm_live` (env-label:44) | Checks, then `reset_duplicate_site_url_lock()` and a redirect to the dashboard |
| `admin_notices` | `render_confirmed_notice` (env-label:45) | The success notice on the dashboard after confirming |
| `removable_query_args` | `add_confirmed_query_arg` (env-label:46) | Strips `pie-environment-confirmed` from the address bar |

## Fragile areas

### 1. MU self-deploy

How it works (`pie_custom_functions_init`, main:68-139):

1. It bails if `WPMU_PLUGIN_DIR` isn't defined (main:78).
2. It copies `pie/` to `WPMU_PLUGIN_DIR/pie` atomically (main:95, 197-238). It builds `pie-new`,
   renames the live folder to `pie-old` and `pie-new` to live, then deletes `pie-old`. It rolls
   back if promotion fails, and logs `CRITICAL` if the rollback fails too (main:226).
3. It copies the MU file to `pie-custom-functions-mu.php.new` and `rename()`s it over the live one
   (main:110-135).
4. Only then does it record the version (main:138). On failure the version isn't recorded, so the
   next request tries again.

Traps:

- `update_check` runs on every request (main:30, 295-296). Every failure path returns before
  the version is recorded (main:95-105, 121, 134, 138), so a deploy that keeps failing is retried
  in full on every request.
- There's no lock. Two concurrent requests can both deploy: one can delete `pie-new` while the
  other is copying into it (main:203-205), giving a false failure, a retry, and possibly the
  `CRITICAL` log (main:226). Not reproduced. Even a single deploy has a moment between main:218
  and main:223 when `mu-plugins/pie/` doesn't exist. The MU loader is fatal then, because it
  calls `pie_hide_plugin()` from `pie/utilities.php` at load (MU:51). It uses nothing from
  `pie/environment.php` at load (area 4, the marker), and `pie/environment-label.php` adds no
  hooks when `environment.php` hasn't loaded (env-label:34), so a lone missing `environment.php`
  loses only the environment label and the confirmation screen.
- `vendor/autoload.php` is required unconditionally (main:43). A release zip without `vendor/` is
  fatal. `.zipignore` only excludes `composer.*` and `*.log`, so vendor ships.
- There's no deactivation or uninstall hook. The MU files and options stay after the plugin is
  removed.
- History: "hotfix incorrect mu plugin path" (#39) and "Fix error on update" (#65) were both in
  this path.
- The update checker is `yahnis-elsts/plugin-update-checker` v5.7, reading
  `https://pie.github.io/pie-custom-functions/update.json` (main:45-49). It's loaded only by the
  normal plugin.

To test: activate on a site with no MU copy; deploy over an existing MU copy by lowering
`pie_custom_functions_version`; make `mu-plugins` unwritable and check that the version isn't
recorded and the old copy still loads.

### 2. PIE admin capabilities

- `is_pie_admin_email()` is `str_ends_with( $email, '@pie.co.de' )` (MU:111). It is
  case-sensitive, and WordPress doesn't lowercase emails on save (`sanitize_email()` keeps
  `x@PIE.CO.DE` as it is), so a mixed-case PIE address isn't a PIE admin. The WPMU DEV
  `get_users()` search (MU:149) is a case-insensitive SQL `LIKE`, so that same address *is* given
  WPMU DEV access: the two checks disagree.
- `is_pie_admin()` is true for that email or for `pie_admin_override` meta, then filtered
  (MU:126-138).
- `grant_pie_admin_caps` copies every cap from the `administrator` role into `allcaps` on
  `user_has_cap` (MU:88-100). Nothing is stored and no role is assigned. It overwrites caps that
  were denied.
- The override checkbox only renders for a viewer with a PIE email, on a profile without one
  (adm:17-27). Saving checks the nonce `pie_admin_override_{id}`, a PIE-email current user and
  `edit_user` (adm:41-65).
- `WPMU DEV` access goes to `@pie.co.de` users only. Override-meta users aren't included
  (MU:149-158). The `define()` is unguarded: if `wp-config.php` already defines
  `WPMUDEV_LIMIT_TO_USER`, PHP 8 gives a warning ("Constant already defined") and carries on with
  the wp-config value. On multisite, `get_users()` is scoped to the current site
  (`WP_User_Query` defaults `blog_id`, class-wp-user-query.php:94), so a super-admin with no role
  on that site is left out (code only; not tested on a multisite).
- Anyone whose email becomes an `@pie.co.de` address becomes an administrator. A user changing
  their own email must confirm it from the new address first (core
  `send_confirmation_on_profile_email`). An administrator editing another user's email, WP-CLI,
  `wp_update_user()` and `wp_insert_user()` skip that confirmation, so any administrator can make
  any user a PIE admin.

To test: a PIE-email user, an override user and a plain user, each on a capability check, the
plugins screen and the WPMU DEV dashboard.

### 3. CSP header

- The value is the `PIE_CSP_HEADER` constant if it's non-empty, else the option. CR and LF are
  stripped (sec:25-35).
- The front end gets it through `wp_headers`. Admin and login get it through `header()` on
  `admin_init` / `login_init`, guarded by `headers_sent()` and skipped for AJAX (sec:66-78).
- The settings page needs `is_pie_admin()` and `manage_options` (sec:137-165). The sanitiser keeps
  the old value for a non-PIE admin, returns `''` for an array, and otherwise unslashes, strips
  CR/LF and trims (sec:92-105).
- There is no syntax check. A bad policy can break wp-admin; the constant is the way back in.
- The form shows the option, not the constant, when the constant is set (a notice says it's
  active).
- REST responses get no CSP header: `rest_api_loaded` runs on `parse_request` and exits before
  `wp_headers` fires (checked with curl on `/wp-json/`).
- **In wp-admin, core replaces the header.** Core's `send_frame_options_header` also runs on
  `admin_init` at priority 10, after this plugin's MU callback, and its `header()` call replaces
  ours: `admin-post.php` was seen sending `Content-Security-Policy: frame-ancestors 'self';`
  instead of the configured policy. The same hook order applies to every wp-admin page (from the
  code; only `admin-post.php` was checked). `wp-login.php` sends the configured policy.
- The front end may be page-cached, so a `HEAD` request can show an old response without the
  header; check with a cache-busting query string.

To test: an empty value sends no header; a value sends exactly that header on the front end,
admin and login; the constant wins; a non-PIE admin can't see or save the page.

### 4. Staging detection

- On first load, `pcf_siteurl` is set to the site URL with a marker inserted at its midpoint
  (MU:256-317). The URL is the `siteurl` option, not `get_site_url()`, which takes the request's
  scheme. The marker is there so a search-and-replace on a staging clone doesn't rewrite it.
- **Confirmed lock.** In the same request, and only when it adds the lock (a new install),
  `set_duplicate_site_url_lock()` adds `pcf_siteurl_confirmed` = `'1'` (MU:256-265). When
  `pcf_siteurl` is already there it writes nothing, so a lock saved by an older version, before
  this option existed, stays **unconfirmed**: an upgrade writes nothing. The only other writer is
  `reset_duplicate_site_url_lock()` (the "This is the live site" button), which sets both
  (MU:275-280). `is_live_url_confirmed()` (MU:292) reads it.
- `is_staging_site()` removes the marker and compares the result with `siteurl` through
  `normalise_lock_url()` (MU:328-363): without the scheme, the host's case or a trailing slash;
  port and path still count. Any other difference means staging. It doesn't read
  `pcf_siteurl_confirmed`, so CF7 and multisite domain mapping behave the same whether the lock is
  confirmed or not.
- On staging, Contact Form 7's spam check is off (MU:177). On a multisite whose `HTTP_HOST`
  contains `staging.tempurl.host`, `update_domain_mapping` rewrites every site but blog 1 to
  `{domain}.{main host}`, with its `siteurl` and `home` (MU:193-240). It runs on every
  `admin_init` while on staging.

Traps:

- A real `siteurl` change on a live site (a new domain, or a new path) looks like staging until a
  PIE admin confirms the live site. An http to https change no longer does: the scheme isn't
  compared.
- A site whose first load is already a clone stores the clone's URL as live.
- **A site installed before its launch** (on a temporary host such as `*.tempurl.host`) has a lock
  holding the temporary URL. After launch on its real domain, `is_staging_site()` sees a clone,
  and so does `get_environment()` once the lock is confirmed (a new install's lock is confirmed
  from the start). **At launch, a PIE admin presses "This is the live site"** on the confirmation
  screen (Tools > Confirm live site while the site is production with an unconfirmed lock, the
  admin-bar label's link otherwise, or `/wp-admin/admin.php?page=pie-environment-confirm-live`), which saves the real domain
  as the confirmed live URL. The plugin can't tell a launch from a clone by itself: it can't know a
  site's intended production domain, and staging and development sites can be on public domains
  too.
- `$_SERVER['HTTP_HOST']` is read without `isset` or sanitising (MU:197).
- `get_sites()` is called with no arguments (MU:216) and `WP_Site_Query` returns 100 sites by
  default, so a network with more than 100 sites is only partly mapped.
- `is_staging_site()` (and so CF7's spam filter and multisite domain mapping) still sees a local
  copy as live unless its `siteurl` differs from the stored one. `get_environment()` (below) is
  what detects local copies.
  The Asana card "Set up staging and local sites safely by default" is about this area.

Environment detection (`Pie\Environment`, env and env-label), which units B to E build on. Four
environments, as WordPress has them: `production`, `staging`, `development`, `local`.

- `resolve_environment()` (env:159) is pure. The first check that matches decides, and `reason`
  names it:
  - **url**: the live URL is **confirmed** (the fourth parameter, `$live_url_confirmed`), is set,
    and differs from `siteurl` (`is_live_url()`, env:129, comparing with `normalise_site_url()`,
    env:109, the same rules as `is_staging_site()`). The environment is `WP_ENVIRONMENT_TYPE` when
    it is `staging`, `development` or `local`; else `local` on a local-type host; else `staging`.
    `WP_ENVIRONMENT_TYPE=production` never makes a clone production, as `wp-config.php` is copied
    with a clone. While the lock is unconfirmed this check doesn't decide, and the two below do.
  - **env_type**: `WP_ENVIRONMENT_TYPE` set explicitly to `staging`, `development` or `local`; the
    environment is that value.
  - **host**: `localhost` or a host ending in `.local` or `.test`, compared lowercased, so
    `LOCALHOST` and `DEV.EXAMPLE.LOCAL` count (`local`; `get_local_host_marker()`, env:73, which
    returns `''` for a URL with no host).

  Otherwise `production`, with `reason` and `detail` `''`.
- `get_environment()` resolves once per request (static cache, env:226), on first call, never at
  include (S103), with `is_live_url_confirmed()` from the MU file, then applies
  `pie_hosting_companion_environment`. `get_environment_reason()` is the detected reason, or `''`
  (reason and detail) when the filter changes the environment, so no "because" phrase contradicts
  it (`filter_resolved_environment()`, BQ3 e).
- `get_explicit_environment_type()` (env:211) is `null` unless the constant or the environment
  variable is set; `wp_get_environment_type()` alone can't tell "unset" from "production". As in
  core, the environment variable counts only when `getenv()` exists (a host can disable it);
  without it, only the constant counts.
- **Re-baseline.** A PIE admin with `manage_options` confirms on the screen
  `admin.php?page=pie-environment-confirm-live`; `handle_confirm_live()` (env-label:377) checks
  the user, then the nonce (a bad or missing one gets the same "not allowed"), then that there is
  a live site to confirm, notes whether the site was production (so its lock was unconfirmed),
  and calls `reset_duplicate_site_url_lock()`. It redirects to the dashboard with
  `pie-environment-confirmed=1`, or `=unconfirmed-live` for an unconfirmed production site, whose
  notice is "This site is confirmed as the live site. … is saved as the live URL." The reset saves
  `get_duplicate_site_lock_key( get_option( 'siteurl' ) )`: the `siteurl` option, not
  `get_site_url()`, which takes the request's scheme (and the `site_url` filter) (from the code,
  `wp-includes/link-template.php:3933-3934`). It also sets `pcf_siteurl_confirmed`.
- **What can be confirmed.** The screen (`check_confirm_live_page()`, env-label:329) and the
  handler both ask `has_live_site_to_confirm()` (env-label:309): the site isn't production, **or**
  its lock is unconfirmed. They refuse only a production site with a confirmed lock. The admin
  bar shows nothing new on an unconfirmed production site: a PIE admin with `manage_options`
  reaches the screen from Tools > Confirm live site (`should_list_confirm_live_page()`,
  env-label:255), listed only there, so a staging clone isn't invited to promote itself from the
  menu; on a site that isn't production the admin-bar label's link reaches it. There, in place of the "thinks this is a … site because …" line, it says "This site's
  live address was saved by an older version of Hosting Companion and hasn't been confirmed yet."
- **Release step for the confirmed-lock rule.** After the release, a PIE admin confirms each
  existing install, from a read-only audit listing locks with no `pcf_siteurl_confirmed`. Unit B
  to Unit E don't ship until that's done: until then an existing install's clone is not detected
  by the URL.
- Confirming only ends the **url** reason. A site that is staging, development or local by
  `env_type` or host stays so, whatever reason decides it now. The screen predicts this with
  `get_environment_once_live()` (env:260: `resolve_environment()` with the live URL equal to
  `siteurl` and confirmed, then the environment filter) and, when the site will still not be
  production, shows the note naming the environment and the reason it will have then. The success
  notice reads the environment after confirming and says the same. In that case the protections
  list is headed "These protections stay on:"; otherwise "These protections will stop straight
  away:". With no protections on, there is no heading or list: the sentence ends "confirm below.
  No protections are on."

More traps:

- The marker `_[pcf_site_url]_` is written in three places: `LIVE_URL_MARKER` (env:50, read by
  `get_live_site_url()`), and literals in `get_duplicate_site_lock_key()` (MU:313) and
  `is_staging_site()` (MU:334). A change to one is made in all three.
- The URL comparison is written twice: `normalise_site_url()` (env:109) and its copy
  `normalise_lock_url()` (MU:352), kept so the MU file loads without `environment.php`. The unit
  tests run both over the same URLs.
- The MU loader must not use anything from `pie/environment.php` at load.
  `set_duplicate_site_url_lock()` (MU:172) runs on every request, and a namespaced constant has
  no global fallback, so if `environment.php` were missing a reference to `LIVE_URL_MARKER` there
  would be a fatal on every request. With the literals, MU load itself doesn't need it. Its
  callers are the hooks in `pie/environment-label.php`, which that file adds only when
  `Pie\Environment\get_environment()` exists (env-label:34). With `environment.php` missing, the
  label and the confirmation screen are gone and nothing else changes. The other way round,
  `environment.php` calls `is_live_url_confirmed()` from the MU file, but only when
  `get_environment()` runs, never at include.

To test: fresh site (live, lock confirmed); an install from an older version (lock unconfirmed,
nothing written on upgrade); clone with search-and-replace (staging); `siteurl` change on the same
site; confirming the live site; a multisite on a `staging.tempurl.host` host.

### 5. Update watchdog

- `record_update_start` works out plugin or theme from the upgrader context, adds a watchlist
  entry and schedules `pie_update_watchdog_check` at `time() + 15 * MINUTE_IN_SECONDS` (wd:36-75).
  It returns the response it was given, so it never blocks the install.
- `record_update_complete` handles singular and plural keys, removes the entries and clears their
  events (wd:84-124).
- `check_stuck_update` removes the entry if it's still there and calls `send_stuck_alert`
  (wd:132-151). That sends an HTML `wp_mail` to `admin_email` (filterable), from
  `pie/templates/emails/stuck-update-alert.php` (wd:162-183).

Traps:

- It relies on WP-Cron: no alert if cron never runs.
- An update that takes more than 15 minutes raises a false alert.
- An upgrade that fails with an error doesn't: `upgrader_pre_install` fires inside
  `install_package` (class-wp-upgrader.php:556), and `run()` still fires
  `upgrader_process_complete` after a returned error (:988; bulk upgrades always, from
  class-plugin-upgrader.php:413). Failures before the install (download, unpack) never start the
  watchdog. The alert fires only when the request dies between the two: a fatal error, a timeout
  or an `exit`. That's what the watchdog is for.
- Core updates aren't tracked.
- The entry is deleted when the alert fires, yet the email asks the reader to delete it "so
  future alerts are not suppressed" (template:85).

To test: start and complete an update (no alert, no event left); start one and run the event by
hand (one alert, entry gone); bulk updates.

## Environments and flags

- `main` is released by `.github/workflows/release.yml`. A merged PR with a `release:*` label
  bumps the versions with `sed`, commits "Version Numbering" back to `main`, zips
  `plugins/pie-custom-functions/` (less `.zipignore`) and creates the GitHub release. Client sites
  pick it up through `update.json` on GitHub Pages.
- Flags: `PIE_CSP_HEADER`. `WP_DEBUG` and `WP_DEBUG_LOG` turn on redirect debug logging
  (redir:93, 331).
- Local copies: the symlinked checkout described in `PROJECT.md`, Local copies. Disable Emails and
  User Switching are active on them.

## Other areas

- **Plugin hiding** (`pie/utilities.php`, `pie/branda-config.php`): `pie_hide_plugin()` registers a
  plugin file and menu slugs to hide from non-PIE admins (util:24). Ultimate Branding (slugs
  `branding`, `edit.php?post_type=admin_panel_tip`) and Hummingbird (`wphb`) are hidden
  (branda-config:13-14). The plugin hides itself (MU:51) and the MU entry (main:311). Hiding is
  UI only: the plugins list, the menu, and a 403 for a matching `?page=`.
- **Redirections** (`pie/redirections.php`): rules come from the `redirect_rules` filter. Each has
  `pattern` and `destination` (required), `condition` (default `not_admin`), `status_code` (301,
  302, 303, 307 or 308; anything else becomes 302 and is logged) and `description`. Skipped in
  admin, AJAX, JSON and WP-CLI requests (redir:51). The first match wins.

## Known gotchas

- **Locally, edits under `pie/` aren't live.** The site runs the copy in `mu-plugins/`, made by
  the last deploy (whenever the stored `pie_custom_functions_version` is below the header), so
  edits in the checkout don't show until the next one. Don't symlink
  `mu-plugins/pie-custom-functions-mu.php` to the checkout: the loader includes `pie/` relative
  to `plugin_dir_path( __FILE__ )` (MU:42-49), which keeps the unresolved symlink path, so the
  site fatals under PHP-FPM. WP-CLI resolves the link, so `wp eval` still passes and hides it.
  To test a change, back up `mu-plugins/pie-custom-functions-mu.php` and `mu-plugins/pie/`, copy
  the checkout's over them, and restore the backup afterwards. Check with
  `ls -l wp-content/mu-plugins/`.
- **Redirect capture groups don't work.** The docblock advertises `$1` (redir:28), but the
  destination is used as it is (redir:298-302).
- **Off-site redirects become the home page.** `wp_validate_redirect( ..., home_url() )` rewrites
  any host not in `allowed_redirect_hosts`.
- Redirect matching ignores the query string and is case-sensitive. `not_admin` means "can't
  `manage_options`". The condition `switch` compares loosely, so `true` matches `'always'`
  (redir:231).
- `edit.php?post_type=admin_panel_tip` can never equal `$_GET['page']`, so that Branda screen is
  hidden from the menu but still reachable (util:81).
- `get_users()` runs on every request at MU load (MU:149).
- Namespaces mix `PIE\` and `Pie\`; PHP treats them the same.
- `Domain Path: /languages` is declared (main:12), but there's no `languages/` folder.
- The changelog says 1.6.0 removed the Pie Admin role, but the code says `@since 1.5.2` (MU:72).
- Logging is `error_log` only, prefixed `[PIE Custom Functions]`, `[PIE Redirections]` or
  `[PIE Environment]`.
