# Feast Theme

Elegant event catering design for weddings, corporate events and private dinners, with serif headlines, arched photo frames, printed menu cards and dietary markers for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-feast
php artisan vendor:publish --tag=cms-theme
```

Select *Feast* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Printed wedding stationery and a set dinner table, with hairline frames, inset outlines, diamond ornaments and arched photos
- **Palette**: Ivory (`#FAF6EE`), olive (`#4E5B36`), brass (`#8A6220`) and deep forest green (`#1F2A22`); dark mode turns into a candlelit dining room
- **Typography**: Light serif display headlines with italic accents and a small uppercase sans-serif for labels and navigation
- **Header**: Sticky header with a double rule, italic serif brand, spaced uppercase menu, brass phone link and an olive call-to-action as last menu item
- **Elements**: Course menu cards with dietary markers, framed pricing packages, roman-numeral timelines, italic serif testimonials, an invitation-style call to action and a forest green footer
- **Motion**: Gentle image zooms only with `prefers-reduced-motion: no-preference`
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, menus, events and about pages |
| `docs` | Information pages like allergens or terms |
| `blog` | News, recipes and event stories |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `feast::menu` | Printed course menu with dishes, dietary markers and price per guest |

The `feast::menu` element renders a menu card with a subtitle, title and intro text followed by its courses. Each course lists one or more dishes, alternatives are separated by an italic "or". Dishes can be marked as vegetarian, vegan and gluten-free, shown as small badges with a legend below the menu that only lists the markers in use. The card ends with an optional price, unit (e.g. "per guest"), minimum number of guests, a note and up to two buttons. Each menu is also published as `Menu` structured data including the suitable diets of every dish.

## Configuration

The `feast::caterer` config element in the root page properties stores the business details used across the site:

| Field | Description |
|-------|-------------|
| `name` | Name of the catering business |
| `cuisine` | Comma separated list of cuisines |
| `telephone` | Phone number for event inquiries, shown in the header |
| `email` | E-mail address for event inquiries |
| `locality`, `country` | Home city and ISO country code |
| `area` | Comma separated list of regions served |
| `menu` | Page or link to the menus |
| `price-range` | Price level, e.g. `€€€` or `$$$` |

The data is published as `FoodEstablishment` structured data on every page.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2B2B25` | Body text color |
| `--pico-background-color` | `#FAF6EE` | Page background (ivory) |
| `--pico-contrast` | `#1F2A22` | Forest green for outlines and dark buttons |
| `--pico-primary` | `#4E5B36` | Primary accent (olive) |
| `--pico-secondary` | `#8A6220` | Secondary accent (brass) for ornaments and labels |
| `--pico-border-radius` | `0.25rem` | Base border radius |
| `--pico-font-family-sans-serif` | `'Avenir Next', Avenir, 'Segoe UI', …` | Body font stack |
| `--pico-font-family-display` | `'Cormorant Garamond', 'Iowan Old Style', 'Palatino Linotype', …` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, dark mode colors, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=feast
```

The package includes `Database\Seeders\FeastDemo` which builds the site of the fictional Tafel & Thyme caterer in Munich with a home page, a menus page with three course menus, a weddings and events page with packages and an inquiry form, and an about page.

Without `--tenant`, the demo is created for the `feast` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration, caterer config and menu element schema
├── database/seeders/    FeastDemo seeder
├── lang/                Frontend translations
├── src/
│   └── FeastServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/feast/
│   ├── cms.css          Tokens, header, typography and buttons
│   ├── cms-lazy.css     Footer, search and other below-the-fold styles
│   ├── menu.css         Course menu card
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── menu.blade.php   Course menu card
    └── layouts/
        └── main.blade.php
```

## License

MIT
