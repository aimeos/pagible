# Street Theme

Bold street-food design for food trucks and live catering companies, with a striped awning header, poster headlines, sticker prices, chalkboard menus and a truck stop schedule for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-street
php artisan vendor:publish --tag=cms-theme
```

Select *Street* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Painted truck signage meets festival poster, with ink outlines, hard offset shadows and slightly tilted cards and photos
- **Palette**: Kraft cream (`#FFF6E6`), espresso ink (`#1C1410`), chili red (`#C8281A`) and mustard (`#FFB81C`); dark mode turns into a night market
- **Typography**: Condensed uppercase display headlines with a rounded sans-serif body
- **Header**: Red and cream awning stripes with scalloped edge, a phone button for catering requests and a red call-to-action as last menu item
- **Elements**: Ticket-style pricing with round price stickers, chalkboard tables in a wooden frame, speech-bubble testimonials, an order-slip contact form and a checkerboard footer
- **Motion**: Hover lifts only with `prefers-reduced-motion: no-preference`
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, menu, catering and schedule pages |
| `docs` | Information pages like allergens or terms |
| `blog` | News and event announcements |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `street::stops` | Truck schedule with weekly and dated stops |

The `street::stops` element lists places where the truck serves. Each stop has either a date or a weekday for recurring stops, opening and closing times, an address, a short note and a link for directions. Stops with a past date are hidden automatically, today's stop gets a highlight and cancelled stops stay visible but crossed out. Dated stops are also published as `FoodEvent` structured data including the cancellation status.

Because the stop list depends on the current date, use a short page cache (e.g. one minute) for pages containing this element.

## Configuration

The `street::truck` config element in the root page properties stores the business details used across the site:

| Field | Description |
|-------|-------------|
| `name` | Name of the food truck or catering business |
| `cuisine` | Comma separated list of cuisines |
| `telephone` | Phone number for catering requests, shown as button in the header |
| `email` | E-mail address for catering requests |
| `locality`, `country` | Home city and ISO country code |
| `area` | Comma separated list of regions served by the catering |
| `menu` | Page or link to the menu |
| `price-range` | Price level, e.g. `€` or `$$` |

The data is published as `FoodEstablishment` structured data on every page.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2A1E17` | Body text color |
| `--pico-background-color` | `#FFF6E6` | Page background (kraft cream) |
| `--pico-contrast` | `#1C1410` | Ink color for outlines and dark buttons |
| `--pico-primary` | `#C8281A` | Primary accent (chili red) |
| `--pico-secondary` | `#FFB81C` | Secondary accent (mustard) |
| `--pico-border-radius` | `1.25rem` | Base border radius |
| `--pico-font-family-sans-serif` | `ui-rounded, 'SF Pro Rounded', 'Nunito', …` | Body font stack |
| `--pico-font-family-display` | `'Bebas Neue', 'Oswald', 'Avenir Next Condensed', …` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, dark mode colors, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=street
```

The package includes `Database\Seeders\StreetDemo` which builds the site of the fictional Brasa taco truck in Cologne with a home page, menu, truck stops schedule and catering page including packages and an inquiry form.

Without `--tenant`, the demo is created for the `street` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration, truck config and stops element schema
├── database/seeders/    StreetDemo seeder
├── lang/                Frontend translations
├── src/
│   └── StreetServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/street/
│   ├── cms.css          Tokens, awning header, typography and buttons
│   ├── cms-lazy.css     Footer, search and other below-the-fold styles
│   ├── stops.css        Truck stops schedule
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── stops.blade.php  Truck stops schedule
    └── layouts/
        └── main.blade.php
```

## License

MIT
