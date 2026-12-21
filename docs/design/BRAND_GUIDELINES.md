# ServeGrid – Brand Guidelines

**Status: Approved – 2026-11-27; name and logo changed to ServeGrid by D-142 (2026-12-21).** The palette and tokens are in
[DESIGN_SYSTEM.md](DESIGN_SYSTEM.md).

## 1. Positioning

**ServeGrid** is a hospitality management platform for bars, restaurants, cafés, lounges, hotels and groups. It must feel like
a paid, trustworthy commercial product.

| | Exact text | Where |
|---|---|---|
| Name | ServeGrid (one word, capital S and G) | sign-in, navigation, console, e-mails, page titles, installed app |
| Tagline | Run Your Hospitality Business Smarter. | landing page headline, under the sign-in card; nowhere inside the work screens |
| Endorsement | A CodeBridge Academy Product | under the logo at sign-in, in the landing footer, on our own invoices |

**The software is not the bar.** A bar's name comes from its own record. It stands in the top bar and leads on receipts,
statements, purchase invoices, report prints and exports; there the software is at most the small line "Printed with ServeGrid".

## 2. Personality

| We are | We are not |
|---|---|
| Clear and confident | Loud or flashy |
| Warm and hospitable | Cold or bureaucratic |
| Precise with money and stock | Vague or approximate |
| Calm under pressure (busy service) | Busy, cluttered, animated |
| Modern and professional | Template-like or "AI-dashboard" generic |

Voice: short, plain sentences. Address the user directly ("Close the cash session").
Use business words the staff already use: tab, round, crate, cash session, debt.
Never blame the user in error messages.

## 3. Colour

The brand is **violet plus a warm accent** (amber `#ffb347`, orange
`#ff9a3c`, coral `#f2706b`). Decision: **keep it**, also for ServeGrid. It is already distinctive in
the app, the login page and the PWA manifest, and replacing it would break the
recognition users already have.

- **Violet** carries actions and navigation: `--ub-violet-600 #6a4ae6` for buttons and
  links, `--ub-violet-500 #7b5cf5` for large brand moments.
- **Warm accents** (the "light") are for highlights, the logo, illustrations and
  positive emphasis. They are never used for body text on white and never used as
  status colours.
- **Neutrals** are slightly violet-tinted inks (`#1f1d2b` → `#f8f7fc`).
- **Status colours** (success/warning/danger/info) are reserved for meaning, never for
  decoration.
- Proportion guide: about 75 % neutrals, 15 % violet, under 5 % warm accent, and status
  colours only where needed.
- Fix: the manifest `theme_color` (`#7c3aed`) and `<meta name="theme-color">` should
  match the approved primary.

## 4. Logo

- The mark is an **S made of two pieces of a grid around one round table**: the floor of the business, and the table being
  served. Violet pieces, one orange table.
- One source: `platform/resources/views/components/ui/logo.blade.php` (`<x-ui.logo>`): colour, `variant="mono"` (white),
  `variant="ink"` (one colour), `:mark-only`, `:endorsed`. The violet follows the theme.
- Files for other uses: `platform/public/brand/`. `node tests/Browser/brand-assets.mjs` writes them, the app icons and the favicon.
- Clear space: a quarter of the mark on every side. Smallest: 16 px for the mark, 96 px wide with the word.
- Don't recolour it, stretch it, add effects or put it on busy pictures.
- The logo is never used as a bar's logo. A bar uploads its own at Administration, Organization (D-143); it is printed on
  that bar's documents only.
- The three-arc ring with "Umucyo Bar" was the logo until D-142 and stays in the old app.

## 5. Iconography

- The current set is inline SVG symbols in `app/Views/partials/icons.php`: outline,
  1.8 px stroke, round caps.
- Standard: one outline family, 24 px grid, drawn at 16/20/24 px, stroke 1.75–2 px,
  `currentColor`.
- Every module gets its own icon. Today Dashboard and Floor share `home`, Users shares
  `customers`, and Backup shares `sliders`, which hurts scanning.
- Icons support labels; icon-only buttons need an accessible name and a tooltip.

## 6. Typography

One family across the app, the login page and print (see DESIGN_SYSTEM §3.3). Use
sentence case for titles and buttons. Use tabular figures for all money and quantities.

## 7. Imagery and motion

- Imagery is optional. If used, it shows real hospitality photography or simple
  illustrations in brand colours, with no stock clichés.
- The login background video (`public/assets/video/bg_vd.mp4`, about 2.8 MB) should
  be reviewed. It must never load on slow or offline connections or when
  reduced motion is on.
- Motion is subtle and functional (see UX_STANDARDS §6).

## 8. Originality

Don't copy another product's layout, illustrations, icons or colour scheme. The
current `design.css` says it was adapted 1:1 from an outside "Orders – Admin" design.
The approved system replaces that look with the identity above.
