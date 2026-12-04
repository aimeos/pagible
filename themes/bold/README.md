# Bold Theme

Brutalist design with heavyweight typography, sharp edges, and high-contrast layouts for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-bold
php artisan vendor:publish --tag=cms-theme
```

Select *Bold* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Brutalist with strong visual presence and commanding layouts
- **Colors**: Near-black (#111111), off-white text (#F4F4F4) and orange-red (#FF4500) accents
- **Typography**: Roboto body text and "Archivo Black" display headings if installed, otherwise the system sans-serif
- **Borders**: Sharp 0 radius edges for cards, containers and buttons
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
| `--pico-color` | `#F4F4F4` | Body text color |
| `--pico-background-color` | `#111111` | Page background |
| `--pico-primary` | `#FF4500` | Primary accent (orange-red) |
| `--pico-secondary` | `#F4F4F4` | Secondary accent (off-white) |
| `--pico-border-radius` | `0` | Base border radius |
| `--pico-font-family-sans-serif` | `Roboto, ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=bold
```

The demo creates the site of RALLY Training Club, a fictional training club, with coaches, testimonials and journal articles.

Without `--tenant`, the demo is created for the `bold` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    BoldDemo seeder
├── src/
│   └── BoldServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/bold/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
