# Vista Theme

Dark gallery design for holiday and travel photos with full screen trip covers, photo rows that keep the shapes of the photos, a full screen lightbox with slideshow and swipe and trip overviews that fill themselves for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-vista
php artisan vendor:publish --tag=cms-theme
```

Select *Vista* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Ease of Use

Creating a holiday album takes three steps:

1. Add a subpage of the home page for each trip, or copy an existing trip page to start with its elements
2. Add a **Trip cover** (one photo, place and the first day of the trip) and a **Photos** element with all photos and short videos of the trip
3. Publish the page

The **Trip overview** on the home page lists the new trip automatically with its cover photo, place, month and number of photos and videos, sorted by travel date. The cover shows the page title if its headline is empty and the first photo is used if there's no trip cover. Trips without photos stay hidden from visitors, editors see a note instead. Nothing else needs to be updated by hand. Photo descriptions are used as alt texts and captions.

## Design

- **Style**: A dark room for photos: no header, only a breadcrumb starting at the home page floating over the full screen covers, a slow zoom and a scroll arrow, photos in justified rows, even squares or large one below the other, captions on hover, a black lightbox with slideshow, full screen mode and swipe gestures, and trip cards with gradient titles
- **Colors**: Night black (#0B0C0E) with warm light grey text (#D6D2CA), ivory headings (#F4F1EA), golden hour amber (#E9A55C) as accent and warm grey (#9C978E) for places, dates and captions; all other colors are derived from these, the theme is dark only
- **Typography**: Italic and light serif display headings (Iowan Old Style, Palatino, Georgia) with amber accents and a system sans-serif body
- **Borders**: Soft `0.375rem` corners, pill shaped buttons and a golden line above section headings
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home and trip pages |

## Content Elements

| Element | Description |
|---------|-------------|
| Trip cover | Full screen photo with place, travel month, headline (the page title if empty) and an optional introduction; the breadcrumb floats over it and an arrow scrolls to the photos. Without motion preferences, the photo zooms slowly and the text rises in |
| Photos | Any number of photos and videos as `rows` (justified rows keeping their shapes), `squares` or `large` (one below the other with captions), with an optional headline and text. Each one opens in a full screen lightbox with captions, counter, slideshow, full screen mode, arrow keys, space for play/pause and swipe gestures. Videos show a play badge and their cover image (or first frame), play in the lightbox and the slideshow continues when they have ended |
| Trip overview | Cards of the subpages of the page it's placed on with cover photo, place, date and number of photos and videos; the first trip is shown large. Sorted by travel date (latest or oldest first, trips without date by creation day) or page tree position and paginated after 24 trips |

Videos of the bundled video element keep their shape, upright phone videos are limited to the screen height. The bundled hero, article, blog, cards, contact, pricing, table, timeline, testimonial, questions, image-text and call to action elements are restyled to match.

## Customization

Theme colors and properties can be customized in the admin panel. Hover, border, focus, card and form colors as well as the headline colors are derived from them:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#D6D2CA` | Body text color |
| `--pico-muted-color` | `#9C978E` | Places, dates and captions |
| `--pico-background-color` | `#0B0C0E` | Page background, cards and fields are a bit lighter |
| `--pico-contrast` | `#F4F1EA` | Headlines, buttons and texts on photos |
| `--pico-primary` | `#E9A55C` | Accent color (golden hour amber) |
| `--pico-border-radius` | `0.375rem` | Base border radius |
| `--pico-font-family-sans-serif` | `system-ui, …` | Text font stack |
| `--pico-font-family-display` | `'Iowan Old Style', 'Palatino Linotype', Palatino, 'Book Antiqua', Georgia, serif` | Headline font stack |
| `--pico-nav-breadcrumb-divider` | `/` | Character between the breadcrumb links |

## Demo

```bash
php artisan cms:demo --theme=vista
```

Without `--tenant`, the demo is created for the `vista` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo). The demo shows the holiday album of the fictional travellers Mara and Theo with five trips below a *Trips* page, a home page showing the same trips and photos from Unsplash.

## Structure

```
├── composer.json
├── schema.json          Theme and element configuration schema
├── database/seeders/    VistaDemo seeder
├── i18n/                Admin translation catalogs
├── lang/                Frontend translations
├── src/
│   ├── Actions/Trips.php Trip pages with cover photo for the trip overview
│   └── VistaServiceProvider.php
├── public/              CSS, JS and admin translations published to public/vendor/cms/vista/
│   ├── cms.css          Base styles, breadcrumb and copyright line
│   ├── photos.js        Justified rows and lightbox of the photos element
│   ├── i18n/            Admin translations of the elements and config fields
│   └── *.css            Content element and layout styles
└── views/
    ├── cover.blade.php
    ├── photos.blade.php
    ├── trips.blade.php
    └── layouts/
        └── main.blade.php
```

## License

MIT
