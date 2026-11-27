# Umucyo Bar – Accessibility Standards

**Status: Approved – 2026-11-27.** Target: **WCAG 2.2 level AA** wherever
practical, for staff using phones, tablets and desktops in bright, dim and busy
environments.

## 1. Requirements

| Area | Rule |
|---|---|
| Semantics | One `<h1>` per page; headings in order; landmarks `header`, `nav` (labelled), `main`, `footer`; tables use `<th scope>` and `<caption>`; lists for lists |
| Keyboard | Everything works with the keyboard; logical tab order; no keyboard traps except intentional modal focus traps; Esc closes overlays; skip link "Skip to content" |
| Focus | Visible `:focus-visible` ring (`--ub-focus-ring`), ≥ 3:1 against neighbours; focus is never hidden behind sticky bars (WCAG 2.4.11) |
| Contrast | Text ≥ 4.5:1 (large text ≥ 3:1); UI components and focus ≥ 3:1. The current `#9a9aaf` muted text (2.76:1) and `#7b5cf5` primary text (4.48:1) do **not** pass and must be replaced by the approved DESIGN_SYSTEM tokens (`--ub-ink-600`, `--ub-violet-600`) |
| Colour | Status is never shown by colour alone: badges carry text, charts carry labels/patterns, and form errors carry an icon + text |
| Labels | Every input has a visible `<label>`; icon-only buttons have `aria-label`; placeholders never replace labels |
| Errors | Error text linked with `aria-describedby`, `aria-invalid="true"`; an error summary for long forms; messages say how to fix the problem |
| Live updates | Toasts and sync status announced through `aria-live="polite"`; critical errors through `role="alert"`; the POS total change is announced politely |
| Targets | ≥ 24×24 px minimum (WCAG 2.5.8); standard 44 px; POS 56 px |
| Motion | `prefers-reduced-motion` respected; no flashing content |
| Zoom / reflow | Usable at 200 % zoom and at 320 px width without loss of content (WCAG 1.4.10) |
| Time limits | The session timeout (`APP_SESSION_LIFETIME=1800`) warns before expiry where possible and keeps unsynced work |
| Language | `<html lang>` matches the UI language; when translations are added, `lang` changes with them |
| Dragging | Any drag interaction (e.g. table layout) has a click/keyboard alternative (WCAG 2.5.7) |
| Authentication | No cognitive tests at login; paste is allowed in password fields (WCAG 3.3.8) |

## 2. Component checklist

- Modal: `role="dialog"`, `aria-modal="true"`, labelled by its title, focus trapped,
  focus returned to the trigger.
- Tabs: `role="tablist"/"tab"/"tabpanel"` and arrow-key navigation.
- Dropdown menu: `aria-haspopup`, `aria-expanded`, arrow keys, Esc.
- Combobox (customer/product search): the ARIA combobox pattern, or a native
  `<datalist>` when that is enough.
- Table sort: `aria-sort` on the sorted header; the sort button is inside the `<th>`.
- Sidebar: current page `aria-current="page"` (already present); the collapse button
  has `aria-expanded`.
- POS quantity stepper: buttons labelled "Decrease quantity of Primus" etc.

## 3. Testing

1. Automated: run axe-core (through Playwright in `tests/browser/`, once approved) on
   every redesigned screen in both themes.
2. Keyboard-only walkthrough of the main flows: log in, POS sale, purchase confirm,
   cash session close, debt payment.
3. Screen-reader smoke test (NVDA on Windows, VoiceOver on iOS/macOS) for POS and forms.
4. Zoom to 200 % and a 320 px width check.
5. Record results in the screen's row in [SCREEN_INVENTORY.md](SCREEN_INVENTORY.md):
   pass, fail with notes, or not tested. An untested check is never reported as passed.
