# Glass Theme

Dark glassmorphism design with frosted panels, backdrop blur, and vibrant mint-green accents for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-glass
php artisan vendor:publish --tag=cms-theme
```

Select *Glass* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Dark glassmorphism with frosted panels and layered depth
- **Colors**: Deep navy (#060A12), mint green (#8AFFC4) and indigo (#6366F1) accents
- **Typography**: System font, weights 300/500
- **Borders**: 1.5rem radius for cards/containers, pill-shaped (9999px) buttons
- **Surfaces**: Translucent glass panels with `backdrop-filter: blur(20px)`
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
| `--pico-color` | `#E2E8F0` | Body text color |
| `--pico-background-color` | `#060A12` | Page background |
| `--pico-primary` | `#8AFFC4` | Primary accent (mint green) |
| `--pico-secondary` | `#6366F1` | Secondary accent (indigo) |
| `--pico-border-radius` | `1.25rem` | Base border radius |
| `--pico-font-family-sans-serif` | `ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=glass
```

The demo creates the site of SignalLake, a fictional analytics cloud product, with field notes and documentation.

Without `--tenant`, the demo is created for the `glass` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    GlassDemo seeder
├── src/
│   └── GlassServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/glass/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
