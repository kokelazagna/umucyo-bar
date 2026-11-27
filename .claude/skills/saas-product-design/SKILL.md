---
name: saas-product-design
description: Apply Umucyo Bar's mandatory premium SaaS design standard – brand, typography, colours, design tokens, Blade components, app shell, dashboard, POS, inventory, reports, administration, responsive layouts, light/dark themes, motion, accessibility and UX states – with visual review in a real browser. Use when designing, redesigning, styling or reviewing any screen, layout, CSS, Blade/PHP view, component or front-end JavaScript, when editing docs/design/*, or when asked whether a screen is premium, consistent or ready.
---

# Premium SaaS product design

## Purpose

Make Umucyo Bar look and behave like a distinctive, coherent, trustworthy commercial B2B
SaaS product for hospitality, never like a school project, a generic admin template,
unrelated pages, an unfinished internal tool or an auto-generated AI dashboard.

## When to use

- Any UI work: new screens, redesigns, Blade components, CSS/tokens, front-end JS.
- Design reviews and acceptance of a redesigned screen.
- Updating `docs/design/*`.

## Workflow

1. **Read the design docs**: `docs/design/DESIGN_SYSTEM.md`, `BRAND_GUIDELINES.md`,
   `COMPONENT_LIBRARY.md`, `UX_STANDARDS.md`, `ACCESSIBILITY_STANDARDS.md`,
   `SCREEN_INVENTORY.md`. The direction is **approved (2026-11-27)**: violet primary
   (`#6a4ae6` actions, `#7b5cf5` brand), warm logo accents, self-hosted Inter, 14 px base
   (POS 16 px+), a grouped collapsible sidebar plus top bar, a full dark theme with
   light as the default, and the template-derived look retired.
2. **Inspect** the current view(s), `public/assets/css/design.css`, the JS, the roles
   that can see the screen, the data shown and its offline behaviour.
3. **Map** every element to a token or component. Anything missing is proposed in
   `docs/design/` first. No one-off values.
4. **Design all states**: loading, populated, empty, no results, validation errors,
   permission denied, network failure, offline, sync pending, sync failed, success,
   destructive confirmation and expired session (`UX_STANDARDS.md` §7).
5. **Implement** with tokens and shared partials (Blade components after the migration),
   with semantic HTML and no business logic in views.
6. **Responsive**: lay out deliberately at 320/375/390/768/1024/1280/1440/1920 px. POS is
   optimized for tablet/touch.
7. **Themes and motion**: verify both themes. Respect `prefers-color-scheme`, the user's
   choice and `prefers-reduced-motion`. Animate only opacity/transform, briefly.
8. **Visual review in a real browser** (mandatory): use the built-in browser for
   screenshots at the representative widths and in both themes, plus a keyboard/focus
   walkthrough and the key states.
9. **Update** `SCREEN_INVENTORY.md` (status, gates) and the design docs if tokens or
   components changed.

## Project-specific requirements

- **Dashboard**: sales and operational performance, stock alerts, cash-session status,
  debt and expense summaries, recent activity and meaningful charts. Prioritized, not a
  wall of cards. Role-appropriate.
- **POS** (highest priority): fast search, touch-friendly tiles, a clear current order,
  easy quantity changes, clear totals and payment methods, safe checkout with
  duplicate-submit prevention, and visible offline/sync status.
- **Inventory**: clear stock tables, base-unit clarity, conversion factors, stock
  movements, low-stock indicators, useful filters.
- **Reports**: accurate figures from report services only, clear date filters, readable
  charts (no 3D, honest scales), professional tables, reliable Excel/CSV and print
  layouts.
- **Administration**: organization settings, users and roles, permissions, audit history,
  and clear account/business information.
- Navigation shows only what the role may access, and the server still enforces it.
- Performance: no heavy UI frameworks, no layout shift. Self-hosted fonts/icons that
  offline mode needs are added to the `sw.js` cache with a `VERSION` bump.

## Safety restrictions

- Presentation only. Never change business rules, SQL, calculations, tenant scoping or
  sync behaviour in a design change. Data needs go through `business-logic` and owner
  approval.
- Never invent metrics, billing, subscriptions or other commercial features.
- Don't mix a redesign with a database or Laravel functional port in one change.
- New brand or major visual decisions (palette, type, logo, shell, POS layout) need
  owner approval.
- Don't copy another product's design.

## Verification – quality gates (each pass/fail/not checked, with evidence)

1. It looks like a professional commercial SaaS application.
2. Clear visual hierarchy.
3. Consistent with the design system.
4. Works on desktop, tablet and mobile (all eight widths).
5. All interaction and UX states designed.
6. The workflow is understandable without guessing.
7. Respects permissions.
8. Accessible (WCAG 2.2 AA target).
9. Existing business functionality preserved (tests re-run).
10. Good performance.
11. Works with the offline requirements where relevant.
12. Visually reviewed in a real browser, with screenshots.

Attractive colours, shadows or rounded cards alone never make a screen premium.

## Deliverables

- A short design rationale, the files changed, and the tokens/components used or added.
- Screenshots at the representative widths and in both themes, plus the states covered.
- The quality-gate table with evidence, tests re-run with real output, and open questions
  for the owner.
