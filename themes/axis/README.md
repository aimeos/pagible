# Axis Theme

Calm architecture studio design in the Swiss style with warm paper and charcoal surfaces, hairline rules, mono annotation labels, a Corten accent, a project portfolio with fact sheets, typology filters and a drawing-list index for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-axis
php artisan vendor:publish --tag=cms-theme
```

Select *Axis* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: A quiet studio monograph with large light headlines, generous white space, sharp corners, full-width hairline rules above sections and small uppercase mono labels like annotations on a drawing
- **Palette**: Warm paper (`#F3F1EC`), charcoal text (`#2E2C29`), ink (`#161616`) and a Corten accent (`#B4492A`); dark mode turns into a charcoal drawing board with a warmer, brighter Corten
- **Typography**: Light Helvetica-style display headlines, a neutral sans for the text and a monospace for labels, captions and numbers, system fonts only
- **Header**: Sticky paper bar with a hairline rule, a quiet menu and an outlined "Start a project" button from the studio config
- **Elements**: Plate hero with the photo below the headline or a full-bleed photo hero, project portfolio as image grid, featured project or numbered index with a floating preview, project pages with a plate photo, fact sheet and alternating photo sequence, numbered cards, ruled lists, the highlighted pricing plan on ink and an ink footer with the studio address, contact and office hours
- **Mobile**: Single column layouts, index rows show location and typology below the name and the fact sheet sits above the text
- **Motion**: Image zooms, the index preview and card hovers only with `prefers-reduced-motion: no-preference`
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, projects, studio, services and contact pages |
| `docs` | Information pages like fee structures or planning guides |
| `blog` | News, competitions and essays |
| `project` | Project detail pages, usually hidden pages below the projects page |

## Theme Content Elements

| Type | Description |
|------|-------------|
| `axis::project` | Project details with plate photo, fact sheet, description, photo sequence, credits and enquiry button |
| `axis::projects` | Project portfolio listing the project detail pages as grid, feature or index with optional typology filters |

Each project is a page of type `project` with one `axis::project` element. It stores the photos, name, lead, location, year, typology (residential, culture & education, office & commercial, public & civic, interior, landscape & urban design), floor area, client, status (completed, under construction, competition, concept), award, description, further facts as name/value pairs, team and photographer. The detail page shows typology and year above the name, the first photo as a full-width plate with the award, a fact sheet next to the description, the other photos in alternating full and paired rows with their descriptions as captions, the credits and a "Start a project" button to the enquiry link. It's published as `CreativeWork` structured data with location, studio, team members, award and status. Create the project pages as hidden pages below the projects page, so they don't show up in the navigation but the breadcrumb leads back to the portfolio.

The `axis::projects` element renders a subtitle, title and intro text followed by the project pages below the selected parent page (or all project pages of the domain), sorted by page tree order, newest or oldest year and paginated by the configured limit; the pagination loads the next page without a page reload (the slideshow of the `feature` layout has no pagination). Projects without name are skipped and projects without year are listed last. With `filters` enabled, visitors can filter by typology; only typologies used by the listed projects are offered, each with its number of projects, and filters can be linked directly, e.g. `/projects?typology=residential#<element id>`. The `grid` layout shows three columns of photos with ruled captions, `feature` shows the projects up to the limit as a full-width slideshow with previous/next arrows, and `index` shows numbered rows with location, typology and year and a floating photo preview on hover. The listed projects are also published as `ItemList` structured data. Editors see the latest drafts of the project pages in the preview.

## Configuration

The `axis::studio` config element in the root page properties stores the studio details used across the site:

| Field | Description |
|-------|-------------|
| `name` | Name of the architecture studio |
| `street-address`, `postal-code`, `locality`, `country` | Address of the studio, shown in the footer |
| `telephone` | Phone number, shown in the footer |
| `email` | E-mail address for project enquiries |
| `enquiry` | Page or link to the contact form, shown as "Start a project" button in the header and on project pages |
| `founded` | Year the studio was founded, used for the copyright years |
| `notice` | Short note in the footer, e.g. chamber membership or visits by appointment |
| `hours` | Office hours per day of the week |

The data is published as `ProfessionalService` structured data with address, office hours and founding date on every page.

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2E2C29` | Body text color (charcoal) |
| `--pico-background-color` | `#F3F1EC` | Page background (warm paper) |
| `--pico-contrast` | `#161616` | Ink for headlines, rules and dark sections |
| `--pico-primary` | `#A13F1D` | Corten for links and text on light backgrounds |
| `--pico-primary-background` | `#B4492A` | Corten for buttons, badges and highlights |
| `--pico-secondary-background` | `#E6E2DA` | Light stone for secondary buttons |
| `--pico-border-radius` | `0` | Base border radius, sharp corners |
| `--pico-font-family-sans-serif` | `'Helvetica Neue', Helvetica, Inter, …` | Body font stack |
| `--pico-font-family-display` | `'Helvetica Neue', Helvetica, Inter, …` | Headline font stack |

Further `--pico-*` variables (hover colors, selection color, breadcrumb divider, dark mode colors, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=axis
```

The package includes `Database\Seeders\AxisDemo` which builds the site of the fictional Lenz Halvorsen Architects in Hamburg with a home page featuring selected projects, a projects page with typology filters and ten project pages for houses, housing, a library, an office building, a fire station, a school competition and an interior, a studio page with figures and milestones, a services page with the work stages and fees and a contact page with a map and enquiry form.

Without `--tenant`, the demo is created for the `axis` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo).

## Structure

```
├── composer.json
├── schema.json          Theme configuration, studio config and project element schemas
├── database/seeders/    AxisDemo seeder
├── lang/                Frontend translations
├── src/
│   ├── Actions/Projects.php Loads, filters, sorts and paginates the project pages
│   └── AxisServiceProvider.php
├── public/              CSS and admin translations published to public/vendor/cms/axis/
│   ├── cms.css          Tokens, header, typography, rules, buttons and footer
│   ├── cms-lazy.css     Footer content, search and other below-the-fold styles
│   ├── project.css      Project detail page
│   ├── projects.css     Project grid, feature, index, filters and pagination
│   ├── i18n/            Admin translations of the config and element fields
│   └── *.css            Content element and layout styles
└── views/
    ├── hero.blade.php     Plate and background hero
    ├── project.blade.php  Project detail page
    ├── project-item.blade.php Project in the portfolio
    ├── projects.blade.php Project portfolio with typology filters
    └── layouts/
        └── main.blade.php
```

## License

MIT
