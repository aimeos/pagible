---
name: burrow
description: Warm pet boarding, dog hotel and doggy day care design with oat, spruce and honey colors, rounded heavy headlines with honey highlights, pebble shaped photos on honey blobs, paw print accents, rounded cards and suite tiles with facts, features and nightly prices.
license: MIT
metadata:
  author: Aimeos
---

# Burrow Theme

## Direction

Burrow looks like a premium, family run pet hotel: happy animals in sunny photos, soft rounded shapes and calm, trustworthy colors. It should feel warm and caring but professional, and answer three questions fast: where will my pet sleep and what does it cost, how do I book or call, and when can I drop off and pick up.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `burrow::boarding` config and the `burrow::suites` element.
- Use `public/cms.css` for tokens, topbar, header, typography, paw trail ornament, buttons, footer and the mobile action bar.
- Use `views/suites.blade.php` with `public/suites.css` for rooms and suites and `views/hero.blade.php` with `public/hero.css` for the split and background hero.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: oat `#FAF6EF`, every second section on a light mint tint.
- Accents: spruce `#1F6B63` for actions, links and prices, honey `#F4B942` for blobs, badges, paw prints, highlighter accents and the call to action, petrol `#17323A` for headlines, the topbar and footer. Never use honey as text color on oat.
- Shapes: generous rounded corners (`--pico-border-radius: 1.5rem`), pill buttons with a 2px border, pebble shaped photos on rotated honey blobs. No hard lines or frames.
- Photos: happy, well lit dogs and cats with `object-fit: cover`; square in hero and image-text, 4:3 in cards and suites.
- Display typography: rounded system font (`--pico-font-family-display`, weight 800, slight negative letter spacing) with a honey highlighter behind `em` accents instead of italics; no italics anywhere.
- Ornaments: a trail of three paw prints above section headlines, honey bullets and checkmark feature lists.
- Footer and topbar stay petrol and the call to action stays honey in both color modes.
- Dark mode is a calm night: deep teal background, warm oat text and mint accents.

## Components

- Header: petrol announcement bar, paw logo, phone link, menu pills and a "Book a stay" pill from the `booking` config.
- Hero: full height split with text left and a pebble shaped square photo right on a rotated honey blob; two or three images become a rounded collage; photo above the text on mobile. A `background` image fills the hero (optionally zooming) with the text on a rounded oat card.
- Suites: `burrow::suites` cards with 4:3 photos, honey badge, facts chips for space and suitable pets, checkmark features and a dashed footer with "from" price, unit and booking button.
- Cards: rounded cards with 4:3 photos, honey blobs on cards without images. Image-text: square pebble photo on a honey blob. Pricing: soft cards, highlight in spruce. Testimonials: rounded cards with a honey quote mark. Timeline: numbers on honey circles joined by dotted stems.
- Footer: address with pet cam link, drop-off and pick-up times, opening hours and notice from the boarding config; on phones a sticky call and booking bar.

## Implementation rules

- Keep all burrow-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/burrow`.
- Use the `--pico-*` variables for colors; literal colors only for the always-petrol topbar and footer and the honey call to action.
- Suites without a name must not render and non-numeric prices must be hidden, also in the structured data.
- Translate all frontend and admin strings.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast.

## Content

Write like carers who know every guest by name: warm, concrete and reassuring. Name room sizes, group sizes, walk times, vaccination rules, prices per night and drop-off times. Avoid cute baby talk and generic promises about love and care.
