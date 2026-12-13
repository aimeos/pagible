---
name: drive
description: Modern car dealer and showroom design with graphite, off-white and signal orange colors, tight sans-serif headlines, full bleed car photos on dark tiles, sharp cards, uppercase labels and a vehicle inventory with specs, prices, monthly rates and availability.
license: MIT
metadata:
  author: Aimeos
---

# Drive Theme

## Direction

Drive looks like a well lit, modern showroom: the cars are the hero, shown large on dark tiles, with clean data next to them. It should feel premium and precise, and answer three questions fast: which cars are in stock and what they cost, how to book a test drive or call, and when the showroom is open.

## Sources of truth

- Use `schema.json` for theme tokens, page types, the `drive::dealer` config and the `drive::vehicle` and `drive::vehicles` elements.
- Use `public/cms.css` for tokens, topbar, header, typography, orange headline lines, buttons, footer and the mobile action bar.
- Use `src/Actions/Vehicles.php`, `views/vehicles.blade.php` and `views/vehicle-item.blade.php` with `public/vehicles.css` for the inventory, `views/vehicle.blade.php` with `public/vehicle.css` for the vehicle detail pages and `views/hero.blade.php` with `public/hero.css` for the background and split hero.
- Reuse the generic Pagible content views and only restyle them with the per-element CSS files.

## Visual language

- Background: off-white `#F4F4F1`, every second section on light grey.
- Accents: signal orange `#FF4D1A` for buttons, badges, active links and short lines, always with ink text on orange. Use the darker `#C2360A` (`--pico-primary`) for orange text on light backgrounds. Ink `#0B0D10` for headlines, the header, footer, call to action, timeline markers and the highlighted pricing item.
- Shapes: small radii (`--pico-border-radius: 0.5rem`), 1px borders instead of shadows, sharp chips and pills only for badges and status labels.
- Photos: wide car photos (16:10 or 4:3) with `object-fit: cover`; cards with photos become dark tiles with a gradient and white text.
- Display typography: tight sans (`--pico-font-family-display`, weight 650, negative letter spacing) with `em` accents; labels, buttons and eyebrows in small letterspaced uppercase.
- Ornaments: a short orange line above section headlines and subtitles, an arrow on the first button.
- Header, footer, call to action and hero stay ink in both color modes.
- Dark mode is a night showroom: near black background, light grey text and brighter orange.

## Components

- Header: announcement bar, logo, phone link, uppercase menu with an orange underline for the active page and an orange "Book a test drive" button from the `booking` config.
- Hero: a `background` image fills the hero edge to edge with a dark gradient and the text at the bottom start; without background, a split hero with the photo bleeding to the screen edge.
- Vehicle pages: hidden pages of type `vehicle` below the inventory page, each with one `drive::vehicle` element: photo slideshow next to a sticky summary (status, make, model, price, key facts, enquiry and call buttons), then description, equipment, technical data and an enquiry form.
- Vehicles: `drive::vehicles` lists the vehicle pages below its parent page with optional brand, vehicle type, fuel, maximum price and sort filters and pagination; cards with 16:10 photos, badge or status pill, name, trim, spec chips (year, mileage, fuel, transmission, power), price with struck previous price and monthly rate; sold cars are greyed out. `feature` makes the first car a 2×2 tile, `list` puts the photo next to the details.
- Cards: dark photo tiles or numbered text cards. Figures: large tabular numbers with a top rule. Image-text: photo with an orange corner. Pricing: bordered cards, highlight in ink with an orange top edge and badge. Testimonials: bordered cards with an orange quote mark. Timeline: numbered square markers.
- Footer: address, brands, opening hours and notice from the dealer config; on phones a sticky call and test drive bar.

## Implementation rules

- Keep all drive-specific PHP, Blade, CSS, translations, tests and schema entries in `themes/drive`.
- Use the `--pico-*` variables for colors; literal colors only for the always-ink header, footer, hero, call to action, table header, timeline markers and highlighted pricing item.
- Vehicles without brand or numeric price must not be listed, also not in the structured data.
- Filter and sort values are only accepted if they are offered in the form; options only list values used by the vehicles.
- Translate all frontend and admin strings.
- Do not use `@php` or `@endphp` in Blade templates.
- Keep hover motion behind `prefers-reduced-motion: no-preference`.
- Preserve the skip link, semantic headings, visible focus outlines and WCAG 2.2 AA contrast; never put white text on orange.

## Content

Write like an experienced car salesperson who respects the buyer: concrete and honest. Name models, trims, model years, mileage, power, prices, monthly rates, warranty terms and opening hours. Avoid generic slogans about passion and freedom.
