---
name: axis
description: Calm architecture studio design in the Swiss style with warm paper, charcoal and ink, a Corten accent, large light headlines, hairline rules, mono annotation labels, sharp corners and a project portfolio with fact sheets, typology filters and a drawing-list index.
license: MIT
metadata:
  author: Aimeos
---

# Axis Theme

## Direction

Axis looks like a printed studio monograph: the buildings are the hero, shown large and quiet, framed by white space, thin rules and small annotations like on a construction drawing. It should feel precise, confident and unhurried, and answer three questions fast: what the studio has built, how it works and what it costs, and how to start a project.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `axis::studio` config and the `axis::project` and `axis::projects` elements.
- Use `public/cms.css` for tokens, header, typography, section rules, buttons and footer.
- Use `src/Actions/Projects.php`, `views/projects.blade.php` and `views/project-item.blade.php` with `public/projects.css` for the portfolio, `views/project.blade.php` with `public/project.css` for the project detail pages and `views/hero.blade.php` with `public/hero.css` for the plate and background hero.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: warm paper `#F3F1EC`, charcoal text `#2E2C29`, ink `#161616` for headlines, rules, the call to action, the project enquiry, the highlighted pricing plan and the footer.
- Accent: Corten `#B4492A` (`--pico-primary-background`) for the primary button, badges, dashes and hover edges; use the darker `#A13F1D` (`--pico-primary`) for text on paper. Use the accent sparingly, one touch per section.
- Shapes: no radii (`--pico-border-radius: 0`), 1px hairline rules instead of shadows and boxes, a full-width rule above every section headline.
- Photos: architecture photos with `object-fit: cover`, 16:9 plates and 4:5 portraits, captions in small mono text below the photo, never text on top of photos except in the background hero.
- Display typography: large, light Helvetica-style headlines (`--pico-font-family-display`) with `em` accents in Corten; labels, kickers, numbers, table heads and captions in small uppercase letterspaced monospace.
- Ornaments: running numbers (01, 02, …), Corten dashes in lists and an arrow on hover; no gradients, icons or illustrations.
- The footer, call to action, project enquiry and highlighted pricing plan stay ink in both color modes.
- Dark mode is a charcoal drawing board: near black background, light stone text and a warmer, brighter Corten.

## Components

- Header: sticky paper bar with a hairline rule, logo, quiet menu and an outlined "Start a project" button from the `enquiry` config.
- Hero: without background, a large headline with an intro column and the photo as full-width plate below; a `background` image fills the hero edge to edge, darkened towards the headline.
- Project pages: hidden pages of type `project` below the projects page, each with one `axis::project` element: typology and year as kicker, name, lead, plate photo with award, sticky fact sheet (location, year, typology, floor area, client, status and further facts) next to the description, alternating full and paired photos with captions, team and photography credits and an enquiry button.
- Projects: `axis::projects` lists the project pages below its parent page with an optional typology filter row with counts and pagination. `grid` shows three columns with ruled captions, `feature` the first project across the full width and the others in two columns, `index` numbered drawing-list rows (no., name, location, typology, year) with a floating photo preview on hover.
- Cards: photo cards with ruled captions or numbered text columns with a hairline above the text. Figures: large light numbers. Image-text: plain photo, mono caption numbers and ruled list rows with Corten dashes. Pricing: ruled columns, the highlighted plan on ink. Testimonials: large light quotes below a hairline. Timeline: outlined square markers on a hairline track. Call to action: ink panel with a large light headline.
- Footer: studio address, phone, email and office hours with mono column labels, the notice and copyright years since the founding year.

## Implementation rules

- Keep all axis-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/axis`.
- Use the `--pico-*` variables for colors; literal colors only for the always-ink panels (footer, call to action, project enquiry, highlighted pricing plan), award badges on photos and the background hero overlay.
- Projects without name must not be listed, also not in the structured data; projects without numeric year are listed last and get no year.
- The typology filter only accepts the offered values; unknown values show all projects, and options only list typologies used by the projects.
- Translate all frontend and admin strings.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast; Corten text only in the darker `--pico-primary` shade on paper.

## Content

Write like an experienced architect talking to a client: calm, concrete and free of jargon. Name places, materials, construction methods, floor areas, years, work stages, fees and timelines. Let the photos carry the emotion and avoid generic slogans about visions, dreams and spaces that inspire.
