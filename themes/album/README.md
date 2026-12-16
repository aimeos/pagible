# Album Theme

Bookbinder design for private photo books and family albums with clothbound book shelves, browsable two page spreads, chapter openers, album page galleries with photo corners, private notices with a wax seal and invite only pages for [PagibleAI CMS](https://pagible.com).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-themes-album
php artisan vendor:publish --tag=cms-theme
```

Select *Album* as **Theme** in the page properties of the root page; new subpages inherit it, existing pages can be switched with the bulk edit dialog.

## Design

- **Style**: A bound family album on warm paper: clothbound covers with a tipped-in photo standing on wooden shelf boards, an open book with paper pages on oxblood boards, folios and a gutter shadow, prints with gilt photo corners, small caps labels, a gold fleuron below headings, a "Private album" ribbon on restricted pages and a footer with a wax seal pressed with the family monogram
- **Colors**: Warm paper (#F5F0E6), ink brown (#2B2520), oxblood (#7B2D26) and gilt (#B48A4A); the dark mode uses a dark leather background (#14110F) with parchment text (#E3DACB) and gold (#D4A35F)
- **Typography**: Book serifs throughout, Iowan Old Style and Palatino for italic display headings and Charter, Cambria or Georgia for the text, with old style figures and small caps for labels and page counters
- **Borders**: Soft `0.25rem` corners, paper shadows below prints and books, gilt hairlines on notices and covers
- **CSS framework**: Pico CSS with `--pico-*` custom property overrides

## Page Types

| Type | Description |
|------|-------------|
| `page` | Home, photo book, access request and legal pages |
| `docs` | Documentation with sidebar navigation |
| `blog` | Notes and stories listed by the blog element, in a narrow reading column |

## Content Elements

| Element | Description |
|---------|-------------|
| Book shelf | Lists the subpages containing a photo book below a parent page (the page of the shelf if empty), like the blog element lists its articles. Each book is a clothbound cover with the chapter photo (or the first book photo) in the cover window, the page name as title, the chapter date as subtitle and the number of book pages, standing on shelf boards or in an even grid. The cloth color is set in the photo book element and alternates if empty, books with access restrictions get a gilt lock tag. Books without photos are left out, logged in editors see a note below the shelf for them and for an empty shelf |
| Photo book | Browsable book with full bleed photos, framed photos with captions and text pages, shown as two page spreads on wide screens and single pages on phones. Upload many photos at once in the Photos field to add them as pages: the first and last page are full bleed, the others framed and their file descriptions become the captions. Sort them by file name to keep camera and phone photos in the order they were taken. Turn the pages with buttons, swipes, arrow, Page Up/Down, Home and End keys, follow the page counter and progress line or read it in full screen |
| Chapter | Chapter opener with the position on the shelf as small caps label like "Book 3", italic title (the page name if empty), date, place, a short story and a print with gilt photo corners (the first book photo if empty). Logged in editors see a note on public books |
| Private notice | Card with a wax seal explaining who can see the books, with buttons, e.g. for requesting access (the request link of the owner settings if empty), and an optional login button |
| Gallery | Adds the photos of the photo books on the same page by default, so they don't need to be selected twice. Photos and videos as mounted prints on album pages with photo corners (default), in masonry columns or justified rows; each opens in a full screen lightbox with captions and arrow key navigation |

The bundled hero, article, blog, cards, contact, questions, timeline, testimonial, image-text and call to action elements are restyled to match.

## New Photo Books

The demo contains a disabled "New photo book" page with a chapter opener, a photo book and a gallery that adds the book photos. Copy it below the page with the shelf, rename it, upload your photos into the Photos field of the book and enable it. Title and photo of the chapter opener can stay empty, the page name and the first book photo are used then. The shelf shows it as soon as it is enabled, with the chapter photo and date on the cover and the number of book pages. If the owner name in the settings is empty, the footer uses the website title.

## Access Restrictions

Books can be made visible to invited guests only by restricting their pages in the access settings of the admin panel. Restricted pages show a "Private album" ribbon, are excluded from search engines with `noindex, nofollow` and redirect guests to the login page. Restricted book pages stay on the shelf with a lock tag, so keep their cover photos public and free of anything private.

Restrictions apply per page and new pages start public, also if they are added below a restricted page. To restrict several books at once, restrict their parent page and apply the setting to all subpages; do this again for every book added later. Logged in editors see a "Public" note in the chapter opener of every book without restriction, so a forgotten book is easy to spot.

Page restrictions require a configured access catalog, either one of the adapters for Spatie, Bouncer or Laratrust or your own callbacks with `Access::using()`. To only require a login without access values, configure an empty list in a service provider:

```php
use Aimeos\Cms\Access;

Access::using( fn() => [] );
```

See [frontend page access](../../core/README.md#frontend-page-access) for named access values and the adapters. Restricted pages are never cached as complete pages, private files are only delivered to visitors allowed to see their page.

## Album Owner

The **Album owner** settings in the page config fill the header and footer:

| Field | Description |
|-------|-------------|
| Name | Name of the family or person the photo books belong to |
| Tagline | Short line in the footer, e.g. "Our family albums since 1962" |
| Monogram | Up to three initials pressed into the wax seal, the first letter of the name is used if empty |
| Privacy note | Short note in the footer explaining who can see the private books |
| Email | Address for access requests and questions, linked in the footer |
| Request access link | Page where visitors can ask for an invitation, shown as "Request access" in the header and in the footer |

## Customization

Theme colors and properties can be customized in the admin panel:

| Property | Default | Description |
|----------|---------|-------------|
| `--pico-color` | `#2B2520` | Body text color |
| `--pico-background-color` | `#F5F0E6` | Page background |
| `--pico-contrast` | `#1F1A16` | Headings and solid buttons |
| `--pico-primary` | `#7B2D26` | Primary accent (oxblood) |
| `--pico-secondary` | `#6E6358` | Secondary accent (warm grey) |
| `--pico-border-radius` | `0.25rem` | Base border radius |
| `--pico-font-family-sans-serif` | `Charter, 'Bitstream Charter', 'Sitka Text', Cambria, Georgia, serif` | Text font stack |
| `--pico-font-family-display` | `'Iowan Old Style', 'Palatino Linotype', Palatino, 'Book Antiqua', Georgia, serif` | Headline font stack |

The dark mode colors are configured separately. Further `--pico-*` variables (hover colors, selection color, …) are available in the admin panel.

## Demo

```bash
php artisan cms:demo --theme=album
```

Without `--tenant`, the demo is created for the `album` tenant; use `--tenant=` on single-tenant sites. Seeding replaces all existing content of the tenant, see [cms:demo](../../theme/README.md#cmsdemo). The demo shows the photo books of the fictional Albers family with photos from Unsplash. If an access catalog is configured, "The wedding" and "Year one" are restricted to logged-in users, otherwise all books stay public.

## Structure

```
├── composer.json
├── schema.json          Theme, element and album owner configuration schema
├── database/seeders/    AlbumDemo seeder
├── lang/                Frontend translations
├── src/
│   └── AlbumServiceProvider.php
├── public/              CSS, JS and admin translations published to public/vendor/cms/album/
│   ├── cms.css          Base styles, header, private ribbon and footer
│   ├── book.js          Page turning, page counter and full screen mode of the photo book
│   ├── gallery.js       Gallery lightbox
│   ├── i18n/            Admin translations of the elements and config fields
│   └── *.css            Content element and layout styles
└── views/
    ├── book.blade.php
    ├── chapter.blade.php
    ├── gallery.blade.php
    ├── hero.blade.php
    ├── invite.blade.php
    ├── shelf.blade.php
    └── layouts/
        └── main.blade.php
```

## License

MIT
