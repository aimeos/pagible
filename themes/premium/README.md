# Premium Theme

Warm, professional design with burgundy red brand accents, large rounded cards, and bold typography for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-premium
php artisan vendor:publish --tag=cms-theme
```

Select *Premium* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Modern, clean, professional with alternating section backgrounds
- **Colors**: Cool neutral (#F8F9FA), burgundy red (#991B1B) and indigo (#4338CA) accents
- **Typography**: System sans-serif, weights 400/500/600
- **Borders**: 0.5rem base radius, up to 2rem for cards/containers
- **Surfaces**: White (#FFFFFF) cards with subtle shadows on light background
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Standard landing pages |
| `docs` | Documentation with sidebar navigation |
| `blog` | Blog with featured post and article list |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#0F172A` | Body text color |
| `--pico-background-color` | `#F8F9FA` | Page background |
| `--pico-primary` | `#991B1B` | Primary accent (burgundy) |
| `--pico-secondary` | `#4338CA` | Secondary accent (indigo) |
| `--pico-border-radius` | `0.5rem` | Base border radius |
| `--pico-font-family-sans-serif` | `ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=premium
```

The demo creates the site of Stillform, a fictional design-technology company, with its product collection, support pages and journal articles.

Without `--tenant`, the demo is created for the `premium` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    PremiumDemo seeder
├── src/
│   └── PremiumServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/premium/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
