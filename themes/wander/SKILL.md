---
name: wander
description: Editorial travel blog design with warm paper tones, terracotta and ocean teal accents, cinematic full screen cover videos, trip fact tickets, photo and video galleries with a lightbox and travel story structured data.
license: MIT
metadata:
  author: Aimeos
---

# Wander Theme Design System

## Direction

Use a warm, personal layout that feels like a well-kept travel journal: paper, ink, sun-faded colours and big, honest photos. Put the stories first, then the destinations, the people behind the blog and the newsletter. Show real places in natural light: landscapes, streets, food, boats and trains, and the travellers from behind or small in the frame; prefer wide, atmospheric shots with depth and avoid stock photos of posed tourists, heavy filters, collages, maps with pins as decoration and brand logos.

## Foundations

- Use only the markup and classes supplied by `./theme/views/` and the theme's own `cover`, `trip` and `gallery` elements.
- Use system fonts (serif display headings, sans-serif body) and the existing `--pico-*` variables.
- Keep page content within a `1320px` maximum width and stories in a narrow reading column.
- Use the paper (`#F7F3EC`) background, ink (`#2E3638`) for text, terracotta (`#B04A26`) for links, filled buttons and italic accents in headings, and ocean teal (`#1F5F66`) for the trip ticket and secondary accents. The footer and calls to action use deep sea (`#0F1E22`).
- Use the dotted route with the pin only above section headings, `0.375rem` corners and soft shadows; labels are uppercase and letter-spaced.

## Components

- Cover video: the home page starts with a `wander::cover` element holding a 10 to 30 second muted landscape video (aerial coast, slow pan) in 16:9 with a calm lower half, a still image from the same place for reduced motion, a subtitle naming the authors, a short headline with an italic accent and two buttons (journal and destinations). Use it once per page, before all other elements.
- Hero: on secondary pages, a split hero with up to three `files` shown as a tilted polaroid stack with their descriptions as italic captions, or a `background` photo in 16:9 for a cinematic hero with the text at the bottom.
- Intro: an `image-text` element with a photo of the authors and a short, personal paragraph.
- Stories: `blog` pages below the journal page (status 2, hidden in navigation), each with an article and cover photo, a `wander::trip` ticket with destination, country, duration, best time, budget, transport and three to four tips, a `wander::gallery` with photos and short videos, a vertical timeline with the route by days and questions; end with the newsletter call to action.
- Gallery: use `masonry` for photos of mixed proportions and `mosaic` for five or more items with strong highlights; mix in short videos with a poster image taken from the video and write file descriptions as captions.
- Destinations: cards in three columns per region, each with a photo, the country and one sentence linking to the story.
- Figures: cards in the `figures` layout for countries, continents, kilometres and readers.
- Testimonials: short reader quotes with the trip they followed as role.
- Footer: story, explore and legal links and a newsletter card; the layout adds the author portrait, bio and social profiles from the blog config below it.
- Blog details: the `blog` config adds the Person JSON-LD, the "Newsletter" button in the header and the footer author block.

## Accessibility

- Preserve the skip link, semantic headings, visible `:focus-visible` outline, the pause button of the cover video and the keyboard controls of the gallery lightbox.
- Maintain WCAG 2.2 AA contrast for text and controls; choose cover videos and hero photos that stay dark enough behind white text.
- Always add a still image to cover videos and descriptions to every photo and video.
- Keep controls at least `2.5rem` high.

## Content

Write personally and warmly, in the first person plural, and address the reader as "you". Be concrete: name places, days, prices, transport and the season, and admit what didn't work. Don't use travel clichés like "hidden gem", "breathtaking" or "wanderlust" without a fact behind them, and don't promise experiences you can't back with your own trip.
