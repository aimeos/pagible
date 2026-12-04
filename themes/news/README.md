# News Theme

A newspaper theme for [PagibleAI CMS](https://pagible.com), designed for daily reporting, business desks, and editorial publications.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-news
php artisan vendor:publish --tag=cms-theme
```

Select *News* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Dense financial-newspaper layout with a utility band, compact centered masthead, section rail, restrained lead-story split, top-story columns, and a numbered most-read strip
- **Colors**: One continuous near-white newsprint surface (`#F8FBFF`), ink (`#262A2C`), burgundy accents (`#8B1538`), and deep-teal utility areas (`#0D4851`)
- **Typography**: System serif masthead and headlines with compact sans-serif navigation, dates, metadata, and controls
- **Geometry**: Sharp corners, thin editorial rules, and no decorative shadows
- **Layout**: A responsive 1180px news desk with tight vertical rhythm, compact supporting coverage, and no floating page sheet
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Front page, publication, and subscription pages |
| `docs` | Long-form dossiers with sidebar navigation |
| `blog` | News desks and section fronts |
| `news` | Individual news articles |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#262A2C` | Body and headline ink |
| `--pico-background-color` | `#F8FBFF` | Continuous near-white newsprint |
| `--pico-primary` | `#8B1538` | Section and action accent |
| `--pico-secondary` | `#0D4851` | Utility accent |
| `--pico-border-radius` | `0` | Sharp editorial geometry |
| `--pico-font-family-sans-serif` | `Arial, Helvetica, ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

The package includes `Database\Seeders\NewsDemo`, an English-language business newspaper named **The Ledger**:

```bash
php artisan cms:demo --theme=news
```

It creates Economy, Money, Property, and Work desks with original articles, an editorial page, subscription options, shared footer navigation, accessible media descriptions, and search metadata.

Without `--tenant`, the demo is created for the `news` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    NewsDemo seeder
├── src/
│   └── NewsServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/news/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
