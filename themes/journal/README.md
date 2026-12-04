# Journal Theme

Structured editorial theme for business publications, magazines, and newsrooms using [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-journal
php artisan vendor:publish --tag=cms-theme
```

Select *Journal* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Editorial, information-dense, and restrained
- **Colors**: Warm gray page, white story modules, charcoal text, ochre accents
- **Typography**: Serif masthead and headlines with a compact system sans-serif UI
- **Borders**: Sharp corners, thin rules, and no decorative shadows
- **Layout**: Centered masthead and page content aligned to a shared 1156px frame, with a separate category rail and narrow article measure
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, publication, and subscription pages |
| `docs` | Long-form dossiers with sidebar navigation |
| `blog` | Section fronts |
| `news` | Individual editorial news articles |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#1F1E1C` | Body and headline color |
| `--pico-background-color` | `#F1EFEC` | Page surround |
| `--pico-primary` | `#8C620C` | Editorial accent |
| `--pico-secondary` | `#4C5558` | Secondary accent |
| `--pico-border-radius` | `0` | Sharp editorial geometry |
| `--pico-font-family-sans-serif` | `Arial, Helvetica, ui-sans-serif, sans-serif` | Body font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

The package includes `Database\Seeders\JournalDemo`, a complete English-language business publication named **Kontur**:

```bash
php artisan cms:demo --theme=journal
```

It creates Economy, Money, Property, and Work sections with original articles, an editorial about page, subscription options, shared footer navigation, localized media descriptions, and search metadata.

Without `--tenant`, the demo is created for the `journal` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration schema
├── database/seeders/    JournalDemo seeder
├── src/
│   └── JournalServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/journal/
│   ├── cms.css          Base styles and layout
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
