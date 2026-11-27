# Umucyo Bar – Brand Guidelines

**Status: Approved – 2026-11-27.** The palette and tokens are in
[DESIGN_SYSTEM.md](DESIGN_SYSTEM.md).

## 1. Positioning

Umucyo Bar BSSBMS is a business-management platform for hospitality: bars,
restaurants, hotels, lounges and groups with several outlets or organizations. It must
feel like a paid, trustworthy commercial product.
*Umucyo* (Kinyarwanda: "light") gives the identity its idea: clarity, warmth and
visibility into the business.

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

The existing brand is **violet plus a warm three-arc mark** (amber `#ffb347`, orange
`#ff9a3c`, coral `#f2706b`). Decision: **keep it**. It is already distinctive in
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

- The current mark is the SVG three-arc ring in `app/Views/partials/sidebar.php`,
  followed by the wordmark "Umucyo Bar".
- Extract the mark into one shared SVG asset (sidebar, login, favicon, PWA
  icons, print headers). Then define a full-colour, a monochrome (white on violet/dark)
  and a single-colour (ink) version.
- Clear space is at least the ring's stroke width × 2 on every side. The minimum size
  is 20 px for the mark and 96 px wide for mark + wordmark.
- Don't recolour the arcs, stretch the mark, add effects or put it on busy imagery.
- Organization branding (when approved): a tenant logo appears in the top bar or
  sidebar header next to "Powered by Umucyo Bar". It never replaces product UI colours
  that carry meaning.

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
The approved system replaces that look with the Umucyo identity above.
