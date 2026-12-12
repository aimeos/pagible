---
name: feast
description: Elegant event catering design for weddings, corporate events and private dinners with ivory, olive and brass colors, serif headlines, arched photo frames, hairline ornaments, printed menu cards and dietary markers.
license: MIT
metadata:
  author: Aimeos
---

# Feast Theme

## Direction

Feast looks like printed wedding stationery on a beautifully set table. It should feel calm, generous and trustworthy, and answer three questions fast: what we serve, for which occasions and how to request a proposal.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `feast::caterer` config and the `feast::menu` element.
- Use `public/cms.css` for tokens, the header, typography, ornaments and buttons.
- Use `views/menu.blade.php` with `public/menu.css` for the course menu card.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: ivory `#FAF6EE`, alternating sections on a linen tone.
- Accents: olive `#4E5B36` for actions, brass `#8A6220` for ornaments, eyebrow labels, frames and highlights.
- Frames: 1px hairlines plus an inset outline (`outline-offset` negative) instead of shadows.
- Photos: arched tops (`border-radius: 999rem 999rem …`), offset brass outlines on hero and image-text pictures.
- Ornaments: a brass diamond between two hairlines below section headlines, middle dots between list items.
- Display typography: light serif with italic `em` accents using `--pico-font-family-display`.
- Labels and navigation: small uppercase sans-serif with wide letter spacing.
- Footer and call to action stay deep forest green with brass details in both color modes.
- Dark mode is a candlelit dining room: near-black background, warm ivory text, lighter olive and brass.

## Components

- Header: double rule, italic serif brand, olive last menu item as call to action, brass phone link.
- Hero: eyebrow subtitle with hairline, arched photo with offset outline.
- Menus: `feast::menu` cards with course names between hairlines, round diet badges and a legend; pricing items as framed menu cards with a centered badge.
- Events: timeline with roman numerals in fine rings, contact form as a framed card.
- Testimonials: centered italic serif quotes with outlined round avatars.

## Implementation rules

- Keep all feast-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/feast`.
- Use the `--pico-*` variables for colors; literal colors only for the always-dark footer and call to action and for form borders.
- Translate all frontend and admin strings; the diet abbreviations V, VG and GF stay unchanged in every language so they match the legend.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast.

## Content

Write like an attentive event manager: warm, precise and calm. Name dishes, producers, guest numbers, prices per guest and what is included. Avoid generic luxury slogans.
