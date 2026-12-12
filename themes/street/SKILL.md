---
name: street
description: Street-food design for food trucks and live catering with awning stripes, condensed poster headlines, ink outlines, hard offset shadows, sticker badges, chalkboard menus and a truck stop schedule.
license: MIT
metadata:
  author: Aimeos
---

# Street Theme

## Direction

Street looks like a hand-painted food truck and a festival poster. It should make visitors hungry and answer three questions fast: what is on the menu, where is the truck today and how to book it for an event.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `street::truck` config and the `street::stops` element.
- Use `public/cms.css` for tokens, the awning header, typography and buttons.
- Use `views/stops.blade.php` with `public/stops.css` for the truck schedule.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: kraft cream `#FFF6E6`, alternating sections on a darker kraft tone with a zig-zag edge.
- Ink: espresso `#1C1410` for text, outlines and hard offset shadows (`--pico-contrast-border`, `--pico-card-box-shadow`).
- Accents: chili red `#C8281A` for actions and highlights, mustard `#FFB81C` only as a background behind ink text.
- Display typography: condensed, uppercase, heavy weight using `--pico-font-family-display`.
- Body typography: rounded sans-serif using `--pico-font-family-sans-serif`.
- Cards, photos and stickers may tilt by one or two degrees; keep text blocks straight.
- Footer and chalkboard tables stay dark in both color modes.
- Dark mode is a night market: near-black background, warm cream text, brighter red and mustard.

## Components

- Header: awning stripes and scallops, uppercase menu, red last menu item as call to action, mustard phone button.
- Hero: mustard panel with halftone dots, tape-label subtitle and a framed, tilted photo.
- Menu: pricing items as tickets with round price stickers, tables as chalkboards.
- Stops: ticket per stop with a dark day block, sticker badges for today and cancelled, mustard opening hours chip.
- Catering: timeline as a dashed road with sticker markers, contact form as an order slip.

## Implementation rules

- Keep all street-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/street`.
- Use the `--pico-*` variables for colors; literal colors only for the always-dark footer and chalkboard.
- Translate all frontend and admin strings.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast.

## Content

Write like the crew at the hatch: short, concrete and friendly. Name dishes, ingredients, places, times and prices. Avoid generic catering slogans.
