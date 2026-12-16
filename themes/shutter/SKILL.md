---
name: shutter
description: Gallery style portfolio design for photographers with a full screen crossfading showcase, filterable portfolio series, featured photos with EXIF data, masonry, justified and filmstrip galleries with a lightbox and photography business structured data.
license: MIT
metadata:
  author: Aimeos
---

# Shutter Theme Design System

## Direction

Use a calm, gallery-like layout where the photos carry the page and everything else steps back: white walls, black type, one red accent like the recording light of a camera. Lead with the strongest images, then the series, the story behind one photo, the services and the booking. Use only real, high-resolution photos in natural light with a consistent grade per series; prefer wide landscapes for the showcase, 4:5 portraits for series covers and a mix of formats in galleries. Avoid stock photos of cameras on desks, heavy filters, watermarks, collages and text on photos.

## Foundations

- Use only the markup and classes supplied by `./theme/views/` and the theme's own `showcase`, `series`, `frame` and `gallery` elements.
- Use system fonts (tight sans-serif display headings, sans-serif body, monospace for captions and camera data) and the existing `--pico-*` variables.
- Keep page content within a `1320px` maximum width and journal posts in a narrow reading column; the showcase is full bleed.
- Use gallery white (`#F5F4F1`), graphite (`#2B2A28`) for text, black (`#141414`) for headings and solid buttons and darkroom red (`#B3261E`) sparingly for links, the booking dot and active states. The footer, showcase and calls to action use darkroom black (`#0C0C0C`).
- Use hairlines instead of shadows, nearly sharp `0.125rem` corners, outlined uppercase buttons and the red dot with a hairline only above section headings.

## Components

- Showcase: the home page starts with a `shutter::showcase` element holding four to eight landscape photos in 16:9 with a calm lower left area, a subtitle with the specialty and city, a short headline with an italic accent and two buttons (portfolio and booking). Write file descriptions, they are shown as captions. Use it once per page, before all other elements.
- Series: on the home page, a `shutter::series` in the `editorial` layout with four series linking to their pages; on the portfolio page, the `grid` layout with the filter and eight to twelve items across categories like Portrait, Wedding, Landscape, City and Fashion.
- Series pages: child pages of the portfolio with a hero (`background` photo or three `files` as framed prints), one or two `shutter::frame` elements telling the story of a key photo with camera, lens, settings, location and year, and a `shutter::gallery`; end with the booking call to action.
- Gallery: use `masonry` for mixed formats, `justified` for eight or more photos in rows and `filmstrip` for a sequence like a contact sheet.
- About: hero with three framed prints, an `image-text` element, figures cards, a vertical timeline of the career, gear cards and questions.
- Services: `pricing` with three packages (the most booked one highlighted), a horizontal workflow timeline, a table of extras and questions about prices.
- Journal: `blog` pages below the journal page (status 2, hidden in navigation), each with an article and cover photo, a featured photo with EXIF data, text with practical advice and a gallery.
- Contact: a `contact` form with the id `booking` asking for the type of shoot, date and place and plans.
- Footer: series, studio and legal links and a prints card; the layout adds the photographer portrait, availability, contact links and social profiles from the studio config below it.
- Studio details: the `studio` config adds the ProfessionalService JSON-LD, the "Book a shoot" button in the header and the footer studio block.

## Accessibility

- Preserve the skip link, semantic headings, visible `:focus-visible` outline, the pause button of the showcase, the filter buttons with `aria-pressed` and the keyboard controls of the gallery lightbox.
- Maintain WCAG 2.2 AA contrast for text and controls; choose showcase and hero photos that stay dark enough behind white text in the lower part.
- Add descriptions to every photo; they are the alt texts and captions.
- Keep controls at least `2.5rem` high.

## Content

Write in the first person, calmly and concretely, and address the reader as "you". Name places, seasons, camera settings, prices and what happens on the day. Don't use phrases like "capturing memories that last forever", "passionate about photography" or "stunning" without a concrete detail behind them, and only show photos you are allowed to publish.
