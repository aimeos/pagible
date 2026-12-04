# Pagible Theme

Dark, immersive design with blue-purple gradient accents, sharp edges, and a deep navy background for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-pagible
php artisan vendor:publish --tag=cms-theme
```

Select *Pagible* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Dark-only theme with radial gradient backgrounds and translucent surfaces
- **Colors**: Deep navy (#080040), blue (#0868D0) and purple (#B008C8) gradient accents
- **Typography**: System sans-serif (`ui-sans-serif`), normal weight
- **Borders**: Sharp edges (0 border-radius), pill buttons (2rem)
- **Buttons**: Pill-shaped with linear gradient (blue to purple)
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Standard landing pages |
| `docs` | Documentation with sidebar navigation |
| `blog` | Blog with featured post and article list |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `pagible::text-trio` | Three-part text statement with leading, central and supporting text |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#FFFFFFD0` | Body text color |
| `--pico-background-color` | `#080040` | Page background |
| `--pico-primary` | `#0868D0` | Primary accent (blue) |
| `--pico-secondary` | `#B008C8` | Secondary accent (purple) |
| `--pico-border-radius` | `0` | Base border radius |
| `--pico-font-family-sans-serif` | `ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=pagible
```

The demo creates a product site for PagibleAI CMS with journal articles and documentation.

Without `--tenant`, the demo is created for the `pagible` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    PagibleDemo seeder
├── src/
│   └── PagibleServiceProvider.php
├── public/              CSS, images and admin translations published to public/vendor/cms/pagible/
│   ├── cms.css          Base styles and layout
│   ├── code-background.svg  Background image of code blocks
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    ├── image.blade.php      Image with theme-specific sizes
    ├── slideshow.blade.php  Slideshow with theme-specific sizes
    ├── text-trio.blade.php  Three-part text statement
    └── layouts/
        └── main.blade.php
```

## License

MIT
