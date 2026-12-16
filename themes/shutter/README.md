# Shutter Theme

Gallery style portfolio design for photographers with a full screen crossfading showcase, filterable portfolio series, featured photos with EXIF data, masonry, justified and filmstrip galleries with a lightbox and photography business structured data for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-shutter
php artisan vendor:publish --tag=cms-theme
```

Select *Shutter* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Quiet gallery walls that let the photos speak: a sticky blurred header with a "Book a shoot" button marked by a red recording dot, a full screen slideshow with frame counter and progress line, framed prints with a mat in split heroes, viewfinder corners on hover, monospace frame numbers and EXIF strips, a red dot with a hairline above section headings and a darkroom footer with the photographer portrait, availability and social profiles
- **Colors**: Gallery white (#F5F4F1), graphite (#2B2A28), black (#141414) and darkroom red (#B3261E); the dark mode uses darkroom black (#0C0C0C) with warm grey text (#D9D5CE) and safelight red (#E0553F)
- **Typography**: Tight sans-serif display headings (Helvetica Neue, Inter, Arial) with italic serif accents, system sans-serif body and monospace labels for captions, frame numbers and camera data
- **Borders**: Nearly sharp `0.125rem` corners, hairlines instead of shadows and outlined uppercase buttons
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, portfolio, series, about, services and contact pages |
| `docs` | Documentation with sidebar navigation |
| `blog` | Journal posts listed by the blog element, in a narrow reading column |

## Content Elements

| Element | Description |
|---------|-------------|
| Photo showcase | Full screen slideshow of up to twelve crossfading photos with a slow zoom, subtitle, headline, text, up to two buttons, frame counter, captions from the file descriptions and a pause button. For visitors who prefer reduced motion, it starts paused without zoom |
| Portfolio series | Cover photos of series or projects with title, category, year and link, as an even grid or an editorial layout with rows of a wide and a portrait photo on alternating sides; optional category filter buttons |
| Featured photo | One photo shown full width or next to its story, with camera, lens, settings, location and year as EXIF strip |
| Gallery | Photos as masonry, justified rows or a horizontally scrolling filmstrip; each photo opens in a full screen lightbox with captions, frame counter and arrow key navigation |

The bundled hero, article, blog, cards, contact, pricing, table, timeline, testimonial, questions, image-text and call to action elements are restyled to match.

## Studio Details

The **Studio** settings in the page config add a `ProfessionalService` JSON-LD with a `ReserveAction` and fill the header and footer:

| Field | Description |
|-------|-------------|
| Name | Name of the photographer or studio |
| Specialty | Short line like "Portraits, weddings & landscapes" |
| Portrait | Round portrait shown in the footer |
| Bio | One or two sentences about the photographer |
| City, country | Location shown in the footer and the JSON-LD address |
| E-mail, telephone | Contact links in the footer |
| Booking link | Contact or booking page, shown as "Book a shoot" button in the header |
| Availability | Short note in the footer, e.g. "Booking weddings for 2027" |
| Social profiles | Links to Instagram, Behance and other profiles, used as `sameAs` in the JSON-LD |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2B2A28` | Body text color |
| `--pico-background-color` | `#F5F4F1` | Page background |
| `--pico-contrast` | `#141414` | Headings and solid buttons |
| `--pico-primary` | `#B3261E` | Primary accent (darkroom red) |
| `--pico-secondary` | `#5A5650` | Secondary accent (warm grey) |
| `--pico-border-radius` | `0.125rem` | Base border radius |
| `--pico-font-family-display` | `'Helvetica Neue', Helvetica, 'Inter', 'Segoe UI', Arial, sans-serif` | Headline font stack |

The dark mode colors are configured separately. Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=shutter
```

Without `--tenant`, the demo is created for the `shutter` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo). The demo shows the portfolio of the fictional Copenhagen photographer Noor Halden with photos from Unsplash.

## Structure

```
├── composer.json
├── schema.json          Theme, element and studio configuration schema
├── database/seeders/    ShutterDemo seeder
├── lang/                Frontend translations
├── src/
│   └── ShutterServiceProvider.php
├── public/              CSS, JS and admin translations published to public/vendor/cms/shutter/
│   ├── cms.css          Base styles, header and footer
│   ├── gallery.js       Gallery lightbox
│   ├── series.js        Category filter of the portfolio series
│   ├── showcase.js      Slideshow of the photo showcase
│   ├── i18n/            Admin translations of the elements and config fields
│   └── *.css            Content element and layout styles
└── views/
    ├── frame.blade.php
    ├── gallery.blade.php
    ├── hero.blade.php
    ├── series.blade.php
    ├── showcase.blade.php
    └── layouts/
        └── main.blade.php
```

## License

MIT
