# Pagible GraphQL

GraphQL API for [PagibleAI CMS](https://pagible.com) built on Lighthouse. Provides full CRUD for pages, elements, and files.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

## Configuration

GraphQL-specific configuration is available in `config/cms/graphql.php`:

| Option | Env Variable | Default | Description |
|--------|-------------|---------|-------------|
| `maxdepth` | `CMS_GRAPHQL_MAXDEPTH` | `15` | Maximum query nesting depth |
| `maxcomplexity` | `CMS_GRAPHQL_MAXCOMPLEXITY` | `10000` | Maximum query complexity score |

Both limits are only applied if `lighthouse.security.max_query_depth` and `lighthouse.security.max_query_complexity` aren't already set in `config/lighthouse.php`, so values configured there take precedence.

The upload policy is shared by every CMS interface and configured through `upload.filesize` and `upload.mimetypes` in `config/cms.php`.

## Endpoint and authentication

The API is served by Lighthouse at `/graphql`. The installer adds the session, cookie and CSRF middleware to `config/lighthouse.php`, so clients authenticate with the Laravel session and must send the CSRF token like other Laravel forms:

```graphql
mutation {
  cmsLogin(email: "editor@example.com", password: "secret") { email }
}
```

`me` returns the authenticated user with its CMS roles and permissions and `cmsLogout` ends the session. Introspection is disabled unless `APP_DEBUG` is enabled.

These rate limiters are used:

| Limiter | Limit | Used by |
|---------|-------|---------|
| `cms-graphql` | 120 requests per minute and user | All queries and mutations except `cmsLogin`, `cmsLogout` and `copyPage` |
| `cms-login` | 10 requests per minute and IP address | `cmsLogin` |
| `cms-copy` | 10 requests per minute and user | `copyPage`, registered by the core package |

## Operations

Except for the current user operations, all queries and mutations require the matching CMS [permission](../core/README.md#permissions), e.g. `page:view` for `pages` or `page:publish` for `pubPage`. The AI and metrics packages add their own operations.

| Area | Queries | Mutations |
|------|---------|-----------|
| Pages | `page`, `pages` | `addPage`, `savePage`, `bulkPage`, `copyPage`, `movePage`, `pubPage`, `dropPage`, `keepPage`, `purgePage`, `setPageAccess` |
| Variants | `pageTranslationStates` | `addPageVariant`, `ignoreChanges`, `dropPageVariant`, `keepPageVariant`, `purgePageVariant` |
| Elements | `element`, `elements` | `addElement`, `saveElement`, `bulkElement`, `pubElement`, `dropElement`, `keepElement`, `purgeElement` |
| Files | `file`, `files` | `addFile`, `saveFile`, `bulkFile`, `relocateFile`, `pubFile`, `dropFile`, `keepFile`, `purgeFile` |
| Cache | | `clearCache` |
| Access and users | `access`, `cmsUser`, `permissions` | `addAccess`, `deleteAccess`, `createUser`, `setUserAccess`, `setUserPermissions` |
| Current user | `me`, `schemas` | `cmsLogin`, `cmsLogout`, `setUser` |

`clearCache` removes the cached frontend pages of the passed page subtrees and requires the `cache:clear` permission. `drop*` moves items to the trash, `keep*` restores them and `purge*` deletes them permanently. Operations with several IDs accept up to 1,000 (`relocateFile` up to 100) and recursive operations fail if the page subtree contains more than 1,000 pages.

## Page access

`Page.restricted` tells whether frontend access rules exist for a page. `Page.access` requires `page:access` and contains the rules:

- `null` means public access
- an empty list permits all authenticated users of the current tenant
- a non-empty list permits users granted any of the listed access values

`setPageAccess(id:, access:, descendants:)` replaces the rules of the passed pages. `access` must always be passed, use `null` to make pages public. With `descendants: true`, the rules of one page and all its subpages are replaced. The `access` query returns the available access values and supports `term` and `first` for autocomplete.

## Users

`createUser` creates a user of the current tenant with a random password and without access values or permissions, so your application needs a password reset or invitation flow. `cmsUser` looks up a user by email and returns an ID for `setUserAccess` (frontend access values) and `setUserPermissions` (CMS roles and permissions). The permissions `user:create`, `user:access` and `user:permission` are checked separately and users of other tenants are never returned or changed. `setUserPermissions` can only grant roles and permissions the current user holds itself, permissions the user already has are kept.

## Audit logging

Content changes made through the GraphQL API are tagged with the source `graphql`, so the audit log entries and the `source` property of the content events tell them apart from changes by MCP or commands.

If `cms.watch.channel` is configured, logins, failed logins, logouts and changes of the own user settings dispatch the `Aimeos\Cms\Events\Authed` event and are written to that log channel with the message `cms.auth`. Created users and changed frontend access values dispatch `Aimeos\Cms\Events\UserChanged` and are always logged as warning `cms.user`, to the default log channel if no CMS channel is configured. IP addresses and user agents in both entries are pseudonymized unless `cms.watch.anonymize` is disabled, see the [core configuration](../core/README.md#configuration).

## Extending the schema

`cms:install:graphql` imports the CMS schema into your `graphql/schema.graphql`, so you can add your own queries and mutations there and use the CMS types like `Page`:

```graphql
extend type Mutation {
  "Publish all subpages of the page"
  publishChildren(id: ID! @rules(apply: ["uuid"])): [Page]!
    @guard @cmsPermission(action: "page:publish") @throttle(name: "cms-graphql")
}
```

Lighthouse resolves the mutation by the `App\GraphQL\Mutations\PublishChildren` class. Pass the authenticated user to the facades, so the CMS permissions and versioning apply like in the built-in mutations:

```php
namespace App\GraphQL\Mutations;

use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Models\Page;
use Illuminate\Support\Facades\Auth;

final class PublishChildren
{
    public function __invoke( $rootValue, array $args ) : array
    {
        $ids = Page::where( 'parent_id', $args['id'] )->pluck( 'id' )->all();

        return Pages::publishMany( $ids, Auth::user() )->all();
    }
}
```

`@cmsPermission(action: [...], any: true)` requires all listed CMS permissions, or one of them with `any: true`. As CMS permissions are Laravel Gate abilities, Lighthouse directives like `@canRoot(ability: "page:publish")` work too. `Aimeos\Cms\Exception` errors thrown in any resolver are returned as client-safe GraphQL errors with their message.

## Commands

### cms:install:graphql

Installs the Pagible GraphQL package.

```bash
php artisan cms:install:graphql
```

Publishes the Lighthouse configuration and the CMS schema, enables session authentication with CSRF protection for `/graphql` and imports the CMS schema into `graphql/schema.graphql`.

The CMS schema is published to `graphql/cms.graphql`, so publish it again after updating the package to get the new operations and fields:

```bash
php artisan vendor:publish --tag=cms-graphql --force
```

## License

[MIT](LICENSE)
