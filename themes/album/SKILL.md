---
name: album
description: Bookbinder design for private photo books and family albums with warm paper, clothbound book shelves, browsable two page spreads, chapter openers, private notices with wax seal and invite only pages.
license: MIT
metadata:
  author: Aimeos
---

# Album Theme Design System

## Direction

Make the site feel like the family album shelf at home: warm paper, clothbound books, gilt details and photos treated as prints. Lead with the shelf of books, then let each book be read page by page with chapters, the occasional letter and an album of all photos. Use real family photos in natural light with a consistent look per book; prefer portrait or 4:5 photos for book pages and covers and a mix of formats on album pages. Avoid stock photos, heavy filters, collages, text on photos and anything the people in the photos wouldn't want to be public.

## Foundations

- Use only the markup and classes supplied by `./theme/views/` and the theme's own `shelf`, `book`, `chapter`, `invite` and `gallery` elements.
- Use the book serif fonts of the theme (italic display headings, serif body, small caps for labels and counters) and the existing `--pico-*` variables.
- Keep page content within a `1320px` maximum width, chapter openers and notices narrow and notes in a reading column.
- Use warm paper (`#F5F0E6`), ink brown (`#2B2520`) for text, oxblood (`#7B2D26`) for links, buttons and covers and gilt (`#B48A4A`) only for photo corners, seals, fleurons and hairlines.
- Use paper shadows below prints and books, soft `0.25rem` corners and the gold fleuron below section headings.

## Components

- Shelf: the home page shows a `album::shelf` that lists the subpages containing a `album::book` below its `parent-page` (the subpages of its own page if empty). Covers use the page name, the chapter photo and date and count the pages of the `album::book` elements. Books without photos are hidden and the cover follows the `order` of the photo list. Set a different `color` in each book element, use the `shelf` layout for up to eight books and `grid` for larger collections.
- Book pages: one subpage of the shelf page per photo book with a `album::chapter` opener (title, date, place, a short story), a `album::book` with eight to forty pages in reading order and a `album::gallery` with the `album` layout for the remaining photos; its `book` switch (on by default) adds the book photos. The chapter shows the position on the shelf ("Book 3") as label. Put photos without special layout or caption into the `files` field of the book, each becomes a page after the `pages` (first and last page full bleed, the others framed); set `order` to `name` to sort them by file name. The chapter `title` and `file` fall back to the page name and the first book photo. Start and end books with a full bleed photo, use framed photos for most pages and a text page for letters, poems or the story of a day. Write file descriptions, they are the captions and alt texts.
- Chapters: split long books into several chapter and book pairs, e.g. one per day of a trip.
- Gallery: use `album` for prints with photo corners, `masonry` for mixed formats and `justified` for many photos in rows.
- Private notice: a `album::invite` explains who can see the books and links to the access request page (without buttons, it uses the `request` link of the owner config or a mail link to its `email`); enable the login button if the site has a login page.
- Access page: a notice, a short text on how to ask for an invitation, a `contact` form and questions about privacy.
- Notes: `blog` pages below the notes page with an article, text and a few photos about the stories behind the books.
- Footer: book and legal links; the layout adds the wax seal, owner name, tagline, privacy note, email address and the invitation link from the owner config below it.
- Album owner: the `owner` config fills the seal monogram, footer and the "Request access" link in the header.

## Access

- Restrict private books with the access settings of their pages, the shelf shows the lock tag for restricted book pages automatically.
- Restrictions are per page and not inherited: new pages start public even below a restricted page, so restrict every new book page (or reapply the parent restriction to all subpages). Editors see a "Public" note in the chapter opener of unrestricted books.
- Restrictions need a configured access catalog (`Access::using()` or the Spatie, Bouncer or Laratrust adapter); an empty restriction value only requires a login.
- Restricted pages get the private ribbon and `noindex`; keep their cover photos on the public shelf free of anything private or use a neutral photo.

## Accessibility

- Preserve the skip link, semantic headings, visible `:focus-visible` outline, the keyboard controls, page counter and full screen button of the photo book and the keyboard controls of the gallery lightbox.
- Maintain WCAG 2.2 AA contrast for text and controls, also for captions on full bleed photos.
- Add descriptions to every photo; they are the alt texts and captions.
- Keep controls at least `2.5rem` high.

## Content

Write warmly and personally in the first person plural as the family, and address the reader as "you". Name people, places, dates and small details of the day. Don't use phrases like "memories that last forever", "cherished moments" or "unforgettable" without a concrete story behind them, and only publish photos the people in them agreed to share.
