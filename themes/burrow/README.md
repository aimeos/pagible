# Burrow Theme

Warm pet boarding, dog hotel and doggy day care design in oat, spruce and honey with rounded bold headlines, pebble shaped photos, paw print accents and room and suite tiles with nightly prices for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-burrow
php artisan vendor:publish --tag=cms-theme
```

Select *Burrow* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: A friendly, well run pet hotel with happy animal photos in soft pebble shapes on honey blobs, rounded cards, alternating oat and mint sections and a little trail of paw prints as ornament
- **Palette**: Oat (`#FAF6EF`), honey (`#F4B942`), spruce teal (`#1F6B63`), deep petrol (`#17323A`) and warm brown text (`#2F2A26`); dark mode turns into a calm night with deep teal and mint accents
- **Typography**: Rounded, heavy system display font for headlines with honey highlighter accents and a clean system sans for the text, no web fonts
- **Header**: Announcement bar in petrol, sticky header with phone link, rounded menu pills and a "Book a stay" button
- **Elements**: Full height split hero with a pebble shaped photo on a honey blob, shown as a collage when two or three images are added, or a full width background photo behind a rounded text card, suite tiles with 4:3 photos, honey badges, facts chips, checkmark feature lists and prices per night, square pebble image-text photos, honey call to action, spruce pricing highlight and a petrol footer with address, pet cam link, drop-off and pick-up times and opening hours
- **Mobile**: Photo above the text or the background photo behind the text card, full screen menu and a sticky call and booking bar at the bottom of the screen
- **Motion**: Gentle image zooms only with `prefers-reduced-motion: no-preference`
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, boarding, day care and visit pages |
| `docs` | Information pages like terms of stay, vaccination rules or packing lists |
| `blog` | News, care tips and guest stories |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `burrow::suites` | Rooms, suites or stay options with photos, space, suitable pets, features and prices per night or day |

The `burrow::suites` element renders a subtitle, title and intro text followed by a list of suites. Each suite has a photo, name, space (e.g. "7 m² with garden run"), suitable pets (e.g. "Small & medium dogs"), short description, Markdown feature list, optional starting price with unit (e.g. "per night"), badge (e.g. "Most booked"), link and button text. Suites without a name are skipped and the price is hidden if it isn't numeric. All suites are also published as `ItemList` of `Service` structured data including an `Offer` with price and currency.

## Configuration

The `burrow::boarding` config element in the root page properties stores the business details used across the site:

| Field | Description |
|-------|-------------|
| `name` | Name of the pet hotel or day care |
| `street-address`, `postal-code`, `locality`, `country` | Address of the lodge, shown in the footer |
| `telephone` | Phone number, shown in the header and used by the call button |
| `email` | E-mail address for bookings and questions |
| `announcement` | Short note in the bar at the top of every page |
| `booking` | Page or link to the booking form, shown as button in the header and action bar |
| `webcam` | Link to the live pet cam, shown in the footer |
| `drop-off`, `pick-up` | Times owners can bring and collect their pets, shown in the footer |
| `price-range` | Price level, e.g. `€€` or `$$` |
| `notice` | Short note in the footer, e.g. vaccination requirements |
| `action-bar` | Show call and booking buttons at the bottom of the screen on phones |
| `hours` | Opening hours of the reception per day of the week |

The data is published as `LocalBusiness` structured data with a `ReserveAction` on every page.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2F2A26` | Body text color |
| `--pico-background-color` | `#FAF6EF` | Page background (oat) |
| `--pico-contrast` | `#17323A` | Deep petrol for headlines and dark sections |
| `--pico-primary` | `#1F6B63` | Primary accent (spruce) for buttons, links and prices |
| `--pico-secondary` | `#F4B942` | Secondary accent (honey) for blobs, badges, paws and highlights |
| `--pico-border-radius` | `1.5rem` | Base border radius |
| `--pico-font-family-sans-serif` | `system-ui, -apple-system, 'Segoe UI', …` | Body font stack |
| `--pico-font-family-display` | `ui-rounded, 'SF Pro Rounded', 'Nunito', …` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, dark mode colors, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=burrow
```

The package includes `Database\Seeders\BurrowDemo` which builds the site of the fictional Hazel & Hound pet lodge in Munich with a home page featuring the suites, services and guest reviews, a boarding page with dog suites, the cat hotel, a day plan, extras and a booking form, a day care page with prices, the puppy club and a trial day form, and a visit page with the team, the grounds and a map.

Without `--tenant`, the demo is created for the `burrow` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration, boarding config and suites element schema
├── database/seeders/    BurrowDemo seeder
├── lang/                Frontend translations
├── src/
│   └── BurrowServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/burrow/
│   ├── cms.css          Tokens, header, typography, buttons, footer and action bar
│   ├── cms-lazy.css     Footer content, search and other below-the-fold styles
│   ├── suites.css       Rooms and suites
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── hero.blade.php   Split hero with collage
    ├── suites.blade.php Rooms and suites
    └── layouts/
        └── main.blade.php
```

## License

MIT
