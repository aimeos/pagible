# Paper Theme

Warm, minimal, print-inspired design with off-white textured background and monochrome palette for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-paper
php artisan vendor:publish --tag=cms-theme
```

Select *Paper* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Minimal, warm, print-inspired with diagonal line pattern texture
- **Colors**: Monochrome palette, off-white background (#F7F7F4), dark text (#1A1A1A)
- **Typography**: System font, weights 300/400/500
- **Borders**: 2rem radius for cards/containers, pill-shaped (9999px) buttons
- **Surfaces**: White (#FFFFFF) cards with subtle shadows on paper-like background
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
| `--pico-color` | `#1A1A1A` | Body text color |
| `--pico-background-color` | `#F7F7F4` | Page background |
| `--pico-primary` | `#1A1A1A` | Primary accent |
| `--pico-secondary` | `#6090D8` | Secondary accent |
| `--pico-border-radius` | `0.5rem` | Base border radius |
| `--pico-font-family-sans-serif` | `ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=paper
```

The demo creates the site of Margin & Matter, an independent journal, with articles, a guide for contributors and subscription options.

Without `--tenant`, the demo is created for the `paper` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    PaperDemo seeder
├── src/
│   └── PaperServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/paper/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
