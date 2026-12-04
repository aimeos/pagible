# Pagible Search

Full-text search engine for [PagibleAI CMS](https://pagible.com) using Laravel Scout. Supports SQLite FTS5, MySQL and MariaDB FULLTEXT, PostgreSQL tsvector, and SQL Server CONTAINSTABLE. Other databases and search terms in scripts without word boundaries (Chinese, Japanese, Korean, Thai) use a `LIKE` substring search instead.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

The search index is stored in the `cms_index` table of the CMS database connection, so run the migrations after installation:

```bash
php artisan migrate
```

## Usage

The search index is used by:

- the frontend search at `GET cmsapi/search` of the theme package (see [Public endpoints](../theme/README.md#public-endpoints))
- the search filters of the page, element and file lists in the admin panel and the GraphQL API
- the `search-pages`, `search-elements` and `search-files` MCP tools

The frontend search accepts the search term `q` (at least `cms.theme.min-search` characters set by `CMS_SEARCH_MIN`, 1 to 10 and 2 by default, and up to 200), the page size `size` (5 to 100, default 25) and the `locale` of the pages (default: current locale). It's limited by the `cms-search` rate limiter to 60 requests per minute and IP address.

## Configuration

This package uses Laravel Scout configuration (`config/scout.php`). The installer sets the default driver to `cms` and enables soft deletes.

If `scout.queue` is enabled (`SCOUT_QUEUE=true`), pages, elements and files are indexed by queued jobs after they have been changed, otherwise during the request. Enable it in production and run a queue worker, see [Queue and scheduler](../core/README.md#queue-and-scheduler).

Instead of the `cms` driver, external Scout engines like Meilisearch, Typesense or Algolia can be used. They need the `langs`, `langs_trashed`, `lang`, `stale` and `editor` fields as filterable attributes of the page index, see [Search index](../core/README.md#search-index).

## Commands

### cms:install:search

Installs the Pagible Search package.

```bash
php artisan cms:install:search
```

Publishes the Laravel Scout config and sets the default driver to `cms` with soft delete support enabled.

### cms:index

Rebuilds the full-text search index for all pages, elements, and files.

```bash
php artisan cms:index
```

Processes all records (including trashed) in chunks, updating the search index. Run it after importing content directly into the database. Pages, elements and files saved through the CMS are indexed automatically.

## License

[MIT](LICENSE)
