# Estate Theme

Premium real-estate showcase with clean editorial spacing, large property photography, a unified homepage portfolio, and market news for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-estate
php artisan vendor:publish --tag=cms-theme
```

Select *Estate* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Editorial property marketing with generous whitespace and image-first storytelling
- **Palette**: White pages (`#FFFFFF`), charcoal ink (`#242424`), and a focused signal-red accent (`#D00000`)
- **Typography**: Editorial serif display type with a crisp sans-serif body
- **Navigation**: Persistent top navigation, searchable content, and direct contact paths
- **Interaction**: Fine rules, square controls, clear property facts, and minimal shadow
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Property marketing pages and service pages |
| `docs` | Company and advisory pages |
| `blog` | Market news and property insight posts |
| `property` | Individual sale and rental property details |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `estate::property` | Real estate listing with details, map and documents |
| `estate::properties` | List of real estate listings with filters |

The `estate::property` element renders an image gallery, pricing, status, an optional availability date, listing freshness, location copy with an optional OpenStreetMap position, key facts, optional values, typed document downloads, structured data, fallback description and social metadata with image descriptions, a print-friendly view, and the existing CMS contact form. Contact submissions include the originating property URL. Sold and rented properties invite visitors to ask about similar properties instead of requesting a viewing. Structured offers identify the configured site as seller unless it still uses Laravel's default application name.

The `estate::properties` element defaults to a six-item card layout and also supports a list layout, optional filtering by city, property type, offer type, minimum room count, and availability date, sorting by position or date, pagination, and property pages below its configured parent.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#242424` | Body text color |
| `--pico-background-color` | `#FFFFFF` | Page background |
| `--pico-contrast` | `#242424` | Charcoal for strong contrast elements |
| `--pico-primary` | `#D00000` | Primary accent (signal red) |
| `--pico-secondary` | `#242424` | Secondary accent (charcoal) |
| `--pico-border-radius` | `0` | Base border radius |
| `--pico-font-family-sans-serif` | `'Helvetica Neue', Helvetica, Arial, sans-serif` | Body font stack |
| `--pico-font-family-display` | `Georgia, 'Times New Roman', serif` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=estate
```

The package includes `Database\Seeders\EstateDemo` which builds a property-focused homepage with one filterable portfolio, individual property exposés, and market news.

Without `--tenant`, the demo is created for the `estate` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration and property element schema
├── database/seeders/    EstateDemo seeder
├── lang/                Frontend translations
├── src/
│   ├── Actions/         Properties list action
│   └── EstateServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/estate/
│   ├── cms.css          Base styles and layout
│   ├── properties.css   Property list and filters
│   ├── property.css     Property details
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── article.blade.php        Article with cover image
    ├── properties.blade.php     Property list with filters and pagination
    ├── property-item.blade.php  Property card or list row
    ├── property.blade.php       Property details
    └── layouts/
        └── main.blade.php
```

## License

MIT
