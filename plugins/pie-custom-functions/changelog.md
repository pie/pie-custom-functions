# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]
- Add: "Confirm live site" under Tools, for a PIE admin on a production site whose live URL is unconfirmed. The screen's address and the admin bar link are unchanged

## [1.8.0] 2026-12-22 
- Add: staging, development and local detection, with a STAGING / DEVELOPMENT / LOCAL label in the admin bar and a PIE-admin-only "This is the live site" confirmation
- Add: `pcf_siteurl_confirmed`. A new install's live URL is confirmed when it is saved; a live URL saved by an older version stays unconfirmed, and doesn't make the site staging in the label, until a PIE admin confirms it on the "This is the live site" screen. Nothing is written on upgrade
- Update: staging detection (`is_staging_site()`, used by CF7 and multisite domain mapping) compares the live URL and the site URL without the scheme, the host's case or a trailing slash, so a site moved from http to https no longer counts as staging. The first live URL is saved from the `siteurl` option
- Release step: after release, a PIE admin confirms the live URL on each existing install, from a read-only audit of sites with no `pcf_siteurl_confirmed`. The staging protections that follow (blocking emails, noindex, test-mode payments, pausing WooCommerce) ship only after this is done

## [1.7.0] 2026-06-30 

## [1.6.0] 2026-06-23 
- Update: Redirection module usage example
- Remove Pie Admin role and update permission options

## [1.5.1] 2026-06-15 
- Fix: atomic MU plugin deployment to prevent partial updates and site outage on failed auto-update

## [1.5.0] 2026-06-15 
- Add shared functions file 
- Update hide plugins and include hummingbird plugin for non-Pie users
- Add Security Headers functionality

## [1.4.0] 2026-01-29 
- Refactoring & adding Redirection module

## [1.3.3] 2024-09-09 
- Fix: multisite staging issue with new is staging check

## [1.3.2] 2024-09-09 
- Fix: multisite staging issue with new is staging check

## [1.3.1] 2024-09-04 
- Improved branding and Readme
- Feature: updated function for checking if on staging site
- Added: filter for staging to avoid contact form 7 spam
  
## [1.3.0] 2024-01-25 

## [1.2.2] 2023-12-07 

## [1.2.1] 2023-12-07 

## [1.2.0] 2023-12-07 

## [1.1.0] 2023-12-07 

- Fixed automated updates & release creation

## [1.0.1] 2023-12-06

- Fixed typo causing fatal error in plugin.php
- Updated workflow to build better artifact
  
## [1.0.0] 2023-12-06

- Check for get_plugin_data WP Function, if not available add to plugin.

## [0.0.1]

- First commit
