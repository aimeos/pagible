# Wander Theme

Editorial travel blog design with warm paper tones, terracotta and ocean teal accents, cinematic full screen cover videos, trip fact tickets, photo and video galleries with a lightbox and travel story structured data for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-wander
php artisan vendor:publish --tag=cms-theme
```

Select *Wander* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Travel journal on warm paper with a sticky header and a "Newsletter" button, full screen cover videos, split heroes with a tilted polaroid stack held by tape, cinematic photo heroes, a dotted route with a map pin above section headings, boarding pass style trip facts, masonry and mosaic galleries, postcard testimonials, a dashed route timeline and a deep sea footer with the author portrait, bio and social profiles
- **Colors**: Paper (#F7F3EC), ink (#2E3638), terracotta (#B04A26) and ocean teal (#1F5F66); the dark mode uses night sea (#11181A) with coral (#E8875F) and lagoon (#7CC4C2)
- **Typography**: Serif display headings (Iowan Old Style, Palatino, Georgia) with italic terracotta accents, system sans-serif body and letter-spaced uppercase labels
- **Borders**: `0.375rem` corners, soft shadows, dashed photo frames and ticket notches
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Landing, destinations, about and newsletter pages |
| `docs` | Documentation with sidebar navigation |
| `blog` | Travel stories listed by the blog element, in a narrow reading column |

## Content Elements

| Element | Description |
|---------|-------------|
| Cover video | Full screen muted video loop with subtitle, headline, text and up to two buttons on top. Visitors can pause it, and the optional still image replaces it for visitors who prefer reduced motion |
| Trip facts | Ticket card with destination, country, duration, best time, budget, transport and travel tips, rendered as `TouristTrip` JSON-LD |
| Gallery | Photos and videos as masonry or mosaic grid; each item opens in a full screen lightbox with captions from the file descriptions, arrow key navigation and video playback |

The bundled hero, video, article, blog, cards, timeline, testimonial, image-text and call to action elements are restyled to match.

## Blog Details

The **Blog** settings in the page config add a `Person` JSON-LD to every page below the configured page and fill the footer:

| Field | Description |
|-------|-------------|
| Author | Name of the person or team writing the blog |
| Photo | Round portrait shown in the footer |
| Bio | One or two sentences about the author |
| Newsletter link | Newsletter sign-up page, shown as "Newsletter" button in the header |
| Social profiles | Links to Instagram, YouTube and other profiles, used as `sameAs` in the JSON-LD |

## External Videos

Videos are best uploaded to the CMS. If video files are served from another host, add it to the `media-src` directive of the CSP in `config/cms/theme.php`, otherwise browsers block them. The default configuration allows `https://assets.mixkit.co`, which the demo uses.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2E3638` | Body text color |
| `--pico-background-color` | `#F7F3EC` | Page background |
| `--pico-contrast` | `#16262B` | Headings and outline buttons |
| `--pico-primary` | `#B04A26` | Primary accent (terracotta) |
| `--pico-secondary` | `#1F5F66` | Secondary accent (ocean teal) |
| `--pico-border-radius` | `0.375rem` | Base border radius |
| `--pico-font-family-display` | `'Iowan Old Style', 'Palatino Linotype', …, Georgia, serif` | Headline font stack |

The dark mode colors are configured separately. Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=wander
```

Without `--tenant`, the demo is created for the `wander` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme, element and blog configuration schema
├── database/seeders/    WanderDemo seeder
├── lang/                Frontend translations
├── src/
│   └── WanderServiceProvider.php
├── public/              CSS, JS and admin translations published to public/vendor/cms/wander/
│   ├── cms.css          Base styles, header and footer
│   ├── cover.js         Pause button of the cover video
│   ├── gallery.js       Gallery lightbox
│   ├── i18n/            Admin translations of the elements and config fields
│   └── *.css            Content element and layout styles
└── views/
    ├── cover.blade.php
    ├── gallery.blade.php
    ├── hero.blade.php
    ├── trip.blade.php
    └── layouts/
        └── main.blade.php
```

## License

MIT
