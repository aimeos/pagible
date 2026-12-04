# Taste Theme

Restaurant, food and drinks theme for [PagibleAI CMS](https://pagible.com) with large food photos, a dark color palette and no animations or transitions.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-taste
php artisan vendor:publish --tag=cms-theme
```

Select *Taste* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Image-led restaurant pages with a split hero, menu cards, editorial story sections and practical visit information
- **Colors**: Midnight ink (`#090D14`), cloud white (`#E7EEF5`), electric emerald (`#39D6B4`), coral pink (`#FF6B7A`) and violet (`#8B5CF6`)
- **Typography**: Rounded system sans-serif with compact labels and large, friendly display headings
- **Surfaces**: Layered midnight panels, subtle gradient borders, crisp image crops and emerald-violet depth
- **Motion**: No CSS animations, transitions or smooth scrolling
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Restaurant landing, menu and visit pages |
| `docs` | Documentation or recipe collections |
| `blog` | News, recipes and journal articles |

## Restaurant Details

The **Restaurant** settings in the page config add a restaurant JSON-LD to every page below the configured page:

| Field | Description |
|-------|-------------|
| Name, address, telephone | Restaurant details, the telephone number is used for reservations |
| Cuisines | Comma separated list, rendered as `servesCuisine` |
| Menu page | Page or link to the menu, rendered as `hasMenu` (`/menu` if empty) |
| Price range | Price level, e.g. `€€` |
| Opening hours | Opening and closing time per day of the week |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#E7EEF5` | Body text color |
| `--pico-background-color` | `#090D14` | Page background |
| `--pico-primary` | `#FF6B7A` | Primary accent (coral pink) |
| `--pico-secondary` | `#39D6B4` | Secondary accent (emerald) |
| `--pico-border-radius` | `1rem` | Base border radius |
| `--pico-font-family-sans-serif` | `ui-rounded, 'Avenir Next', 'Segoe UI', sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=taste
```

The demo creates the site of Sumi, a fictional noodle bar, with its menu, kitchen and visit pages.

Without `--tenant`, the demo is created for the `taste` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    TasteDemo seeder
├── src/
│   └── TasteServiceProvider.php
├── public/              CSS, JavaScript and admin translations published to public/vendor/cms/taste/
│   ├── cms.css          Base styles and layout
│   ├── slideshow.js     Slideshow navigation without autoplay
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
