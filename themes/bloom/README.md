# Bloom Theme

Romantic florist and flower shop design in cream, blush, rose and deep forest green with serif headlines, large product photos, arched images, petal shapes and seasonal offers with sale prices and stamp badges for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-bloom
php artisan vendor:publish --tag=cms-theme
```

Select *Bloom* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: A flower shop window with large, tall photos, soft rounded cards, arched and petal shaped images, alternating cream and blush sections and a small flower sprig as ornament
- **Palette**: Cream (`#FBF7F2`), blush (`#F2C9C4`), rose (`#A63D52`), forest green (`#1F3B2D`) and warm brown text (`#3D3431`); dark mode turns into a night garden with deep green and soft pink
- **Typography**: Old style serif headlines with italic rose accents and a clean humanist sans for the text
- **Header**: Announcement bar in forest green, sticky header with phone link, rounded menu pills and a rose "Order flowers" button
- **Elements**: Full height split hero with an arched photo on a blush offset arch, shown as a collage with round and petal shaped insets when two or three images are added, or a full width background photo behind a cream petal shaped text card, product offers with 4:5 photos, round rotated sale stamps and struck regular prices, arched image-text photos with a blush petal, blush call to action, forest pricing highlight and a forest footer with address and opening hours
- **Mobile**: Arched hero image above the text or the background photo behind the text card, full screen menu and a sticky call and order bar at the bottom of the screen
- **Motion**: Gentle image zooms only with `prefers-reduced-motion: no-preference`
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, shop, weddings and visit pages |
| `docs` | Information pages like delivery terms or flower care |
| `blog` | News, seasonal tips and wedding stories |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `bloom::offers` | Large product photos with prices, reduced prices, sale badges and an end date for seasonal offers |

The `bloom::offers` element renders a subtitle, title and intro text followed by a list of products. Each product has a photo, name, description, price, optional regular price, unit (e.g. "per stem"), badge (e.g. "−20%" or "New"), end date, link and button text. Reduced prices show the struck regular price next to the offer price, offers are hidden automatically after their end date and products without name or valid price are skipped. The `grid` layout shows equal tiles, the `feature` layout shows the first product as a large tile spanning two rows and columns. All products are also published as `ItemList` of `Product` structured data including price, currency and `priceValidUntil`.

## Configuration

The `bloom::florist` config element in the root page properties stores the business details used across the site:

| Field | Description |
|-------|-------------|
| `name` | Name of the flower shop |
| `street-address`, `postal-code`, `locality`, `country` | Address of the shop, shown in the footer |
| `telephone` | Phone number, shown in the header and used by the call button |
| `email` | E-mail address for orders, weddings and events |
| `announcement` | Short note in the bar at the top of every page |
| `order` | Page or link to the shop, shown as button in the header and action bar |
| `area` | Comma separated list of towns or districts you deliver to |
| `price-range` | Price level, e.g. `€€` or `$$` |
| `notice` | Short note in the footer, e.g. order deadlines for holidays |
| `action-bar` | Show call and order buttons at the bottom of the screen on phones |
| `hours` | Opening hours per day of the week |

The data is published as `Florist` structured data with an `OrderAction` on every page.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#3D3431` | Body text color |
| `--pico-background-color` | `#FBF7F2` | Page background (cream) |
| `--pico-contrast` | `#1F3B2D` | Forest green for headlines and dark sections |
| `--pico-primary` | `#A63D52` | Primary accent (rose) for buttons, links, prices and badges |
| `--pico-secondary` | `#F2C9C4` | Secondary accent (blush) for petals, sections and labels |
| `--pico-border-radius` | `1rem` | Base border radius |
| `--pico-font-family-sans-serif` | `'Avenir Next', Avenir, 'Segoe UI', …` | Body font stack |
| `--pico-font-family-display` | `'Iowan Old Style', 'Palatino Linotype', …` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, dark mode colors, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=bloom
```

The package includes `Database\Seeders\BloomDemo` which builds the site of the fictional Fern & Peony florist in Hamburg with a home page featuring the offers of the week, a shop page with bouquets, plants and delivery prices, a weddings and events page with packages and an inquiry form, and a visit page with the shop and a map.

Without `--tenant`, the demo is created for the `bloom` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration, florist config and offers element schema
├── database/seeders/    BloomDemo seeder
├── lang/                Frontend translations
├── src/
│   └── BloomServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/bloom/
│   ├── cms.css          Tokens, header, typography, buttons, footer and action bar
│   ├── cms-lazy.css     Footer content, search and other below-the-fold styles
│   ├── offers.css       Product offers
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── hero.blade.php   Split hero with arch and collage
    ├── offers.blade.php Product offers
    └── layouts/
        └── main.blade.php
```

## License

MIT
