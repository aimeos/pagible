---
name: fade
description: Dark, vintage barbershop design with charcoal and bone tones, brass accents, a barber pole stripe, condensed uppercase headlines and price menus with dotted leaders.
license: MIT
metadata:
  author: Aimeos
---

# Fade Theme Design System

## Direction

Use a dark, confident layout that feels like a barbershop after sunset: brick, leather, chrome and warm light, few and direct words. Put booking, the services with prices, the barbers and the address first, followed by what makes the shop special: fades, beard work, hot towel shaves and the house rules. Show real haircuts, hands with clippers, scissors and razors, the shop interior and the barbers as portraits; prefer moody, warm-lit photos with dark backgrounds and avoid bright studio shots, cartoonish illustrations, before and after collages of different people and brand logos.

## Foundations

- Use only the markup and classes supplied by `./theme/views/`.
- Use system fonts (condensed uppercase display headings, sans-serif body) and the existing `--pico-*` variables.
- Keep page content within a `1280px` maximum width.
- Use the charcoal (`#121110`) background, bone (`#E6DFD3`) for text, brass (`#C9A25E`/`#D2AD6A`) for links, filled buttons, prices, icons and italic accents in headings, and barber red (`#8E2B22`) only for badges and tags.
- Use the red, white and navy pole stripe only as a thin accent (header edge, above headings, image frames), small `0.25rem` corners, square buttons and hairline borders; labels are uppercase and letter-spaced.

## Components

- Hero: a dark full width `background` image in 16:9 with the subject in the right half; the theme darkens it with a gradient from the left, so keep the left 45% calm and dark (the home page adds the `zoom` animation), an eyebrow naming the shop and district, a short headline with an italic accent and two actions ("Book now" and "Services & prices"). Nest secondary pages (shaves, kids, careers) below a top-level page so the header keeps about six links next to "Book now".
- Figures and badges: cards in the `figures` layout for opening year, rating, team size and haircuts, and in the `badges` layout with brass line icons for walk-ins, hot towel finish, coffee, honest prices and the satisfaction promise.
- Signature services: a `pricing` element with three services, each with a photo, the starting price and what is included, the middle one highlighted with a badge.
- Price menu: `pricing` elements as price lists, one item per category, features as list items ending with a bold price and tags such as `bestseller` or `90 min` as inline code, followed by a table with durations.
- Styles: cards in four columns with photos of the haircuts the shop is known for.
- Team: cards in four columns with 4:5 portraits, the name as title and a bold first line with the role and speciality.
- Shaves, kids, gift cards and careers: `pricing` or `cards` elements with three items, one highlighted with a badge, and a timeline for the steps.
- Journal: `blog` pages below the journal page (status 2, hidden in navigation), each with an article, key figures, a vertical step timeline, questions and a call to action.
- Visit: a hero with the shop, a table with opening hours and walk-in times, cards for the shop areas, a map with directions and questions about parking, public transport, accessibility and dogs.
- Footer: shop, client and company links and a newsletter card; the layout adds the address, opening hours and notice from the shop config below it.
- Shop details: the `shop` config adds the BarberShop JSON-LD, the announcement top bar, the "Book now" button in the header, the footer address, hours and notice and the action bar for phones.

## Accessibility

- Preserve the skip link, semantic headings and visible `:focus-visible` outline.
- Maintain WCAG 2.2 AA contrast for text and controls; use brass text only on charcoal, never on red or light photo areas.
- Keep controls at least `2.5rem` high and the action bar clear of the page content.
- Mention step-free access, public transport, walk-in times and whether children and dogs are welcome.

## Content

Write directly, with a little swagger, briefly and to the client as "you". Name services, techniques, durations and prices, and say what is included. Don't call the shop "the best in town" without a fact behind it or use empty words like "premium grooming experience". State walk-in times and the cancellation policy clearly.
