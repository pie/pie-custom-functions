# What to call for what

The functions that already exist. Use these before writing anything new (P6).
Drafted by `/ada:onboard`; *(unverified)* marks entries nobody has checked yet. There are no
classes: everything is a namespaced function. Paths are relative to `plugins/pie-custom-functions/`.

## PIE admins (`Pie\CustomFunctionsMUPlugin`, `pie-custom-functions-mu.php`, `pie/pie-admin-access.php`)

| Function | Returns / does |
|---|---|
| `is_pie_admin( int $user_id = 0 ): bool` | Whether the user (default: current) is a PIE admin: `@pie.co.de` email or `pie_admin_override` meta, filtered by `pie_hosting_companion_is_pie_admin`. **Use this for every PIE-only check.** |
| `is_pie_admin_email( string $email ): bool` | Whether the email ends in `@pie.co.de` |
| `grant_pie_admin_caps( array $allcaps, array $_caps, array $_args, \WP_User $user ): array` | `user_has_cap` callback |
| `migrate_remove_pie_admin_role(): void` | One-off migration on `init` |
| `is_staging_site(): bool` | Whether this site is a clone of the one it was first loaded on: the live URL differs from `siteurl` under `normalise_lock_url()`. Not gated by `pcf_siteurl_confirmed`: the same answer whether the lock is confirmed or not |
| `set_duplicate_site_url_lock(): void` | When `pcf_siteurl` is missing (a new install), adds it from the `siteurl` option and adds `pcf_siteurl_confirmed` = `'1'`. When it is there, writes nothing, so an older version's lock stays unconfirmed |
| `reset_duplicate_site_url_lock(): void` | Re-baseline: saves the `siteurl` option, with the marker, as the live URL, and sets `pcf_siteurl_confirmed`. **The only way to overwrite `pcf_siteurl`.** Called by the "This is the live site" confirmation |
| `is_live_url_confirmed(): bool` | Whether `pcf_siteurl_confirmed` is `'1'`: the lock was added by this version or confirmed by a PIE admin. **Read `pcf_siteurl_confirmed` only through this.** `Pie\Environment\get_environment()` uses it; `is_staging_site()` doesn't |
| `normalise_lock_url( string $url ): string` | A URL without its scheme, the host's case or a trailing slash, for `is_staging_site()`. The MU copy of `Pie\Environment\normalise_site_url()` (S100) |
| `get_duplicate_site_lock_key( string $url = '' ): string` | The URL with the marker `_[pcf_site_url]_` inserted at its midpoint; `''` means `get_site_url()`, which takes the request's scheme. The marker is a literal here, the same value as `Pie\Environment\LIVE_URL_MARKER`, so the MU loader doesn't need `pie/environment.php` to load |
| `staging_setup(): void`, `update_domain_mapping(): void` | Multisite staging domain rewrite |
| `render_pie_admin_override_field( \WP_User $user ): void`, `save_pie_admin_override_field( int $user_id ): void` | The profile checkbox |

## Environment (`Pie\Environment`, `pie/environment.php`, `pie/environment-label.php`)

| Function | Returns / does |
|---|---|
| `get_environment(): string` | `production`, `staging`, `development` or `local` (the `ENVIRONMENT_*` constants), detected once per request and filtered by `pie_hosting_companion_environment`. **Use this, or `is_non_production()`, to ask which environment this is.** |
| `is_non_production(): bool` | Whether the site runs as anything but production. **What a protection checks before it acts.** |
| `get_environment_reason(): array` | `reason` (`url`, `env_type`, `host`, or `''`; the `REASON_*` constants) and `detail` (the live URL, the `WP_ENVIRONMENT_TYPE` value, or `.local` / `.test` / `localhost`). Both `''` when the filter changes the detected environment |
| `get_environment_protections(): array` | The protections listed in the label and on the confirmation screen. Add a line with the `pie_hosting_companion_environment_protections` filter |
| `get_live_site_url(): string` | The live URL from `pcf_siteurl`, marker removed; `''` when unset. **Read `pcf_siteurl` only through this**, except in the owning MU file: `is_staging_site()` and `set_duplicate_site_url_lock()` read it directly, so the MU file doesn't need `pie/environment.php` (S100) |
| `resolve_environment( string $site_url, string $live_url, ?string $env_type, bool $live_url_confirmed ): array` | Pure: the detection order, no WordPress calls. The URL check decides only when `$live_url_confirmed` |
| `normalise_site_url( string $url ): string`, `is_live_url( string $site_url, string $live_url ): bool` | The URL comparison: no scheme, host case or trailing slash; port and path count |
| `get_environment_once_live(): array` | `environment` (filtered), `reason` and `detail` the site would have once its URL is saved as the live URL, as `filter_resolved_environment()` gives them. The confirmation screen uses it to say whether the site will still be staging or local |
| `filter_environment( array $resolved ): string` | Applies `pie_hosting_companion_environment` to a resolved array, falling back to the detected value (and logging) on an unknown one. Used by `get_environment()` and `filter_resolved_environment()` |
| `filter_resolved_environment( array $resolved ): array` | The resolved array with the environment filtered; `reason` and `detail` `''` when the filter changed it, so no "because" phrase is shown. Used by `get_environment_reason()` and `get_environment_once_live()` |
| `get_explicit_environment_type(): ?string` | `WP_ENVIRONMENT_TYPE` when set as a constant or environment variable, else `null`. The environment variable counts only when `getenv()` exists, as in core |
| `can_confirm_live(): bool` | `is_pie_admin()` and `manage_options`: who may confirm the live site (S102) |
| `has_live_site_to_confirm(): bool` | The site isn't production, or its lock is unconfirmed: when the confirmation screen and handler accept a confirmation. Not for the Tools menu decision |
| `should_list_confirm_live_page(): bool` | `can_confirm_live()`, the site is production (`! is_non_production()`) and its lock is unconfirmed: when the confirmation screen is listed under Tools as "Confirm live site" |
| `get_environment_reason_text( array $reason ): string` | The "Detected because …" phrase, plain text |

## Hiding plugins (`Pie\Utilities`, `pie/utilities.php`)

| Function | Use it for |
|---|---|
| `pie_hide_plugin( string $plugin_file, array $menu_slugs = array() ): void` | Hide a plugin and its admin menus from non-PIE admins. **The way to hide anything new.** |
| `pie_filter_hidden_plugins( array $plugins ): array` | `all_plugins` callback |
| `pie_register_hidden_plugins_filter(): void`, `pie_remove_hidden_plugin_menu_pages(): void`, `pie_block_hidden_plugin_pages(): void` | Hook callbacks |

## Security headers (`Pie\SecurityHeaders`, `pie/security-headers.php`)

| Function | Returns / does |
|---|---|
| `get_csp_header(): string` | The CSP value: the constant, else the option, CR/LF stripped. **Read the policy only through this.** |
| `add_csp_to_wp_headers( array $headers ): array`, `send_csp_header(): void` | Send it |
| `sanitize_csp_option( mixed $value ): string` | Settings sanitiser |
| `register_csp_settings(): void`, `register_settings_page(): void`, `render_settings_page(): void` | The settings page |

## Redirections (`PIE\Redirections`, `pie/redirections.php`)

Add rules with the `PIE\Redirections\filters\redirect_rules` filter, never by editing the file
(README).

| Function | Returns / does |
|---|---|
| `handle_redirects(): void` | `parse_request` callback |
| `get_request_path(): string` | The request path without the home subdirectory or a trailing slash |
| `path_matches_pattern( string $path, string $pattern ): bool` | Regex match, with a validity probe |
| `should_redirect_user( array $rule ): bool` | Evaluates `condition` |
| `perform_redirect( array $rule, string $request_path ): void` | Validates and redirects, then exits |
| `log_redirect( string $from_path, string $to_url, array $rule ): void`, `debug_redirect_attempts( string $path, array $rules ): void` | Debug logging |

## Update watchdog (`PIE\UpdateWatchdog`, `pie/update-watchdog.php`)

| Function | Returns / does |
|---|---|
| `record_update_start( bool\|\WP_Error $response, array $upgrade_context ): bool\|\WP_Error` | Starts watching; returns `$response` unchanged |
| `record_update_complete( \WP_Upgrader $_upgrader, array $upgrade_context ): void` | Stops watching |
| `check_stuck_update( string $key ): void` | Cron callback |
| `send_stuck_alert( array $stuck ): void` | The email |
| `resolve_plugin_name( string $plugin_file ): string`, `resolve_theme_name( string $theme_slug ): string` | Display names |

## Deploy (`PIE\CustomFunctions`, `pie-custom-functions.php`)

| Function | Returns / does |
|---|---|
| `pie_custom_functions_init( bool $is_activation = false ): void` | Deploys the MU files |
| `pie_custom_functions_copy_directory_atomic( string $source, string $destination ): bool` | Atomic folder swap. **Use for any folder deployed into `mu-plugins`.** |
| `pie_custom_functions_copy_directory_recursive( string $source, string $destination ): bool` | Plain recursive copy |
| `pie_custom_functions_delete_directory_recursive( string $path ): bool` | Recursive delete |
| `update_check(): void` | Redeploys when the version changes |
| `pie_custom_functions_load_composer(): void` | Autoloader and update checker |
| `hide_pie_custom_functions_mu_plugin_from_plugins_list( array $plugins ): array` | `all_plugins` callback |

## Logging

`error_log()` with a `[PIE Custom Functions]`, `[PIE Redirections]` or `[PIE Environment]` prefix. Sources are listed
in `STANDARDS.md`.

## Never

- Check for PIE staff with your own email test: call `is_pie_admin()`.
- Read `pie_csp_header` directly: call `get_csp_header()`, which respects the constant.
- Call anything in `PIE\CustomFunctions` (the normal plugin) from `pie/`: on a client site, `pie/`
  runs from `mu-plugins` and the normal plugin may not be loaded yet (S100).
- `update_option( 'pie_custom_functions_version', ... )` anywhere but after a successful deploy.
- Write to `pcf_siteurl` or `pcf_siteurl_confirmed` other than through
  `set_duplicate_site_url_lock()` (first load) or `reset_duplicate_site_url_lock()` (re-baseline).
  Read `pcf_siteurl` through `get_live_site_url()` and `pcf_siteurl_confirmed` through
  `is_live_url_confirmed()`. The owning MU file's own reads are the exceptions:
  `set_duplicate_site_url_lock()` (whether the lock exists) and `is_staging_site()` read
  `pcf_siteurl` directly, because `get_live_site_url()` is in `pie/environment.php` (S100). Never write `pcf_siteurl_confirmed` on upgrade: an existing lock is
  confirmed by a PIE admin.
