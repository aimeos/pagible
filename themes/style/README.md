# Style Theme

Fashion-commerce editorial design for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-style
php artisan vendor:publish --tag=cms-theme
```

Select *Style* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Editorial fashion storefront with oversized headlines, image-led hero sections and compact commercial navigation
- **Colors**: Deep-indigo canvas (`#262642`) with white text and accents; muted tones are translucent mixes of the text color
- **Typography**: System sans-serif for body copy and controls; large uppercase headlines and call-to-actions
- **Shapes**: Rounded surfaces and pill-shaped buttons
- **Interaction**: Filled white buttons with subtle translucent hover states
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
| `--pico-color` | `#FFFFFF` | Text color; muted colors are derived from it |
| `--pico-background-color` | `#262642` | Page background |
| `--pico-primary` | `#FFFFFF` | Primary links and button fill |
| `--pico-secondary` | `#FFFFFF` | Secondary accent |
| `--pico-border-radius` | `0.5rem` | Base border radius |
| `--pico-font-family-sans-serif` | `system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Helvetica, Arial, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=style
```

The demo creates the site of Veyra, a fictional independent fashion label, with its collection, atelier and journal articles.

Without `--tenant`, the demo is created for the `style` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    StyleDemo seeder
├── src/
│   └── StyleServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/style/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    ├── hero.blade.php   Hero with background and multiple images
    └── layouts/
        └── main.blade.php
```

## License

MIT
