---
name: feast
description: Elegant wedding and event catering design with ivory, champagne and antique gold colors, classic Didone serif headlines with italic accents, fine double lines and frames, alternating beige sections, a full width hero photo, menu cards and dietary markers.
license: MIT
metadata:
  author: Aimeos
---

# Feast Theme

## Direction

Feast looks like a printed menu card at a fine summer wedding: ivory linen, antique gold hairlines and champagne accents. It should feel elegant, calm and trustworthy, and answer three questions fast: what we serve, for which occasions and how to request a proposal.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `feast::caterer` config and the `feast::menu` element.
- Use `public/cms.css` for tokens, the header double rule, typography, ornaments and buttons.
- Use `views/menu.blade.php` with `public/menu.css` for the course menu card.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: ivory `#FBF8F2`, every second section on plain beige between 1px rules.
- Accents: antique gold `#8A6A30` for actions, links, lines and italic accents, champagne `#D9C49F` only for the bead of the headline ornament and hover states, espresso `#2F2620` for headlines. Never use champagne as text color on ivory.
- Lines: only 1px borders, no rounded corners (`--pico-border-radius: 0`), also for buttons and badges. Inner frames use `outline` with a negative `outline-offset`, rings use `3px double` borders.
- Display typography: Didone serif (`--pico-font-family-display`, Didot/Bodoni with Georgia fallback, weight 400) with italic gold `em` accents; labels in small, widely letterspaced uppercase (weight 600, 0.14–0.2em).
- Ornaments: two hairlines with a small champagne bead below section headlines, short 1px rules before eyebrows and as list markers.
- Buttons: rectangular gold buttons with 1px borders turning champagne on hover.
- Footer stays espresso with a gold double rule and the call to action stays a framed ivory card on champagne gold in both color modes.
- Dark mode is candlelit: deep espresso background, warm ivory text and soft gold lines.

## Components

- Header: logo with a fine-line serving cloche crowned by two thyme sprigs, letterspaced uppercase menu with a hairline underline on hover, outlined last menu item, double rule below.
- Hero: photo across the full width with an ivory text card framed by an inner hairline and a letterspaced eyebrow after a short rule; on mobile the card overlaps the photo.
- Menus: `feast::menu` cards with a double frame, course names between hairlines and outlined diet badges; pricing items as bordered cards, the highlighted one in espresso with a gold inner frame and a gold badge on its top edge.
- Events: timeline with numbers in double rings joined by hairlines, contact form as a bordered card.
- Figures: numbers in double rings. Testimonials: bordered cards with a serif quote mark. Images in image-text elements get an offset hairline frame.

## Implementation rules

- Keep all feast-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/feast`.
- Use the `--pico-*` variables for colors; literal colors only for the always-espresso footer, the call to action and the highlighted pricing item.
- Translate all frontend and admin strings; the diet abbreviations V, VG and GF stay unchanged in every language so they match the legend.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast.

## Content

Write like an attentive event manager: warm, precise and calm. Name dishes, producers, guest numbers, prices per guest and what is included. Avoid generic luxury slogans.
