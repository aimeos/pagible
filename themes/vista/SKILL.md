---
name: vista
description: Dark gallery design for holiday and travel photos with full screen trip covers, photo rows in their natural shapes, a full screen lightbox with slideshow and swipe and trip overviews that fill themselves.
license: MIT
metadata:
  author: Aimeos
---

# Vista Theme Design System

## Direction

Use a dark, quiet layout where the holiday photos carry the page and everything else steps back: night black walls, ivory serif headlines and one warm amber accent like the last light of the day. Every trip is one page that starts with its best photo full screen, followed by the photos of the trip. Use only real, high-resolution photos; prefer wide, calm photos with a darker lower part for covers and keep the original formats in photo rows. Avoid collages, heavy filters, watermarks, text on photos and stock photos.

## Foundations

- Use only the markup and classes supplied by `./theme/views/` and the theme's own `cover`, `photos` and `trips` elements.
- Use system fonts (italic serif display headings, sans-serif body) and the existing `--pico-*` variables; only the base colors (text, muted, background, contrast, primary) are set in the theme settings, define other tokens in `cms.css` from them with `var()`/`color-mix()`. The theme is dark only.
- Keep page content within a `1320px` maximum width; covers are full bleed and full height.
- Use night black (`#0B0C0E`), warm light grey (`#D6D2CA`) for text, ivory (`#F4F1EA`) for headings and amber (`#E9A55C`) sparingly for links, emphasized words in headlines and active states.
- Use pill shaped buttons, soft `0.375rem` corners and the golden line only above section headings.

## Components

- Home page: a `vista::cover` with the name of the album, a `vista::trips` overview of the trip pages and optionally a `vista::photos` element in the `squares` layout with favourite photos.
- Navigation: there's no header or menu, visitors navigate by the trip overview on the home page and the breadcrumb (starting with Home). There's no footer section, only a copyright line.
- Trip pages: subpages of the home page, each starting with a `vista::cover` (one wide photo, a short headline with an italic accent, place, the first day of the trip as `YYYY-MM-DD` (shown as month and year) and one or two sentences; without headline the page title is shown) followed by one or more `vista::photos` elements, e.g. one per place or day.
- Photos: use `rows` for most trips, `squares` for many similar photos and `large` for two to four outstanding photos with longer captions. Short videos can be mixed with the photos; set a cover image in their file details so they look good in squares and the trip overview.
- Trip overview: lists the subpages of the page it's placed on, keep the default `-date` order (latest trips first) or use `_lft` for the page tree order; the cover photo, place and date come from the trip cover of each page.

## Accessibility

- Preserve the skip link, semantic headings, visible `:focus-visible` outlines, the scroll arrow of the cover and the keyboard controls of the lightbox (arrow keys, space, escape).
- Maintain WCAG 2.2 AA contrast; choose cover photos that stay dark enough behind white text in the lower part.
- Add descriptions to every photo; they are the alt texts and captions.
- Keep controls at least `2.5rem` high.

## Content

Write personally and concretely for family and friends: name places, seasons, distances and small moments of the trip. Keep headlines short and captions to one sentence. Don't use phrases like "breathtaking views", "unforgettable memories" or "paradise on earth" without a concrete detail behind them.
