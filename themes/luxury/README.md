# Luxury Theme

Minimalist high-fashion design with editorial serif headlines, an ivory and near-black palette, antique gold accents, sharp edges and generous whitespace for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-luxury
php artisan vendor:publish --tag=cms-theme
```

Select *Luxury* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Restrained luxury / fashion editorial — flat surfaces, hairline rules, abundant negative space, alternating section backgrounds
- **Colors**: Warm ivory (#FBF9F4), near-black text (#1C1A16) and sparing antique gold accents (#7A5F32)
- **Typography**: High-contrast serif display headlines (Didot/Bodoni/Playfair fallbacks), geometric sans-serif body, uppercase letter-spaced labels
- **Borders**: Sharp, zero radius throughout
- **Surfaces**: White (#FFFFFF) cards with hairline borders and minimal shadow on ivory; near-black footer
- **Interaction**: Monochrome base with a single gold reveal on hover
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
| `--pico-color` | `#1C1A16` | Body text color |
| `--pico-background-color` | `#FBF9F4` | Page background (ivory) |
| `--pico-primary` | `#1C1A16` | Primary accent — links and CTAs (near-black) |
| `--pico-primary-hover` | `#8A6E3F` | Hover reveal (gold) |
| `--pico-secondary` | `#7A5F32` | Decorative accent (antique gold) |
| `--pico-border-radius` | `0` | Base border radius (sharp) |
| `--pico-font-family-sans-serif` | `Futura, 'Century Gothic', 'Avenir Next', 'Helvetica Neue', Helvetica, Arial, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=luxury
```

The demo creates the site of Avelune, a fictional boutique retreat, with its rooms, a guest guide and journal articles.

Without `--tenant`, the demo is created for the `luxury` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    LuxuryDemo seeder
├── src/
│   └── LuxuryServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/luxury/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
