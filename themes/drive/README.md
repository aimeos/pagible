# Drive Theme

Modern car dealer and showroom design in graphite, warm off-white and signal orange with tight sans-serif headlines, full bleed car photography, a vehicle inventory with specs, prices and monthly rates, and test drive booking for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-drive
php artisan vendor:publish --tag=cms-theme
```

Select *Drive* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: A modern showroom with large car photos on dark tiles, sharp cards with small radii, uppercase labels, short orange lines above headlines and alternating off-white and light grey sections
- **Palette**: Off-white (`#F4F4F1`), ink (`#0B0D10`), graphite text (`#2A2E35`) and signal orange (`#FF4D1A`); dark mode turns into a night showroom on near black with brighter orange accents
- **Typography**: Tight, heavy display sans with negative letter spacing for headlines and a neutral sans for the text, system fonts only
- **Header**: Announcement bar, ink header bar with uppercase menu links, an orange underline on the active page and an orange "Book a test drive" button
- **Elements**: Full bleed dark hero with zooming background photo or a split hero with the photo bleeding to the screen edge, vehicle inventory cards with specs chips and monthly rates, dark photo tiles for cards, numbered text cards, ink call to action with diagonal stripes, ink pricing highlight with an orange edge, spec sheet tables, square timeline markers and an ink footer with brands and opening hours
- **Mobile**: Stacked hero, single column inventory and a sticky call and test drive bar at the bottom of the screen
- **Motion**: Card lifts and image zooms only with `prefers-reduced-motion: no-preference`
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, inventory, financing, service and visit pages |
| `docs` | Information pages like warranty terms or delivery conditions |
| `blog` | News, new arrivals and buying guides |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `drive::vehicles` | Vehicle inventory with photo, specs, price, previous price, monthly rate, badge and availability status |

The `drive::vehicles` element renders a subtitle, title and intro text followed by a list of vehicles. Each vehicle has a photo, name, trim, year, mileage, fuel type, transmission, power, price, optional previous price, monthly rate, badge (e.g. "Just arrived"), status (available, reserved or sold), link and button text. Reserved and sold vehicles show a status label instead of the badge, sold vehicles are greyed out, and vehicles without name or numeric price are skipped. The `grid` layout shows equal cards, the `feature` layout makes the first vehicle a large tile spanning two rows and columns and the `list` layout shows the photo next to the details. Mileage is shown in kilometres or miles. All vehicles are also published as `ItemList` of `Car` structured data including model year, mileage, fuel, transmission, price, condition and availability.

## Configuration

The `drive::dealer` config element in the root page properties stores the business details used across the site:

| Field | Description |
|-------|-------------|
| `name` | Name of the dealership |
| `street-address`, `postal-code`, `locality`, `country` | Address of the showroom, shown in the footer |
| `telephone` | Phone number, shown in the header and used by the call button |
| `email` | E-mail address for sales and service requests |
| `announcement` | Short note in the bar at the top of every page |
| `booking` | Page or link to book a test drive, shown as button in the header and action bar |
| `brands` | Comma separated list of brands you sell or service, shown in the footer |
| `price-range` | Price level, e.g. `€€€` or `$$$` |
| `notice` | Short note in the footer, e.g. workshop hours |
| `action-bar` | Show call and test drive buttons at the bottom of the screen on phones |
| `hours` | Opening hours per day of the week |

The data is published as `AutoDealer` structured data with its brands and a `ReserveAction` for test drives on every page.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2A2E35` | Body text color |
| `--pico-background-color` | `#F4F4F1` | Page background (off-white) |
| `--pico-contrast` | `#0B0D10` | Ink for headlines and dark sections |
| `--pico-primary` | `#C2360A` | Primary accent for links and text on light backgrounds |
| `--pico-primary-background` | `#FF4D1A` | Signal orange for buttons, badges and lines |
| `--pico-secondary-background` | `#E4E4DF` | Light grey for secondary buttons |
| `--pico-border-radius` | `0.5rem` | Base border radius |
| `--pico-font-family-sans-serif` | `Inter, 'Segoe UI Variable Text', …` | Body font stack |
| `--pico-font-family-display` | `'SF Pro Display', 'Segoe UI Variable Display', …` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, dark mode colors, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=drive
```

The package includes `Database\Seeders\DriveDemo` which builds the site of the fictional Halden Automobile dealership in Munich with a home page featuring new arrivals, an inventory page with sports cars, SUVs and electric cars, a financing page with plans, example rates and a trade-in form, a service page for the workshop and a visit page with a map and test drive booking.

Without `--tenant`, the demo is created for the `drive` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration, dealer config and vehicles element schema
├── database/seeders/    DriveDemo seeder
├── lang/                Frontend translations
├── src/
│   └── DriveServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/drive/
│   ├── cms.css          Tokens, header, typography, buttons, footer and action bar
│   ├── cms-lazy.css     Footer content, search and other below-the-fold styles
│   ├── vehicles.css     Vehicle inventory
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── hero.blade.php     Background and split hero
    ├── vehicles.blade.php Vehicle inventory
    └── layouts/
        └── main.blade.php
```

## License

MIT
