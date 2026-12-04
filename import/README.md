# Pagible Import

CMS importers for [PagibleAI CMS](https://pagible.com). Import content from
TYPO3, WordPress, Statamic, Drupal and Joomla installations.

For installation, use:

```bash
composer require aimeos/pagible-import
```

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

**Caution:** The importers are all beta. Back up your data before using them and use
them at your own risk!

## Contents

- [Requirements](#requirements)
- [Overview](#overview)
  - [Re-importing](#re-importing)
- [cms:t3-import](#cmst3-import) (TYPO3)
- [cms:wp-import](#cmswp-import) (WordPress)
- [cms:statamic-import](#cmsstatamic-import) (Statamic)
- [cms:drupal-import](#cmsdrupal-import) (Drupal)
- [cms:joomla-import](#cmsjoomla-import) (Joomla)
- [License](#license)

## Requirements

- PHP 8.2 or newer
- `aimeos/pagible-core` installed and migrated, e.g. by `php artisan cms:install` of the full package or `php artisan cms:install:core`
- The database of the source CMS reachable from the Pagible application and configured as Laravel database connection in `config/database.php`

The importers read the source database with the Laravel query builder, so the connection can use any database driver supported by Laravel which the source CMS was installed with. Running custom SQL fields with `--sql-fields` of the Joomla importer is only supported for MySQL, MariaDB, PostgreSQL and SQLite.

## Overview

| Source | Pages | Files | Redirects | Translations | Access restrictions | Meta data |
|--------|-------|-------|-----------|--------------|---------------------|-----------|
| TYPO3 | Page tree | Downloaded, local paths referenced | `sys_redirect` | Yes | No, restricted pages are disabled | SEO and social media fields |
| WordPress | Posts as blog articles, no WordPress pages | Uploads downloaded | Former slugs and permalinks | No | Private posts | Yoast SEO, Rank Math |
| Statamic | Collection entries | Referenced by URL | Redirect entries | Yes | No, protected entries are disabled | SEO Pro, `meta_*`/`og_*` fields |
| Drupal | Nodes | Referenced by URL | Redirect module | Yes | Node access grants | Metatag |
| Joomla | Articles, categories, menu items | Referenced by URL | Redirect component | Yes | No, restricted rows are disabled | Article, category and menu item settings |

Users and accounts aren't imported. Downloaded files are stored on the public disk
configured for Pagible (`cms.disks.public.name`), referenced files stay on the
source server and must remain available there.

Frontend access restrictions must be set up in Pagible before importing
restricted content, using `Access::using()` or one of the package adapters
described in the [core README](../core/README.md#access-catalog).
Without them, restricted Drupal nodes fail to import and private WordPress posts
become disabled pages.

The imported pages are published right away and are visible on the website as soon as the import is finished. Only scheduled content and newer Drupal draft revisions become pending page versions, which are published by `php artisan cms:publish` at their date. Use `--dry-run` first to see what would be imported and run the import in a staging installation or tenant (`--tenant`) before importing into the live site.

Only the TYPO3 and WordPress importers have a `--theme` option. For the other importers, set the theme of the imported root page in the Pagible admin panel afterwards.

### Re-importing

All importers can run again to update the pages of previous imports. The pages are identified by their URL and the `--editor` value, so use the same `--editor` value as before. Pages using the same URL which were created by another import or changed in Pagible since aren't overwritten and are reported instead. Pages of previous imports whose source records aren't imported any more, e.g. because they were deleted or unpublished, are disabled. The Drupal importer only reports them and moves them to the trash with `--prune`.

## cms:t3-import

Imports a TYPO3 page tree and its content into PagibleAI CMS. The importer
supports stock TYPO3 content and the content elements of the Bootstrap Package.
TYPO3 9 or newer is required because older versions don't store the URLs of
the pages.

### Command

```bash
php artisan cms:t3-import \
    --connection=typo3 \
    --domain=example.org \
    --theme=your-theme \
    --file-base=https://example.org/fileadmin
```

| Option | Default | Description |
|--------|---------|-------------|
| `--connection` | `typo3` | Database connection name for the TYPO3 database |
| `--domain` | Auto-detected | Domain name, optionally followed by its root page UID (e.g. `example.org:1`); repeatable |
| `--lang` | `en`, or the site default language with `--path` | Language code for imported content |
| `--tenant` | | Tenant ID for multi-tenant setups |
| `--editor` | `t3-import` | Editor name for imported records |
| `--theme` | | Pagible theme assigned to imported pages |
| `--file-base` | Domain `/fileadmin` URL | Base URL or local path for TYPO3 files |
| `--path` | | Path to the TYPO3 installation for the site configurations and local files, e.g. `/var/www/typo3` |
| `--group` | `main` | Element group of the content in a TYPO3 column, e.g. `1:sidebar`; repeatable |
| `--page` | | Import or update only this TYPO3 page UID; repeatable |
| `--since` | | Only import the pages changed since the date, e.g. `2026-01-31` |
| `--language` | From `sys_language` | TYPO3 language UID imported as translation, e.g. `1:de` or `2:fr:https://example.fr/`; repeatable |
| `--dry-run` | | Show selected pages without making changes |

Use `--page` to re-import individual pages for page tree with root UID "1":

```bash
php artisan cms:t3-import \
    --connection=typo3 \
    --domain=example.org:1 \
    --page=106
```

With `--since`, pages also count as changed if their content, files or content
source pages changed or became visible or expired since the date.

If `--file-base` is a URL, which is the default, the files are downloaded into
the Pagible file storage. If it's a local path, the files aren't copied and
Pagible references their path, so they must stay available there.

### TYPO3 Database Connection

Add a TYPO3 database connection to `config/database.php`:

```php
'typo3' => [
    'driver' => 'mysql',
    'host' => env('T3_DB_HOST', '127.0.0.1'),
    'database' => env('T3_DB_DATABASE', 'typo3'),
    'username' => env('T3_DB_USERNAME', 'root'),
    'password' => env('T3_DB_PASSWORD', ''),
],
```

### Site Configurations

With `--path`, the site configurations in `config/sites/*/config.yaml` (or
`typo3conf/sites/` in older versions) are read, which requires the Symfony YAML
component:

```bash
composer require symfony/yaml
```

Pages with a site configuration become root pages using the domain of the site
`base` or of the `baseVariants` entry for the production context. Bases using
environment variables like `%env(BASE)%` can't be resolved, use `--domain` for
them. The languages of the sites are used per site with their default language
as language of the pages unless `--lang` is given.

### Supported TYPO3 Content

The importer preserves page hierarchy, redirects, the column order of the
backend layouts stored in the database, shared content references and
referenced files. Content in columns which aren't part of the backend layout
isn't shown by TYPO3 and is skipped with a warning. Backend layouts defined in
PageTSconfig (`pagets__…`) aren't read, so the content of their pages is ordered
main column first, then by column. Content of EXT:container and gridelements
containers follows its container in the order of the container columns. It
converts:

- Stock header, text, text-with-image, text-and-media, image, HTML and shortcut elements
- Bullet lists to text (or HTML for definition lists)
- Tables to Pagible tables, links in cells are kept as Markdown links
- Uploads to file elements including the files of folder and static file
  collections in the configured sort order
- Linked images to HTML elements, because image elements can't contain links
- Bootstrap Package accordions and tabs to Pagible questions
- Bootstrap Package carousels (including small and fullscreen) to Pagible slideshows,
  or cards if the slides contain text
- Bootstrap Package galleries to Pagible slideshows, media elements to text with images
  and external media to embedded videos
- Bootstrap Package list groups to lists and quotes to quotes with their linked source
- Bootstrap Package CSV tables to Pagible tables, also from attached CSV files which stay attached to the page
- Bootstrap Package card groups and icon groups to Pagible cards including their icons and button links
- Bootstrap Package timelines to Pagible timelines

Headers, subheaders and dates are imported like fluid_styled_content renders
them. Links to TYPO3 content anchors like `#c123` point to the imported
elements and legacy link notations like `5` or `file:12` are resolved, while
links with other schemes than `http`, `https`, `mailto` and `tel` are dropped.
Image crop areas are applied to downloaded images and alternative texts or
captions become the file descriptions.

Plugins, forms, login forms and menus can't be imported and only their header
is kept. Unknown content types are imported with their heading, body text and
files only. Both are reported. Dividers, icons of Bootstrap Package icon sets
and files marked as missing in TYPO3 are skipped. Not imported are the sitemap
priority and change frequency, link targets of cards and quote sources, the
header position, the table footer setting, the layout and description settings
of uploads and file collections by category.

### Redirects

When the whole page tree is imported, the enabled and currently active redirects
of the TYPO3 redirects module (`sys_redirect`) become hidden pages below the
root page redirecting to their target. Regular expressions, redirects with query
parameters, redirects of the home page, unresolvable targets and redirects whose
URL is used by another page are skipped and reported. Redirects of previous
imports which were removed in TYPO3 since are disabled. The status code of the
redirects isn't imported, and imports with `--page` don't import redirects.

### Translations

Translated TYPO3 pages and their content become language variants of the
imported page, with the default language as source. The languages are read
from the `sys_language` table and can be added or overridden with `--language`:

```bash
php artisan cms:t3-import \
    --domain=example.org \
    --language=1:de \
    --language=2:fr:https://example.fr/
```

The value consists of the TYPO3 language UID, the language code and an optional
URL if the translations are on a separate domain. Otherwise, they are stored on
the domain of the source pages. The URLs of the translations are imported as
they are, without adding a language prefix. Translations whose URL is already
used by another page, like a translated root page with the slug `/` on the same
domain, are skipped with a warning, as are translations in languages without a
code.

Translations whose elements don't match the source elements are marked as
"Needs update", so they can be translated again from the source.

Links to other pages in translated content point to their translations, or to
the page in the fallback or default language if the linked page isn't
translated. Like in TYPO3, the `l18n_cfg` settings of the pages are respected.

## cms:wp-import

Imports WordPress posts into PagibleAI CMS as blog article pages. WordPress pages
and other post types aren't imported.

```bash
php artisan cms:wp-import [options]
```

| Option | Default | Description |
|--------|---------|-------------|
| `--connection` | `wordpress` | Database connection name for the WordPress database |
| `--prefix` | `wp_` | Prefix of the WordPress tables (e.g. `wp_2_` for a multisite blog) |
| `--domain` | | Domain name for imported pages |
| `--lang` | | Language code for imported content, the language of the WordPress site or `en` by default |
| `--tenant` | | Tenant ID for multi-tenant setups |
| `--blog-path` | `blog` | URL path of the parent blog page |
| `--blog-name` | `Blog` | Name of the parent blog page |
| `--type` | `blog` | Page type for imported pages |
| `--theme` | | Pagible theme assigned to imported pages and the blog parent |
| `--media-url` | | Media base URL; repeatable, with the first replacing `wp-content/uploads` paths |
| `--editor` | `wp-import` | Editor name for imported records |
| `--index` | | Import the pages as indexable even if the WordPress site discourages search engines |
| `--role` | | WordPress role imported as access value of private posts with another name, e.g. `editor:staff`; the value must exist in the Pagible access catalog, roles without one are skipped; repeatable |
| `--since` | | Only import posts changed since the date (e.g. `2026-01-31`), the pages of the others are kept |
| `--dry-run` | | Show what would be imported without making changes |

Add the WordPress database to `config/database.php` and use `--prefix`
instead of a `prefix` setting for the connection:

```php
'wordpress' => [
    'driver' => 'mysql',
    'host' => env('WP_DB_HOST', '127.0.0.1'),
    'database' => env('WP_DB_DATABASE', 'wordpress'),
    'username' => env('WP_DB_USERNAME', 'root'),
    'password' => env('WP_DB_PASSWORD', ''),
],
```

Published, scheduled and private posts are imported. Scheduled posts are
published by `php artisan cms:publish` at their date, private posts are
restricted to the WordPress roles that can read them. If frontend access
restrictions aren't set up or none of the roles exists in the Pagible access
catalog, private posts become disabled pages instead. Re-imports update the
existing pages, pages of posts which aren't imported any more are disabled.

The importer converts Gutenberg blocks and classic content including images,
galleries, files, embeds, tables, code, buttons, reusable blocks and the
shortcodes of WordPress. Dynamic blocks like latest posts, query loops,
plugin shortcodes, forms and scripts are skipped and reported. Links to other
posts point to their pages, former slugs and permalinks become redirects. SEO
data of Yoast SEO and Rank Math is imported as meta data.

Media below `wp-content/uploads` or a `--media-url` base is downloaded into the
Pagible file storage, other media stays an external URL. Use `--media-url` if
the uploads are moved by `wp-config.php` constants or plugins.

## cms:statamic-import

Imports the entries of Statamic collections into PagibleAI CMS pages.

```bash
php artisan cms:statamic-import [options]
```

| Option | Default | Description |
|--------|---------|-------------|
| `--connection` | `statamic` | Database connection name for the Statamic database |
| `--domain` | | Domain name for the imported pages |
| `--lang` | | Language code for the imported pages, the language of the site or `en` by default |
| `--tenant` | | Tenant ID for multi-tenant setups |
| `--editor` | `statamic-import` | Editor name for imported records |
| `--file-base` | | Base URL of the assets for all containers (e.g. `https://example.com/assets`) or per container (e.g. `images=https://cdn.example.com/images`); repeatable |
| `--container` | | Asset container for asset values without container, the only container or `assets` by default |
| `--collections` | `pages` | Comma-separated list of Statamic collections to import |
| `--fields` | `body,content,article,text,page_builder,page_sections,blocks` | Comma-separated list of the entry fields containing the content |
| `--site` | | Statamic site handle to import, the first site or `default` by default |
| `--language` | | Statamic site imported as page translation, optionally with its language code and the URL of its own domain or its URL path (e.g. `de`, `de:de:/de/` or `fr:fr:https://example.fr/`); repeatable |
| `--since` | | Only import entries changed since the date (e.g. `2026-01-31`), the pages of the others are kept |
| `--dry-run` | | Show what would be imported without making changes |

The importer reads the database of the [Statamic Eloquent driver](https://github.com/statamic/eloquent-driver).
Sites storing their content in flat files must be migrated first with
`php please eloquent:import-entries`, for the routes, trees and settings of the
collections `php please eloquent:import-collections` and for the field settings
`php please eloquent:import-blueprints`. Add the database to `config/database.php`:

```php
'statamic' => [
    'driver' => 'mysql',
    'host' => env('STATAMIC_DB_HOST', '127.0.0.1'),
    'database' => env('STATAMIC_DB_DATABASE', 'statamic'),
    'username' => env('STATAMIC_DB_USERNAME', 'root'),
    'password' => env('STATAMIC_DB_PASSWORD', ''),
    // must match STATAMIC_ELOQUENT_PREFIX of the Statamic site
    'prefix' => env('STATAMIC_ELOQUENT_PREFIX', ''),
],
```

Without `--file-base`, the URLs of the assets are unknown and they aren't
imported.

Entries become pages with their Statamic URLs, structured collections keep the
order and hierarchy of their trees and mounted collections are imported below
their entry. Draft entries aren't imported, private and protected entries
become disabled pages and scheduled entries are published by `php artisan
cms:publish` at their date. Entries with a `redirect` field become redirect
pages. Re-imports update the existing pages, pages of entries which aren't
imported any more are disabled. Navigations, taxonomies, globals, forms and
revisions aren't imported.

The importer converts Bard, Replicator, Markdown, Text, Textarea, HTML, Table,
Code, Group, List, Array, Link, Video and Asset fields using the field settings
of the blueprints. Assets are referenced by their URL, links
to entries point to their pages. Grid fields and Antlers templates aren't
imported. SEO Pro data and `meta_*`/`og_*` fields become the meta data.

Localized entries of the sites given by `--language` become page translations.
The URL path of a site (e.g. `/de/`) prefixes the URLs of its translations.
For site URLs with an Antlers host like `https://{{ env:DE_HOST }}/`, pass the
domain with `--language=de:de:https://example.de/`. Translations whose URL is
already used by another page are skipped with a warning.

**Caution:** Pages of previous imports are disabled if their entries aren't
part of the current run. Use a different `--editor` value for each run if you
import collections in separate runs.

## cms:drupal-import

Imports the nodes of Drupal 7 or newer into PagibleAI CMS pages.

```bash
php artisan cms:drupal-import [options]
```

| Option | Default | Description |
|--------|---------|-------------|
| `--connection` | `drupal` | Database connection name for the Drupal 7 or newer database |
| `--domain` | | Domain name for the imported pages |
| `--drupal-domain` | | Machine name or ID of the Domain Access domain whose nodes are imported, import each domain separately with its own `--domain` |
| `--lang` | `en` | Language code for the imported pages |
| `--tenant` | | Tenant ID for multi-tenant setups |
| `--editor` | `drupal-import` | Editor name for imported records |
| `--file-base` | | Base URL for Drupal files (e.g. `https://example.com/sites/default/files`) |
| `--types` | `page,article,book` | Comma-separated list of Drupal content types to import |
| `--menu` | `main` (`main-menu` for Drupal 7) | Machine name of the Drupal menu used for the page hierarchy |
| `--language` | | Drupal language code imported as page translation with its code and optional URL of a separate domain (e.g. `de:de` or `fr:fr:https://example.fr/`); repeatable |
| `--unpublished` | | Import unpublished nodes and translations as disabled pages |
| `--node-redirects` | | Create redirects from the `/node/{nid}` paths to the imported pages |
| `--role` | | Drupal role imported as page access value with another name (e.g. `premium_member:premium`); the value must exist in the Pagible access catalog, otherwise the restricted nodes fail to import; repeatable |
| `--prune` | | Move the pages, translations, shared elements and files of previous imports which were not updated to the trash, use the same options as before |
| `--since` | | Only render the nodes changed since the date (e.g. `2026-01-31`), the pages of the others are kept as imported before; can't be used with `--prune` |
| `--terms` | | Comma-separated list of Drupal vocabularies whose terms with URL alias are imported as hidden pages listing their newest 100 nodes |
| `--dry-run` | | Show what would be imported without making changes |

Add the Drupal database to `config/database.php`:

```php
'drupal' => [
    'driver' => 'mysql',
    'host' => env('DRUPAL_DB_HOST', '127.0.0.1'),
    'database' => env('DRUPAL_DB_DATABASE', 'drupal'),
    'username' => env('DRUPAL_DB_USERNAME', 'root'),
    'password' => env('DRUPAL_DB_PASSWORD', ''),
],
```

Without `--file-base`, the imported files keep relative URLs which browsers
can't load from the Pagible site.

The page hierarchy is taken from the menu, the book outlines and the URL
aliases. Menu links to other targets become redirect pages and menu links to
Views pages become disabled placeholder pages, whose content must be added in
Pagible. The front page node is imported into the root page if the import
created the root page, otherwise it's imported as normal page with a warning.

The fields of the nodes, paragraphs, media and custom blocks are rendered as
content elements, including the filters of the text formats and the media and
entities embedded into the texts. Custom blocks of the theme regions and the
ones referenced by fields become shared elements. Meta data is imported from
the Metatag module, the body summary and the taxonomy terms. In Drupal 7,
translations of the Content Translation and Entity Translation modules are
supported and field collections become paragraphs.

The redirects of the Redirect module and, with `--node-redirects`, the
`/node/{nid}` paths become hidden redirect pages. The access values of the
pages are taken from the view grants of the node access modules. This requires
frontend access restrictions in Pagible, otherwise restricted nodes fail to
import, and pages of restricted nodes which failed to import are disabled.
Newer draft revisions and scheduled publications become pending page versions,
which are published by `php artisan cms:publish` at their date.

Translations in the languages given by `--language` become language variants
of the imported pages. If Drupal detects the language by the URL path, its
prefix is added to the URLs of the translations unless the language has its
own domain. Translations in unknown languages are skipped with a warning.

Sites using the Domain Access module are imported into one site unless the
domains are imported separately with `--drupal-domain` and `--domain`. Pages,
translations and shared elements of previous imports which weren't updated by
the import are reported and only moved to the trash with `--prune`.

## cms:joomla-import

Imports Joomla articles, categories and menu items into PagibleAI CMS pages.

```bash
php artisan cms:joomla-import [options]
```

| Option | Default | Description |
|--------|---------|-------------|
| `--connection` | `joomla` | Database connection name for the Joomla database |
| `--domain` | | Domain name for the imported pages |
| `--lang` | `en` | Language code for the imported pages |
| `--tenant` | | Tenant ID for multi-tenant setups |
| `--editor` | `joomla-import` | Editor name for imported records |
| `--file-base` | | Base URL for Joomla files (e.g. `https://example.com`) |
| `--prefix` | `#__` (no prefix) | Joomla database table prefix, e.g. `jos_` |
| `--menu` | `mainmenu` | Menu type used for the page hierarchy |
| `--language` | | Joomla language tag imported as page translation with its code and optional URL of a separate domain (e.g. `de-DE:de` or `fr-FR:fr:https://example.fr/`); repeatable |
| `--suffix` | | Joomla adds `.html` to the URLs (the `sef_suffix` setting), the suffix is removed from the URLs of the redirects |
| `--timezone` | UTC | Time zone of the Joomla site (the `offset` setting) the dates of calendar fields are shown in (e.g. `Europe/Berlin`) |
| `--since` | | Only import the articles changed since the date (e.g. `2026-01-31`) including their translations, the pages of the others are kept as imported before |
| `--sql-fields` | | Run the queries of custom SQL fields to show the option texts of their values instead of the stored values |
| `--dry-run` | | Show what would be imported without making changes |

Add the Joomla database to `config/database.php` and pass the table prefix of
the Joomla site (`$dbprefix` in its `configuration.php`) with `--prefix`, e.g.
`--prefix=jos_`. The default `#__` means no prefix and a `prefix` setting of the
connection is added in front of the `--prefix` value:

```php
'joomla' => [
    'driver' => 'mysql',
    'host' => env('JOOMLA_DB_HOST', '127.0.0.1'),
    'database' => env('JOOMLA_DB_DATABASE', 'joomla'),
    'username' => env('JOOMLA_DB_USERNAME', 'root'),
    'password' => env('JOOMLA_DB_PASSWORD', ''),
],
```

Without `--file-base`, the imported files keep relative URLs which browsers
can't load from the Pagible site.

The home menu item is imported into the root page and the menu items of the
imported menu become pages. Categories without menu item become folder pages
and the articles are imported below the pages of their categories. Rows guests
can't see because of their access levels or publishing dates are imported as
disabled pages, because Pagible can't restrict them to the Joomla users or
publish them at that time. Pages of previous imports whose Joomla articles,
categories or menu items aren't imported any more, e.g. because they were
deleted, trashed or unpublished, are disabled.

The article texts and category descriptions are converted to content elements
like Joomla renders them, including the content plugins, module shortcodes,
custom fields, tags and the links of the "Images and Links" tab. Embedded
iframes like videos or maps are kept and links to Joomla pages point to the
imported pages. The redirects of the Joomla "Redirect" component become hidden
link pages below the root page.

Associated articles, categories and menu items in the languages given by
`--language` become translations of the imported pages.

Custom fields of the "SQL" type show their stored values unless `--sql-fields` is given. With `--sql-fields`, the queries of the fields are run on the Joomla database. They are written by the Joomla administrators, so use a separate read-only database user and connection for the Joomla database (e.g. without the `FILE` privilege on MySQL). If the queries can't be run safely, the stored values are shown with a warning.

The `--since` date is in the `--timezone` of the Joomla site. Changes of menu
item options or modules and articles whose import failed before need an import
without `--since`.

## License

[MIT](LICENSE)
