# Pagible JSON:API

Read-only JSON:API server for [PagibleAI CMS](https://pagible.com) built on Laravel JSON:API.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

## Configuration

After installation, the configuration is available in `config/cms/jsonapi.php`:

| Option | Env Variable | Default | Description |
|--------|-------------|---------|-------------|
| `maxdepth` | `CMS_JSONAPI_MAXDEPTH` | `1` | Maximum depth of included relationships (e.g., 1 = `include=children`, 2 = `include=children,children.children`) |
| `watch` | `CMS_JSONAPI_WATCH` | `false` | Writes each request to the audit log if `cms.watch.channel` is configured too |

## Endpoints

| Endpoint | Description |
|----------|-------------|
| `GET /cms/pages` | List of pages |
| `GET /cms/pages/{id}` | Single page by its ID |
| `GET /cms/schema` | JSON Schema of the content definitions |

All endpoints use the `cms-jsonapi` rate limiter, which allows 60 requests per minute and IP address.

Without a filter, `/cms/pages` returns the root pages only. Use the filters to fetch other pages:

| Filter | Description |
|--------|-------------|
| `filter[domain]` | Pages of the domain |
| `filter[tag]` | Pages with the tag |
| `filter[path]` | Page by its URL path in any language |
| `filter[lang]` | Pages in the language |
| `filter[id]` | Pages by their IDs |

Related pages can be added by `include`:

| Include | Description |
|---------|-------------|
| `parent` | Parent page |
| `ancestors` | All parent pages up to the root page |
| `children` | Direct sub-pages |
| `menu` | Navigation tree of the top-level page the page belongs to |
| `subtree` | Navigation tree below the page, limited to `cms.navdepth` levels |

Pages have these attributes:

| Attribute | Description |
|-----------|-------------|
| `parent_id` | ID of the parent page or `null` for root pages |
| `lang` | Language of the page |
| `path` | URL path of the page |
| `domain` | Domain of the page |
| `name` | Short page name for menus |
| `title` | Page title |
| `theme` | Theme name assigned to the page |
| `type` | Page type for using different theme templates |
| `to` | Path or URL the browser is redirected to, if not empty |
| `has` | Number of descendant pages |
| `cache` | Cache lifetime in minutes |
| `createdAt`, `updatedAt` | Creation and last modification date |
| `meta` | Meta data like the description, with referenced files |
| `config` | Page configuration, with referenced files |
| `content` | Content elements, with shared elements and referenced files resolved |
| `variants` | Language variants of the page with their `lang`, `path`, `domain` and `url` |

Referenced files contain no `meta` values because extensions can store internal data there, e.g. where a photo was taken.

Lists are paginated by `page[number]` and `page[size]` (both up to 100) and sparse fieldsets reduce the response, e.g. `fields[pages]=title,path`. Example fetching a page by its path with its child pages:

```bash
curl -g -H 'Accept: application/vnd.api+json' \
  'https://example.com/cms/pages?filter[path]=blog&filter[lang]=en&include=children&fields[pages]=title,path,content'
```

The API has no login of its own and its routes don't start a session, so requests are anonymous unless the default Laravel guard of your application resolves the user from the request, e.g. a token-based guard. Anonymous clients only get pages with public access. For authenticated users, the API also returns pages available to all signed-in users or to their access values (see [Frontend page access](../core/README.md#frontend-page-access)), and users with the `page:view` [permission](../core/README.md#permissions) get the latest drafts instead of the published versions. These rules apply to lists, single pages and included pages.

## Content schema

`GET /cms/schema` returns the registered content, meta, and configuration definitions as a [JSON Schema Draft 2020-12](https://json-schema.org/draft/2020-12) document. Composer extensions and tenant themes are included automatically. The response uses the `application/schema+json` media type. The schema includes standard formats, defaults, annotations, and constraints.

## Commands

### cms:install:jsonapi

Installs the Pagible JSON:API package.

```bash
php artisan cms:install:jsonapi
```

Publishes the Laravel JSON:API config, registers the CMS server, and adds the JSON:API exception handler to `bootstrap/app.php`.

## License

[MIT](LICENSE)
