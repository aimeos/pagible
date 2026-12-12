---
name: bloom
description: Romantic florist and flower shop design with cream, blush, rose and forest green colors, old style serif headlines with italic accents, large product photos, arched and petal shaped images, rounded cards and seasonal product offers with sale prices and stamp badges.
license: MIT
metadata:
  author: Aimeos
---

# Bloom Theme

## Direction

Bloom looks like the window of a well kept neighbourhood flower shop: fresh bouquets in large photos, soft blush paper and deep green leaves. It should feel romantic but sell clearly, and answer three questions fast: what is in season and what it costs, how to order or call, and when the shop is open.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `bloom::florist` config and the `bloom::offers` element.
- Use `public/cms.css` for tokens, topbar, header, typography, sprig ornament, buttons, footer and the mobile action bar.
- Use `views/offers.blade.php` with `public/offers.css` for product offers and `views/hero.blade.php` with `public/hero.css` for the split and background hero.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: cream `#FBF7F2`, every second section on a light blush tint.
- Accents: rose `#A63D52` for actions, prices, badges and italic accents, blush `#F2C9C4` for petals, labels and the call to action, forest `#1F3B2D` for headlines, the topbar, footer and highlighted pricing. Never use blush as text color on cream.
- Shapes: rounded corners (`--pico-border-radius: 1rem`), pill buttons and badges, arched image tops and blush petal shapes behind photos. No hard lines or frames.
- Photos: large and tall (4:5) with `object-fit: cover`; flowers are the hero of every section.
- Display typography: old style serif (`--pico-font-family-display`, weight 400) with italic rose `em` accents; eyebrows in small letterspaced uppercase rose text.
- Ornaments: a small flower sprig above section headlines, petal shaped list markers.
- Footer and topbar stay forest green and the call to action stays blush in both color modes.
- Dark mode is a night garden: deep green background, warm cream text and soft pink accents.

## Components

- Header: forest announcement bar, peony logo, phone link, menu pills and a rose "Order flowers" pill from the `order` config.
- Hero: full height split with text left and an arched photo right that stands on the bottom edge of the hero, backed by a blush offset arch; two or three images become a collage with a round inset over the lower left and a petal inset at the top right instead of a slideshow; arched image above the text on mobile. A `background` image fills the full width and height of the hero (optionally zooming) with the text on a cream card at the start side, shaped like a petal with two large opposite corners; on mobile the card stays in front of the photo.
- Offers: `bloom::offers` tiles with 4:5 photos, a round rotated stamp badge, rose offer price with struck regular price, unit and end date; the `feature` layout makes the first product a 2×2 tile.
- Cards: shadow cards with tall photos. Image-text: arched photo with a blush petal. Pricing: soft cards, highlight in forest with a blush badge. Testimonials: white rounded cards with a rose serif quote mark.
- Footer: address, opening hours and notice from the florist config; on phones a sticky call and order bar.

## Implementation rules

- Keep all bloom-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/bloom`.
- Use the `--pico-*` variables for colors; literal colors only for the always-forest topbar and footer, the blush call to action and the highlighted pricing item.
- Expired offers and items without name or numeric price must not render, also not in the structured data.
- Translate all frontend and admin strings.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast.

## Content

Write like a florist who loves the craft: warm, concrete and seasonal. Name flowers, stem counts, growers, prices, delivery times and order deadlines. Avoid generic slogans about beauty and emotions.
