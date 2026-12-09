# Umucyo Bar – Design System

**Status: Approved – 2026-11-27 (all decisions in §6 approved as proposed).**
Not yet implemented: no application CSS has been changed.
Companion documents: [BRAND_GUIDELINES](BRAND_GUIDELINES.md),
[COMPONENT_LIBRARY](COMPONENT_LIBRARY.md), [UX_STANDARDS](UX_STANDARDS.md),
[ACCESSIBILITY_STANDARDS](ACCESSIBILITY_STANDARDS.md), [SCREEN_INVENTORY](SCREEN_INVENTORY.md).

## 1. Current state (inspected 2026-11-27)

| Area | What exists | Issue |
|---|---|---|
| Main stylesheet | `public/assets/css/design.css` (789 lines). Tokens on `:root` (`--c-*`, `--r-*`, `--sh-*`, `--sp-*`), BEM classes plus a "legacy" mapping section | The file header says it was "adapted 1:1 from the 'Orders – Admin' design", so the look comes from an outside template, not a Umucyo identity |
| Other CSS | `login.css` (separate token set, dark violet), `reports.css`, `style.css` (older palette, Segoe UI; not linked by the layouts), `print.css` (empty) | Three visual languages |
| Fonts | App: Roboto (Google Fonts). Login: DM Sans + Manrope (Google Fonts). Legacy: Segoe UI | No single type system; external fonts don't load when the device has never been online |
| Base size | `body { font-size: 13px }` | Too small for POS/touch and for long reading |
| Colour | Primary `#7b5cf5`, logo amber/orange/coral, muted `#9a9aaf`; manifest `theme_color #7c3aed` | Primary is 4.48:1 on white (just under AA); muted text is 2.76:1 (fails); manifest and CSS don't match |
| Responsive | Breakpoints at 599/640/699/760/1023/1099/1199 px | Ad-hoc breakpoints |
| Motion | `--t: 0.2s ease`; reduced motion handled only in `login.css` | App ignores `prefers-reduced-motion` |
| Dark mode | None | – |
| Formatting | `rwf()` in `app/Helpers/app_helper.php` → `"1,500 RWF"`; dates built with `date()` in views | Formatting spread across views |

## 2. Principles

1. **Trust before decoration**: numbers, statuses and actions are clearer than any ornament.
2. **Operational speed**: the common path (a sale, a stock count) takes the fewest steps.
3. **One system**: every value comes from a token; every pattern comes from a component.
4. **Calm density**: business tables are dense but readable; whitespace groups related information.
5. **Honest data**: only real, verified values; no invented metrics.
6. **Works everywhere**: phone to 1920 px, light/dark, keyboard, touch, offline.

## 3. Tokens

Tokens are CSS custom properties on `:root`. New names use a `--ub-` prefix, so they
can live next to the existing `--c-*` tokens during the migration. The existing tokens
will be mapped to the new ones, then removed screen by screen.

### 3.1 Colour – primitives

| Token | Light value | Note |
|---|---|---|
| `--ub-violet-50` | `#f4f1ff` | tints, hover backgrounds |
| `--ub-violet-100` | `#e9e3ff` | selected rows |
| `--ub-violet-300` | `#b9a6fb` | borders on brand surfaces |
| `--ub-violet-500` | `#7b5cf5` | existing brand violet – large text, icons, illustrations |
| `--ub-violet-600` | `#6a4ae6` | primary actions, links (5.62:1 on white) |
| `--ub-violet-700` | `#5b3fd6` | hover/pressed (6.72:1) |
| `--ub-violet-900` | `#2a1d6b` | dark surfaces |
| `--ub-amber-400` | `#ffb347` | logo accent; never text on white |
| `--ub-orange-500` | `#ff9a3c` | logo accent |
| `--ub-coral-500` | `#f2706b` | logo accent, highlights |
| `--ub-ink-900` | `#1f1d2b` | primary text (16.5:1) |
| `--ub-ink-600` | `#6b6a80` | secondary text (5.25:1), replaces `#9a9aaf` for text |
| `--ub-ink-400` | `#9a9aaf` | placeholders, disabled icons only |
| `--ub-ink-200` | `#e5e3ee` | borders, dividers |
| `--ub-ink-100` | `#f1f0f7` | subtle fills |
| `--ub-ink-50` | `#f8f7fc` | page background |
| `--ub-white` | `#ffffff` | surfaces |

### 3.2 Colour – semantic (use these in components)

| Token | Light | Dark |
|---|---|---|
| `--ub-bg` | `--ub-ink-50` | `#0f0d17` |
| `--ub-surface` | `#ffffff` | `#15131f` |
| `--ub-surface-raised` | `#ffffff` | `#1d1a2a` |
| `--ub-border` | `--ub-ink-200` | `#2c2940` |
| `--ub-text` | `--ub-ink-900` | `#e7e5f0` |
| `--ub-text-muted` | `--ub-ink-600` | `#9d9bb0` |
| `--ub-text-muted-on-soft` | `#63617a` | `#9d9bb0` |
| `--ub-primary` | `--ub-violet-600` | `#a78bfa` |
| `--ub-primary-hover` | `--ub-violet-700` | `#c4b5fd` |
| `--ub-on-primary` | `#ffffff` | `#15131f` |
| `--ub-success` | `#15803d` | `#4ade80` |
| `--ub-warning` | `#b45309` | `#fbbf24` |
| `--ub-danger` | `#b91c1c` | `#f87171` |
| `--ub-info` | `#1d4ed8` | `#60a5fa` |
| `--ub-*-soft` | 10–12 % tint of each status for badge/alert backgrounds | 18 % on dark surface |

The ratios were measured on 2026-11-27. On white, success/warning/danger/info are each
≥ 5:1. In dark mode, each is ≥ 6.6:1 on `#15131f`. Re-measure whenever a value changes.

`--ub-text-muted-on-soft` (2026-12-09) exists because the base muted text reaches only
4.49:1 on `--ub-primary-soft` and 4.23:1 on `--ub-selected`; the -on-soft value is ≥ 4.8:1
on every soft tint in light mode and unchanged in dark mode (≥ 4.6:1).

### 3.3 Typography

- **Family: Inter (variable), self-hosted**, used across the app, login and print. It is self-hosted in
  `public/assets/fonts/` and cached by the service worker, so it also works offline.
  The fallback is `system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`.
- Numbers use `font-variant-numeric: tabular-nums` in tables, totals and POS.

| Token | Size / line-height | Use |
|---|---|---|
| `--ub-text-xs` | 12 / 16 | captions, table meta |
| `--ub-text-sm` | 13 / 18 | dense tables |
| `--ub-text-md` | 14 / 20 | default UI text (replaces 13 px body) |
| `--ub-text-lg` | 16 / 24 | inputs (avoids iOS zoom), POS item names |
| `--ub-text-xl` | 20 / 28 | section titles |
| `--ub-text-2xl` | 24 / 32 | page titles |
| `--ub-text-3xl` | 30 / 36 | stat values, POS total |
| `--ub-weight-regular/medium/semibold/bold` | 400 / 500 / 600 / 700 | |

### 3.4 Spacing, radius, borders, shadows

- Spacing (4-pt scale): `--ub-space-0` 0, `-1` 4, `-2` 8, `-3` 12, `-4` 16, `-5` 20,
  `-6` 24, `-8` 32, `-10` 40, `-12` 48, `-16` 64 px.
- Radius: `--ub-radius-sm` 4, `-md` 8, `-lg` 12, `-xl` 16, `-full` 9999 px (P-072, was 6/10/14/20).
- Borders: `--ub-border-width` 1 px, `--ub-border-strong` 2 px (selected / focus companions).
- Shadows (low, soft, slightly violet-tinted):
  `--ub-shadow-xs` `0 1px 2px rgb(31 29 43 / .06)`,
  `--ub-shadow-sm` `0 2px 6px -1px rgb(31 29 43 / .08)`,
  `--ub-shadow-md` `0 8px 20px -6px rgb(31 29 43 / .12)`,
  `--ub-shadow-lg` `0 24px 48px -12px rgb(42 29 107 / .22)` (modals, drawers).

### 3.5 Layout

| Token | Value |
|---|---|
| `--ub-sidebar-w` / `--ub-sidebar-w-collapsed` | 240 px / 72 px |
| `--ub-topbar-h` | 60 px |
| `--ub-content-max` | 1440 px (data screens), `--ub-content-narrow` 760 px (forms) |
| `--ub-gutter` | 16 px (< 768), 24 px (≥ 768), 32 px (≥ 1280) |
| `--ub-touch-min` | 44 px (POS: 56 px) |
| Breakpoints | `sm` 480, `md` 768, `lg` 1024, `xl` 1280, `2xl` 1440, `3xl` 1920 |

### 3.6 Z-index layers

`--ub-z-base` 0, `--ub-z-sticky` 100, `--ub-z-sidebar` 200, `--ub-z-dropdown` 300,
`--ub-z-drawer` 400, `--ub-z-modal` 500, `--ub-z-toast` 600, `--ub-z-tooltip` 700,
`--ub-z-offline-bar` 800.

### 3.7 Motion

`--ub-dur-fast` 120 ms (hover, press), `--ub-dur-base` 200 ms (menus, tabs),
`--ub-dur-slow` 280 ms (modals, drawers); `--ub-ease-out` `cubic-bezier(.2,.8,.2,1)`.
Under `@media (prefers-reduced-motion: reduce)`, durations drop to near 0 and only
opacity changes remain.

### 3.8 Focus

`--ub-focus-ring`: `0 0 0 2px var(--ub-surface), 0 0 0 4px var(--ub-primary)`, applied
on `:focus-visible` to every interactive element. It must never be removed without a
replacement.

## 4. Theming

- Light is the default. Dark mode is a complete token set, applied by
  `[data-theme="dark"]` or by `prefers-color-scheme: dark` when the user hasn't chosen.
  It is never a filter or an inversion.
- The user's choice is stored per user, server side once approved. `localStorage` is
  allowed only as a cache of that choice.
- Charts, badges, tables, modals, the offline bar and print styles are verified in
  both themes. Print is always light.

## 5. Implementation rules

1. Build tokens and base components before restyling any page.
2. No raw colour, size, shadow or z-index values in components; use tokens.
3. Legacy PHP: a new `tokens.css` and `components.css` are loaded before `design.css`,
   and legacy classes are remapped gradually. Laravel: Blade components (`<x-button>`,
   `<x-card>`, …) use the same classes.
4. One screen or module per change. Visual changes are never combined with database or
   business-logic changes.

## 6. Approved decisions (2026-11-27)

1. Violet stays the primary colour; `#6a4ae6` is the action/link shade and `#7b5cf5`
   is kept for large brand moments.
2. Type family: self-hosted Inter (variable), cached by the service worker.
3. Base UI size goes from 13 → 14 px; POS text is 16 px+.
4. App shell: a grouped, collapsible sidebar (240/72 px) plus a top bar.
5. Dark mode is in scope as a complete token theme (§3.2, §4); light remains the
   default.
6. The template-derived look of `design.css` is retired in favour of this system,
   screen by screen.

Changing any of these needs a new approval from the user.

### Refinements built in F0 (2026-12-08)

- **P-072:** shadcn/ui as a visual reference only: quieter neutral surfaces, thin borders,
  the smaller radii above, lighter shadows (`tokens.css` is the source of the exact values),
  medium-weight labels, pill tabs, outline badges.
- **P-073:** Linear, Stripe Dashboard, Shopify Admin, Square POS and Toast as product
  references; patterns in `/_ui/reference`.
- **Contrast tokens:** status text on its soft tint needs `--ub-success-text`,
  `--ub-warning-text`, `--ub-danger-text`, `--ub-info-text` (success and warning base
  colours reach only ~4.3:1 on their tint). Input borders use `--ub-border-input` (≥ 3:1).
  Both themes are checked by `platform/tests/Feature/Frontend/DesignTokensTest.php`.
- **New tokens:** `--ub-surface-sunken`, `--ub-border-input`, `--ub-text-placeholder`,
  `--ub-primary-soft`, `--ub-selected`, `--ub-*-soft`, `--ub-on-danger`, `--ub-overlay`,
  `--ub-sidebar-bg`, `--ub-font-mono`, control heights, modal/drawer/tooltip widths.
