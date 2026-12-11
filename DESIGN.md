---
version: alpha
name: "PIE Hosting Companion"
description: "The small amount of UI Hosting Companion adds to wp-admin and the admin bar, built within WordPress core's admin colours."
colors:
  primary: "#2271b1"
  on-primary: "#ffffff"
  primary-hover: "#135e96"
  surface: "#ffffff"
  on-surface: "#1d2327"
  on-surface-muted: "#50575e"
  background: "#f0f0f1"
  border: "#c3c4c7"
  success: "#00a32a"
  error: "#d63638"
  adminbar: "#1d2327"
  on-adminbar: "#f0f0f1"
  adminbar-submenu: "#2c3338"
  on-adminbar-submenu-muted: "#c3c4c7"
  adminbar-divider: "#50575e"
  adminbar-link: "#72aee6"
  adminbar-link-hover: "#9ec2e6"
  env-staging: "#f0c33c"
  env-development: "#c5a5f0"
  env-local: "#72aee6"
  on-env: "#1d2327"
typography:
  heading-page:
    fontFamily: "-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Oxygen-Sans, Ubuntu, Cantarell, Helvetica Neue, sans-serif"
    fontSize: 1.4375rem
    fontWeight: 400
    lineHeight: 1.3
  body-md:
    fontFamily: "-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Oxygen-Sans, Ubuntu, Cantarell, Helvetica Neue, sans-serif"
    fontSize: 0.875rem
    fontWeight: 400
    lineHeight: 1.5
  label-env:
    fontFamily: "-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Oxygen-Sans, Ubuntu, Cantarell, Helvetica Neue, sans-serif"
    fontSize: 0.875rem
    fontWeight: 700
    lineHeight: 1.5
    letterSpacing: 0.04em
rounded:
  sm: 3px
  full: 9999px
spacing:
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
components:
  env-label-staging:
    backgroundColor: "{colors.env-staging}"
    textColor: "{colors.on-env}"
    typography: "{typography.label-env}"
    rounded: "{rounded.sm}"
    padding: 0 10px
  env-label-development:
    backgroundColor: "{colors.env-development}"
    textColor: "{colors.on-env}"
    typography: "{typography.label-env}"
    rounded: "{rounded.sm}"
    padding: 0 10px
  env-label-local:
    backgroundColor: "{colors.env-local}"
    textColor: "{colors.on-env}"
    typography: "{typography.label-env}"
    rounded: "{rounded.sm}"
    padding: 0 10px
  env-dropdown:
    backgroundColor: "{colors.adminbar-submenu}"
    textColor: "{colors.on-adminbar}"
    typography: "{typography.body-md}"
    padding: 12px 0
  env-dropdown-link:
    backgroundColor: "{colors.adminbar-submenu}"
    textColor: "{colors.adminbar-link}"
    typography: "{typography.body-md}"
  env-dropdown-link-hover:
    backgroundColor: "{colors.adminbar-submenu}"
    textColor: "{colors.adminbar-link-hover}"
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.on-primary}"
    typography: "{typography.body-md}"
    rounded: "{rounded.sm}"
    padding: 0 14px
  button-primary-hover:
    backgroundColor: "{colors.primary-hover}"
    textColor: "{colors.on-primary}"
---

# PIE Hosting Companion

## Overview

Hosting Companion is a hosting plugin, not a theme: its UI is a few additions to wp-admin and the
admin bar. It should look like part of WordPress, so every colour and size here comes from core's
admin styles, except the environment label, which is meant to stand out.

## Colors

The admin bar tokens (`adminbar`, `on-adminbar`, `adminbar-submenu`, `adminbar-link`) and the
admin screen tokens (`primary`, `surface`, `on-surface`, `background`, `border`, `success`) are
core's. `env-staging` (amber), `env-development` (purple) and `env-local` (blue) mark a
non-production site; all three carry `on-env` text, never white. The environment is always
written out as well (STAGING, DEVELOPMENT, LOCAL), so colour is never the only signal.

## Typography

Core's system font stack. `body-md` (0.875rem) is the smallest size used, including in the admin
bar, where core itself uses 13px. `label-env` is the environment label. `heading-page` is a
wp-admin screen title, as core's `h1`.

## Layout

Admin bar items are 32px tall on desktop and 46px below 782px, as core's. Dropdowns are 340px
wide, capped at the viewport width. Admin screens follow core's `.wrap`.

## Elevation & Depth

The admin bar dropdown uses core's submenu shadow, `0 3px 5px rgba(0,0,0,0.2)`. Nothing else is
raised.

## Shapes

`rounded.sm` (3px) for the environment label and buttons, as core's buttons.

## Components

- `env-label-staging` / `env-label-local`: the pill in the admin bar. The clickable area is the
  full height of the bar; the pill sits inside it.
- `env-dropdown`: its submenu; `env-dropdown-link` and its hover for the link in it.
- `button-primary`: core's primary button.

## Do's and Don'ts

- Do keep text contrast at 4.5:1 or more, or 3:1 for large text.
- Do keep a visible focus indicator at 3:1 or more on every control.
- Do build admin bar items with core's admin bar node API, so they get core's hover, focus and
  keyboard behaviour.
- Don't recolour core's own admin bar items or other plugins' items.
- Don't use text smaller than 0.875rem.
