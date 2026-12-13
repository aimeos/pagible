# Fade Theme

Dark, vintage barbershop design with charcoal and bone tones, brass accents, a barber pole stripe, condensed uppercase headlines and price menus with dotted leaders for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-fade
php artisan vendor:publish --tag=cms-theme
```

Select *Fade* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: Old-school barbershop at night with a brass announcement bar, a dark sticky header with a red, white and blue barber pole stripe and a "Book now" button, full width photo heroes with a dark gradient from the left, short pole stripes above section headings, price menus with dotted leaders, brass-framed team portraits and a charcoal footer with the address, opening hours and the cancellation notice
- **Colors**: Charcoal (#121110), bone (#E6DFD3), brass (#C9A25E) and barber red (#8E2B22) with navy (#1F3A5F) in the pole stripe
- **Typography**: Condensed uppercase display headings (Oswald, Bebas Neue, Arial Narrow), system sans-serif body and letter-spaced labels
- **Borders**: Small `0.25rem` corners, square buttons, hairline brass borders and deep shadows
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Landing, services, shaves, kids, barbers, careers, gift cards and visit pages |
| `docs` | Documentation with sidebar navigation |
| `blog` | Journal posts listed by the blog element |

## Shop Details

The **Shop** settings in the page config add a business JSON-LD to every page below the configured page:

| Field | Description |
|-------|-------------|
| Business type | schema.org type: `BarberShop`, `HairSalon` or `LocalBusiness` |
| Name, address, telephone, email | Shop details shown in the footer, the telephone is also used by the action bar |
| Announcement | Short note shown in the top bar of every page, e.g. the walk-in times |
| Booking link | Appointment booking page, shown as "Book now" in the header and rendered as `ReserveAction` |
| Price list link | Services and prices page, rendered as `hasOfferCatalog` |
| Price range | Price level, e.g. `€€` |
| Notice | Short note in the footer, e.g. the cancellation policy |
| Action bar | Call and booking buttons at the bottom of the screen on phones |
| Opening hours | Opening and closing time per day of the week |

## Price Menus

Pricing elements double as barbershop price menus: list items ending with a bold price (`- Skin fade **42**`) are rendered with a dotted leader to the right-aligned brass price, and inline code (`` `bestseller` ``) becomes a small red tag. Cards in four columns become team portraits with a brass frame.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#E6DFD3` | Body text color |
| `--pico-background-color` | `#121110` | Page background |
| `--pico-contrast` | `#F4EEE3` | Headings and outline buttons |
| `--pico-primary` | `#D2AD6A` | Primary accent (brass) |
| `--pico-secondary-background` | `#8E2B22` | Secondary accent (barber red) |
| `--pico-border-radius` | `0.25rem` | Base border radius |
| `--pico-font-family-display` | `Oswald, 'Bebas Neue', 'Barlow Condensed', …, Arial, sans-serif` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=fade
```

Without `--tenant`, the demo is created for the `fade` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme and shop configuration schema
├── database/seeders/    FadeDemo seeder
├── lang/                Frontend translations
├── src/
│   └── FadeServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/fade/
│   ├── cms.css          Base styles, header, footer and action bar
│   ├── i18n/            Admin translations of the config fields
│   └── *.css            Content element and layout styles
└── views/
    └── layouts/
        └── main.blade.php
```

## License

MIT
