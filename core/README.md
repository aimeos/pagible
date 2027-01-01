# Pagible Core

Core package for [PagibleAI CMS](https://pagible.com) providing models, permissions, tenancy, utilities, and migrations.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

## Contents

- [Configuration](#configuration)
- [Commands](#commands)
- [Permissions](#permissions)
- [Multi-tenancy](#multi-tenancy)
- [PHP API](#php-api)
- [Testing](#testing)
- [Upgrading](#upgrading)
- [License](#license)

## Configuration

After installation, the configuration is available in `config/cms.php`:

| Option | Default | Description |
|--------|---------|-------------|
| `roles` | `['admin' => ['*'], ...]` | Named role definitions mapping to permission sets, see [Permissions](#permissions) |
| `allow-internal` | `false` | Allow fetching remote URLs (e.g. file imports by URL) whose host resolves to a private or reserved IP address (`CMS_ALLOW_INTERNAL`). Keep it disabled if untrusted users can enter URLs |
| `broadcast` | `false` | Enable real-time broadcasting via Laravel Reverb so other editors see changes immediately (`CMS_BROADCAST`) |
| `broadcast-middleware` | `['web', 'auth', 'throttle:cms-broadcast']` | Middleware of the `/broadcasting/auth` route. Add your tenancy initialization middleware in multi-tenant setups |
| `db` | `sqlite` | Database connection name from `CMS_DB_CONNECTION`, falling back to `DB_CONNECTION` |
| `disks.public.name` | `public` | Filesystem disk for public uploads (`CMS_DISK`) |
| `disks.private.name` | `local` | Filesystem disk for page-access-protected uploads (`CMS_PRIVATE_DISK`) |
| `disks.private.ttl` | `300` | Lifetime in seconds of temporary private storage URLs (`CMS_PRIVATE_TTL`) |
| `disks.private.cookie` | `3600` | Seconds the private files of a page are delivered after the page has been viewed, at most until the access links of the visitor expire. Access changes and logouts take effect for the files of already viewed pages after this time at most (`CMS_PRIVATE_COOKIE`) |
| `disks.private.limit` | `1200` | Private files of viewed restricted pages delivered per minute and IP address, e.g. for large galleries (`CMS_PRIVATE_LIMIT`) |
| `disks.private.sendfile` | `''` | Lets the web server send local private files: an internal Nginx location mapped to the private disk root for `X-Accel-Redirect` (e.g. `/cms-private`) or a header name which gets the absolute path (e.g. `X-Sendfile` for Apache) (`CMS_PRIVATE_SENDFILE`) |
| `image.driver` | `gd` | Intervention Image driver used for image processing, `gd` or `imagick` (`CMS_IMAGE_DRIVER`) |
| `image.quality` | `75` | Quality (1-100) of the WebP/JPEG preview images (`CMS_IMAGE_QUALITY`) |
| `image.preview-sizes` | `480x270`, `720x405`, `960x540`, `1920x1080` | List of `['width' => ..., 'height' => ...]` pairs with the maximum width and height of the previews generated for uploaded images |
| `locales` | `APP_LOCALE` (`en`) | Comma-separated ISO language codes (env `CMS_LOCALES`), e.g. `en,de,fr`. First locale is the default for new content. With only one locale, the admin hides all translation features. Entries can list their fallback languages, see [languages](#languages) |
| `locales-mode` | `hide` | How menus, breadcrumbs and page lists show pages without a visible variant in the current language: `hide` leaves them out together with their sub-pages, `source` shows the source language variant (`CMS_LOCALES_FALLBACK`) |
| `links.maxdays` | `30` | Maximum number of days access links can be valid (`CMS_LINKS_MAXDAYS`) |
| `lock` | `30` | Timeout in seconds for page tree changes, which are done one after another to keep the tree consistent (`CMS_LOCK`) |
| `multidomain` | `false` | Use separate page trees per domain instead of sharing the pages across all domains (`CMS_MULTIDOMAIN`) |
| `navdepth` | `2` | Maximum depth of the navigation tree menu (`CMS_NAVDEPTH`) |
| `prune` | `30` | Days before trashed pages, elements and files are permanently removed. Set to `false` to disable (`CMS_PRUNE`) |
| `queue.connection` | default connection | Queue connection for the CMS background jobs (`CMS_QUEUE_CONNECTION`) |
| `queue.name` | default queue | Queue name for the CMS background jobs (`CMS_QUEUE`) |
| `upload.filesize` | `50` | Maximum file upload size in MB (`CMS_UPLOAD_FILESIZE`) |
| `upload.maxpixels` | `16777216` | Maximum decoded size of uploaded images in pixels, 4096 x 4096 by default (`CMS_UPLOAD_MAXPIXELS`) |
| `upload.mimetypes` | See below | Allowed MIME types or prefixes for all CMS interfaces (`CMS_UPLOAD_MIMETYPES`) |
| `versions` | `10` | Maximum number of versions to retain per page, element, or file (`CMS_VERSIONS`) |
| `watch.channel` | none | Laravel log channel for structured audit and monitoring entries (`CMS_LOG_CHANNEL`, e.g. `cms`). Logging is disabled if empty. If the channel isn't defined in `config/logging.php`, a daily JSON log channel with that name is registered |
| `watch.sample` | `1.0` | Fraction (0.0-1.0) of high-volume read entries to log, i.e. page requests, frontend search and JSON:API requests (`CMS_WATCH_SAMPLE`). Content, auth and contact entries are always logged |
| `watch.anonymize` | `true` | Replace IP addresses and user agents in auth, user change, permission change and contact entries as well as email addresses in auth and contact entries by an HMAC-SHA256 hash keyed with `APP_KEY` (`CMS_WATCH_ANONYMIZE`). Set to `false` to log the raw values |

The configuration files of all installed CMS packages can be published again with `php artisan vendor:publish --tag=cms-config`.

### Languages

Add the languages of your content as comma-separated list to the `.env` file, e.g. `CMS_LOCALES="en,de,fr"`. The first one is the default language for new content, the application locale is used if the list is empty. If it contains an underscore like `pt_BR`, set `CMS_LOCALES="pt-BR"` because pages need valid language codes. With only one language, the admin panel hides all translation features.

Regional languages fall back to their parent language, e.g. `de-CH` shows the `de` variants of pages without a `de-CH` variant. To use other fallback languages, add them after a colon and separate them by `|`:

```
CMS_LOCALES="en,de,fr,lb:de|fr"
```

Fallback languages must be languages of the list. Tenants can change the languages and their fallback languages in the settings panel of the admin, up to 50 languages with up to three fallback languages each. Saving the languages reindexes the pages of external search engines in a queued job, so use `SCOUT_QUEUE=true` for large sites to stay within the job timeout. After changing `CMS_LOCALES`, run `php artisan cms:index`.

### Files

Uploads are stored on the Laravel disk set by `CMS_DISK`. `CMS_UPLOAD_MIMETYPES` is a comma-separated list. The default MIME types are `application/gzip`, `application/pdf`, `application/vnd.*`, `application/zip`, `audio/*`, `image/*`, `text/*`, and `video/*`.

Uploads are public by default. File fields can opt into page access protection, which stores the file on the private disk and authorizes delivery against the page using it. Protected files are delivered by the `cmsasset/{page}/{file}/{variant?}` route (named `cms.asset`) after checking the access rules of the page. Protected files in public pages are only delivered to users logged in to the tenant. Guests, also the ones with access links, get the page without these files, and the JSON:API leaves them out too, so the page stays publicly cacheable. Browsers may still show the cached page without these files to visitors who log in afterwards until the cache lifetime of the page has passed. Pages containing protected files the visitor may get have signed file URLs and set the signed `cms_files` cookie, so the files are delivered without session and database lookups for `disks.private.cookie` seconds after the page has been viewed. The URLs and the cookie contain the revision of the private files in the page, so files removed from the page aren't delivered anymore after the page has been viewed again. The private disk is the `local` disk by default, set `CMS_PRIVATE_DISK` only to use another non-public disk. The public and private disk names must be different.

File URLs in pages contain the `v` parameter, which changes when the file is replaced. Browsers reuse these files privately for `disks.private.cookie` seconds, while editors always get the latest file.

By default, PHP reads the private files and sends them to the browser. To free the PHP process right after the access check, let the web server send local files instead. For Nginx, add an internal location mapped to the root of the private disk and set `CMS_PRIVATE_SENDFILE=/cms-private`:

```nginx
location /cms-private/ {
    internal;
    alias /path/to/storage/app/private/;
    add_header Content-Security-Policy "sandbox; default-src 'none'" always;
    add_header X-Content-Type-Options nosniff always;
}
```

For Apache with `mod_xsendfile`, enable `XSendFile On`, allow the private disk with `XSendFilePath /path/to/storage/app/private` and set `CMS_PRIVATE_SENDFILE=X-Sendfile`. Remote disks are not affected because their files are delivered by temporary URLs.

Relocating existing files between the public and private disk requires `file:relocate` (uploading a new file to the private disk only needs `file:add`) and accepts at most 100 files per request. Trashed files can be relocated too.

### Rate limiters

The core package registers these rate limiters for the `throttle` middleware. They count the requests per minute and user, or per IP address for guests:

| Name | Requests per minute | Used by |
|------|---------------------|---------|
| `cms-asset` | `300` | Delivery of protected files by the `cms.asset` route |
| `cms-broadcast` | `120` | The `/broadcasting/auth` route (`broadcast-middleware` setting) |
| `cms-copy` | `10` | Page copies through the GraphQL API and MCP |
| `cms-link` | `60` | Opening [access links](#access-links) by the `cms.link` route, per IP address |

To change a limit, register a limiter with the same name by `RateLimiter::for()` in the `boot()` method of your application service provider.

### Queue and scheduler

Run a queue worker for the CMS jobs, e.g. `php artisan queue:work`, which updates the search index (with `SCOUT_QUEUE=true`), removes stored files and executes queued event listeners. Use an asynchronous queue connection in production, the `sync` connection executes these jobs during the request. Set `CMS_QUEUE_CONNECTION` and `CMS_QUEUE` to use a different queue connection or queue name than the default ones.

The core package schedules `cms:publish` every 30 minutes and `model:prune` daily to remove trashed pages, elements and files after `cms.prune` days, so the Laravel scheduler must run:

```
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

Items removed from the trash by the scheduler are always announced by a `Bulk` event with the action `purged`, without editor and version IDs (see [Events](#events)).

### Search index

The search index is updated after pages, elements and files have been changed. In production, set `SCOUT_QUEUE=true` so indexing runs in queued jobs instead of during the request, and run a queue worker (see [Queue and scheduler](#queue-and-scheduler)).

Pages are indexed once per language variant. For page searches with language fallback, external Scout engines (Meilisearch, Typesense, Algolia) filter by the `langs` field, or by `langs_trashed` when trashed items are included. Add both fields to the filterable attributes of the engine's page index and reindex the pages after changing `cms.locales` in the configuration. Changes in the settings panel reindex the pages of the tenant automatically. Page lists filtered by translation state also need the `lang`, `stale` and `editor` fields as filterable attributes.

## Commands

### cms:install:core

Installs the PagibleAI CMS core package. `php artisan cms:install` of the `aimeos/pagible` package already runs it together with the installers of all other installed CMS packages (`cms:install:*`) and passes `--seed` to the installers supporting it.

```bash
php artisan cms:install:core [--seed]
```

| Option | Description |
|--------|-------------|
| `--seed` | Add example pages to the database |

Publishes `config/cms.php` (tag `cms-config`) and updates an existing one to the current format, creates the SQLite database file if it doesn't exist, runs the migrations, optionally seeds example content, and creates the `public/storage` link (`storage:link --force`).

### cms:user

Authorization for CMS users.

```bash
php artisan cms:user [email] [options]
```

| Option | Description |
|--------|-------------|
| `email` | Email address of the user (creates if new) |
| `-a`, `--add=ENTRY` | Add roles, permissions or wildcards like `page:*` (repeatable) |
| `-d`, `--disable` | Disables the user by removing all roles and permissions |
| `-e`, `--enable` | Enables the user with all permissions (`*`) |
| `-l`, `--list` | List all permissions of the user |
| `--langs=LANG` | Restrict writes to these language codes (repeatable, replaces the current ones), `--langs=*` for all languages (default) or `--langs=` for none |
| `-p`, `--password=PWD` | Set password (prompts if omitted during creation) |
| `-r`, `--remove=ENTRY` | Remove assigned roles, permissions or wildcards, others are denied by a `!ENTRY` entry (repeatable) |
| `--roles` | List all available roles and their permissions |

### cms:publish

Publishes scheduled versions where `publish_at` has passed. Registered to run automatically every 30 minutes if the Laravel scheduler runs.

```bash
php artisan cms:publish [--tenant=ID]
```

| Option | Description |
|--------|-------------|
| `--tenant=ID` | Only publish versions of this tenant (`--tenant=` for the default, empty tenant); all tenants if omitted |

If tenants are managed by stancl/tenancy, use `php artisan tenants:run cms:publish` to process all tenants.

### cms:previews

Creates missing preview images for the sizes configured in `cms.image.preview-sizes` and removes previews of sizes no longer configured. Only images supported by the image driver are updated, previews of other files (e.g. PDFs or videos) are kept. The new previews are saved as a new file version, which is published if the latest version was.

```bash
php artisan cms:previews [--tenant=ID] [--id=ID]... [--force]
```

| Option | Description |
|--------|-------------|
| `--tenant=ID` | Only update files of this tenant (`--tenant=` for the default, empty tenant); all tenants if omitted |
| `--id=ID` | Only update the files with these IDs (can be used multiple times) |
| `--force` | Replace all previews, e.g. after changing the image driver, format or quality |

If the command is stopped, run it again to update the remaining files. Only one instance runs at a time. Files changed while the command is running are skipped and updated by the next run. Skipped and failed files are logged as `cms.previews` warnings, failures make the command fail. If tenants are managed by stancl/tenancy, use `php artisan tenants:run cms:previews` to process all tenants.

### cms:sizes

Updates the sizes of the stored files in the `kbytes` column of the files. The size is the KiB of all files in the storage directory of a file, rounded up, including the files of older versions until they are pruned. Remote files aren't counted. The size is updated whenever files are stored or deleted (listing errors are logged and keep the previous size), so run the command once after upgrading to fill in the sizes of the existing files. It can be run again any time, e.g. after files have been changed directly in the storage. The storage directory of each tenant is listed once per disk and the directories of files saved meanwhile are listed again. Previews or old versions removed while the command runs may need another run. On S3 compatible storages, listing the files requires the `s3:ListBucket` permission. The directory of the default (empty) tenant contains the directories of the other tenants, so updating the default tenant lists the files of all tenants.

`File::usage()` returns the KiB used by all files of the current tenant, including trashed files and the files of older versions, e.g. to check a storage quota.

```bash
php artisan cms:sizes [--tenant=ID]
```

| Option | Description |
|--------|-------------|
| `--tenant=ID` | Only update files of this tenant (`--tenant=` for the default, empty tenant); all tenants if omitted |

Tenants whose storage can't be listed are reported and make the command fail, the other tenants are updated. If tenants are managed by stancl/tenancy, use `php artisan tenants:run cms:sizes` to process all tenants.

## Permissions

The CMS permissions of a user are stored as list of roles, permissions and deny entries in the `cmsperms` column of the user, e.g. assigned by the [cms:user](#cmsuser) command. Permissions are named `group:action`:

| Group | Actions | Available with |
|-------|---------|----------------|
| `page` | `view`, `add`, `save`, `move`, `publish`, `drop`, `keep`, `purge`, `access`, `config` | Core |
| `page` | `chat`, `refine` | [AI](../ai/README.md) |
| `page` | `metrics` | [Metrics](../metrics/README.md) |
| `variant` | `add`, `drop`, `keep`, `purge` | Core |
| `element` | `view`, `add`, `save`, `publish`, `drop`, `keep`, `purge` | Core |
| `element` | `chat` | AI |
| `file` | `view`, `add`, `save`, `publish`, `relocate`, `drop`, `keep`, `purge` | Core |
| `file` | `chat`, `describe` | AI |
| `image` | `imagine`, `inpaint`, `repaint`, `erase`, `isolate`, `uncrop`, `upscale` | AI |
| `audio` | `transcribe` | AI |
| `text` | `write`, `translate` | AI |
| `access` | `view`, `add`, `delete` | Core, if an [access catalog](#access-catalog) is configured |
| `user` | `access` | Core, if the access catalog manages user assignments |
| `user` | `create`, `permission` | [GraphQL](../graphql/README.md) |
| `cache` | `clear` | GraphQL |
| `config` | `webhook` | [Webhooks](../webhooks/README.md) |
| `pulse` | `view` | [Pulse](../pulse/README.md) |
| `panel` | `pages`, `files`, `elements`, `access`, `settings` and the keys of plugin panels | [Admin](../admin/README.md), see [Limit admin panels](#limit-admin-panels) |

- `drop` moves items to the trash, `keep` restores them from the trash and `purge` deletes them permanently
- `page:access` reads and changes the [frontend access](#frontend-page-access) restrictions of pages, `page:config` changes the page configuration
- `file:relocate` moves existing files between the public and private disk
- `variant` actions change single language variants of pages and are also granted by the `page` action of the same name, e.g. `page:drop` allows `variant:drop`
- `user:create` creates users, `user:permission` assigns CMS roles and permissions to them and `cache:clear` removes cached frontend pages

The AI actions are described in the [AI package](../ai/README.md).

Entries can contain wildcards and deny other entries:

| Entry | Grants |
|-------|--------|
| `page:view` | A single permission |
| `page:*` | All actions of a group |
| `*:view` | The action in all groups |
| `*` | All permissions |
| `editor` | All permissions of the role |
| `!page:purge`, `!*:purge`, `!page:*` | Denies the permissions, applied after all grants |

Entries can be combined, e.g. `["editor", "image:imagine"]` or `["admin", "!page:purge"]`. Wildcards also include the permissions registered by packages installed later.

### Default roles

The roles are defined in the `roles` setting of `config/cms.php`:

| Role | Permissions |
|------|-------------|
| `admin` | All permissions (`*`) |
| `viewer` | `page:view`, `element:view`, `file:view` |
| `publisher` | All `page`, `element`, `file`, `image`, `audio` and `text` actions and `cache:clear`, which includes all variant actions |
| `editor` | Publisher permissions except `*:publish`, `*:purge`, `page:config` and `page:access` |
| `translator` | `page:view`, `page:save`, `page:publish`, `variant:*`, `element:*` and `file:*` except `element:purge` and `file:purge`, and `text:translate` |

Only `admin` grants the `access`, `user`, `config` and `pulse` permissions.

Users can be restricted to write only in some languages (`cmslangs` column), e.g. by `php artisan cms:user --langs=de --langs=fr editor@example.com`. Their writes to pages, elements and files are limited to these languages. Combine it with the `translator` role, which grants the per-language variant actions instead of the page actions affecting all languages.

### Limit admin panels

Users see all admin panels their permissions allow. As soon as a user has at least one `panel` permission, only the granted panels are shown, e.g. to hide the media panel from editors who still need to select files in pages:

```php
'editor' => ['publisher', '!*:publish', '!*:purge', '!page:config', '!page:access', 'panel:*', '!panel:files'],
```

- Name the panels to show only some of them, e.g. `panel:pages` and `panel:elements`. Entries like `!panel:files` have no effect without granted panels
- The panels of all roles of a user are combined, roles without `panel` permissions don't add panels
- Panels still require their own permission, e.g. `file:view` for the media panel. If a user can't access any of the granted panels, all permitted panels are shown
- Only `panel:*` and `*` include all panels, wildcards like `*:access` don't match them
- Users who can assign permissions can grant panels they don't have themselves
- The panels are only hidden from the navigation, commands and shortcuts, their views are still accessible by URL. Remove permissions like `file:view` to protect the data

### Custom permissions

Register additional permission names for your own actions in a service provider, so they can be assigned to users and roles, are included in wildcards like `*` and can be checked by `Permission::can()` and Laravel Gate:

```php
use Aimeos\Cms\Permission;

Permission::register( ['report:view', 'report:export'] );
Permission::unregister( 'report:export' );
```

The `panel:` prefix is reserved for [limiting the admin panels](#limit-admin-panels). Don't use it to protect data because users who can assign permissions can grant `panel` permissions they don't have themselves.

### Access catalog

The access catalog contains the values used to restrict frontend pages, e.g. `members`. It is independent from the CMS editor permissions and the values are checked through Laravel Gate. Configure it with your own callbacks in a service provider:

```php
use Aimeos\Cms\Access;

Access::using(
    list: fn() => app(AccessPermissions::class)->names(),
    add: fn( string $value ) => app(AccessPermissions::class)->add( $value ),
    delete: fn( array $values ) => app(AccessPermissions::class)->delete( $values ),
    grants: fn( $user ) => app(AccessPermissions::class)->grants( $user ),
    userAccess: fn( $user, ?array $values ) => $values === null
        ? app(AccessPermissions::class)->assigned( $user )
        : app(AccessPermissions::class)->replace( $user, $values ),
);
```

Only `list` is required. Without `add` and `delete`, the catalog is read-only, and `userAccess` enables managing the values assigned to users. It receives the user and either `null` to read the direct assignments or the complete list of values to replace them, and returns the current direct assignments. Pass `null` as the `list` callback to reset the configuration.

`grants` must return all effective access values of the user, including values from roles. It avoids a Gate call for each catalog value. Return `null` for users whose permissions can't be enumerated, e.g. if access is granted by `Gate::before()`, and PagibleAI checks each value through Gate instead.

Use the `Access` instance to read and change the catalog from your own code:

```php
$access = app( Access::class );

$access->list();                         // all catalog values
$access->add( 'members' );               // add a value
$access->delete( ['members'] );          // remove up to 250 values
$access->set( $user, ['members'] );      // replace the direct assignments of a user
```

These methods don't check the permissions of the current user, so check `access:add`, `access:delete` or `user:access` in your own controllers first. Deleting a value doesn't change the page restrictions using it, which deny access until they are changed.

For a supported permission package, call its adapter once from an application service provider instead:

```php
Access::spatie();
Access::bouncer();
Access::laratrust();
```

Spatie must have its teams migration and `permission.teams` enabled for tenant-specific assignments, Laratrust its teams migration and `laratrust.teams.enabled`. Bouncer uses its built-in tenant scope. Without teams, permissions assigned in one tenant also grant the value in other tenants. Each adapter accepts the same optional `grants` resolver, e.g. `Access::spatie(grants: fn( $user ) => ...)`, which must return the complete result or `null`.

The adapters require these package versions at minimum:

| Adapter | Minimum package version |
|---------|-------------------------|
| Spatie | `spatie/laravel-permission` 6.2.0 |
| Bouncer | `silber/bouncer` 1.0.2 |
| Laratrust | `santigarcor/laratrust` 8.3.0 |

Choose exactly one adapter. It uses the package's permission or ability model as access catalog, so use custom callbacks if the model also contains unrelated permissions. Bouncer only uses global abilities and Spatie only permissions of the default guard. Spatie and Laratrust permission definitions are global even if assignments are team-scoped, so grant `access:add` and `access:delete` only to editors allowed to change them for all tenants.

A configured catalog registers the `access:view` permission, writable catalogs also `access:add` and `access:delete`, and catalogs with `userAccess` the `user:access` permission for managing user assignments. `access:*` grants all available catalog permissions. The admin access screen requires `access:view`.

### Frontend page access

`page:access` allows reading and changing the access restrictions of pages. It is independent from the access catalog permissions and isn't included in `access:*`. Page viewers only see whether a page is restricted, not the configured values.

A page without restrictions is public. A restriction with an empty value allows all users logged in to the current tenant, and restrictions with access values allow logged-in users whom Laravel Gate grants at least one of them. Restrictions can't be added while no access catalog is configured, but existing ones can still be removed. Configure a `list` callback returning an empty list to use login-only restrictions without access values.

Use `PageAccess::set()` to change the restrictions, which also updates the page caches and search index. It checks the `page:access` permission of the passed user, so calls without user must run inside `Permission::system()`:

```php
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Permission;

PageAccess::set( [$page->id], ['members'], $request->user() );
PageAccess::set( [$page->id], [], $request->user(), descendants: true );
Permission::system( fn() => PageAccess::set( [$page->id], null ) );
```

`null` removes the restrictions and an empty list allows all logged-in users. Every change dispatches the `AccessChanged` event after the transaction is committed, so applications can react to the changes. Values must exist in the access catalog, and up to 250 values of at most 100 characters are allowed. Up to 1,000 pages can be changed at once, which also applies to the pages of a subtree with `descendants: true`, which requires exactly one page ID. Don't save or delete `PageAccess` models directly because caches and the search index wouldn't be updated.

#### Access links

Visitors without an account can view a restricted page, optionally including its sub-pages, through a temporary access link. The links are signed URLs that aren't stored. Opening one adds the grant to the signed `cms_links` cookie until the link expires and redirects to the page URL, no session is started. Granted pages are also shown in the navigation, and responses for visitors with links are never cached publicly. If the page cache of a page is enabled, the application caches the rendered page for visitors with the same grants who aren't logged in, for twelve hours at most, and serves it before the session is started without database queries. Browsers revalidate these pages on every request and get an empty `304 Not Modified` response while the page is unchanged. Publishing, access changes and moved pages invalidate these pages of the tenant. Private files of the granted pages are delivered until the first link of the visitor expires, and revoking the links stops their delivery too. Browsers keep these files at most until then. Creating and revoking links requires the `page:access` permission and the page route of the theme package:

```php
use Aimeos\Cms\Links;

$url = Links::create( $page->id, 'en', descendants: true, days: 14, user: $request->user() );
Links::revoke( $request->user() );
```

Links are valid for 7 days by default and for at most `cms.links.maxdays` days (`CMS_LINKS_MAXDAYS`, 30). Single links can't be revoked. `Links::revoke()` invalidates all links of the current tenant, including the ones visitors have already opened. Creating and revoking links is written to the audit log as `cms.link` entries.

Links including sub-pages grant access to the current sub-pages of the shared page whenever they are opened. This also includes pages created or moved below it later and sub-pages with stricter access rules of their own, so revoke the links before moving confidential pages into a shared section.

The revocation time is cached with the tenant settings, so installations with several application servers need a shared cache store (e.g. `database` or `redis`). With a local store like `file`, other servers accept revoked links until their settings cache expires after up to 24 hours.

## Multi-tenancy

Without configuration, all content belongs to a single default tenant. For custom integrations, pass a callback returning the ID of the current tenant to `Tenancy::valueUsing()` in a service provider. Named tenant IDs must contain 1-100 ASCII letters, digits, underscores, or hyphens, optionally separated by dots (e.g. domain names), and must not be UUIDs.

By default, users may only access the tenant stored in their `tenant_id` property, while users of other tenants get no CMS permissions and no access to restricted pages. If users can belong to several tenants, decide it with `Tenancy::allowsUsing()`, which receives the user and the tenant ID:

```php
use Aimeos\Cms\Tenancy;

Tenancy::valueUsing( fn() => (string) session( 'tenant', '' ) );
Tenancy::allowsUsing( fn( $user, string $tenant ) => $user->tenants()->whereKey( $tenant )->exists() );
```

Passing `null` to `allowsUsing()` restores the default check, while `null` for `valueUsing()` disables tenancy.

### Stancl tenancy mode

Applications using `stancl/tenancy` in single-database mode can connect Stancl's tenant lifecycle to PagibleAI from an application service provider instead of calling `valueUsing()`:

```php
\Aimeos\Cms\Tenancy::stancl();
```

Stancl remains the source of tenant identification and PagibleAI follows its tenant switches. `Tenancy::run()` initializes the tenant using Stancl and ends it afterwards if called without tenant context, e.g. in provider webhooks or commands, but doesn't switch from one tenant to another. Disable Stancl's `DatabaseTenancyBootstrapper`; PagibleAI applies its own `tenant_id` query scopes on the shared database.

Initialize Stancl tenancy before any PagibleAI middleware or controller queries CMS models. This is especially important for the theme's complete-page cache middleware, which intentionally runs before Laravel's `web` middleware. Prefer applying Stancl's initialization middleware globally before the CMS routes. If only the catch-all page route needs domain initialization, add it to the outer page route group in the application's `config/cms/theme.php`:

```php
'pageroute' => [
    'middleware' => [
        \Stancl\Tenancy\Middleware\InitializeTenancyByDomain::class,
    ],
],
```

Route-group middleware wraps the built-in `ServeCachedPage` middleware, so `Tenancy::value()` is populated before a cache key or page query is evaluated. Initializing tenancy in `web`, in a controller, or in middleware that runs after `ServeCachedPage` is too late. Apply the same ordering to the search, sitemap, contact, and CSRF routes when those endpoints are tenant-aware.

Enable Stancl's `QueueTenancyBootstrapper` for queued CMS jobs and don't mark the Scout queue connection with Stancl's `central => true` option.

Already-loaded models keep their tenant after a tenant switch, so don't retain CMS model instances across tenant contexts.

## PHP API

Pages, shared elements and files are created and changed by the facades in `Aimeos\Cms\Facades`. They create the versions, update the search index, invalidate the caches and dispatch the events, so don't save the models directly.

| Class | Operations |
|-------|------------|
| `Pages` | `add`, `save`, `bulk`, `move`, `copy`, `publish`, `drop`, `restore`, `purge` |
| `Elements` | `add`, `save`, `bulk`, `publish`, `drop`, `restore`, `purge` |
| `Files` | `add`, `save`, `saveMany`, `bulk`, `relocate`, `publish`, `drop`, `restore`, `purge` |
| `Variants` | `add`, `save`, `revert`, `bulk`, `publish`, `translate`, `setSource`, `ignore`, `drop`, `restore`, `purge` (language variants of pages) |

```php
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Facades\Variants;

$page = Pages::add( ['name' => 'About', 'path' => 'about', 'lang' => 'en'], $user, parent: $rootId );
$page = Pages::save( $page->id, ['title' => 'About us'], $user );
$page = Pages::publish( $page->id, $user );

Variants::add( $page->id, 'de', $user );
Variants::save( $page->id, 'de', ['title' => 'Über uns'], $user );
Variants::publish( $page->id, 'de', $user );
```

New pages are inactive until they are published, the `status` passed to `Pages::add()` is stored in the draft and applied by `publish()`.

`Pages::save()`, `bulk()` and `publish()` change the variant in the source language of the pages, the methods with the same names in `Variants` change the variant in the passed language. `Variants::revert()` saves the content of an old version like `save()` and marks the translation as outdated.

The facades resolve the instances of the classes in `Aimeos\Cms\Resource` from the container. To change the behavior everywhere (admin, GraphQL, MCP, AI, commands), bind your own subclass overriding the public or protected methods in your service provider:

```php
$this->app->singleton( \Aimeos\Cms\Resource\Pages::class, \App\Cms\MyPages::class );
```

### Input fields

`Pages::add()`, `save()` and `bulk()` as well as `Variants::save()` and `bulk()` accept these keys, all optional:

| Key | Content |
|-----|---------|
| `lang` | ISO language code of the page, e.g. `en` or `en-GB` (`add()` only, defaults to the app locale) |
| `name` | Short name shown in the navigation |
| `title` | Page title for the browser and search engines |
| `path` | URL path of the page, unique per domain |
| `domain` | Domain the page belongs to, empty for all domains |
| `to` | URL the page redirects to |
| `tag` | Tag to find a page, e.g. as starting point of a navigation |
| `theme` | Theme name, empty for the default `cms` theme |
| `type` | Page type of the theme, e.g. `page`, `blog` or `docs` |
| `status` | `0` = inactive, `1` = visible, `2` = hidden in navigation |
| `cache` | Cache lifetime in minutes |
| `content` | List of content elements, e.g. `['type' => 'text', 'group' => 'main', 'data' => ['text' => 'Hello']]`; `id` and `group` are generated if missing and the element types and their `data` are validated against the `schema.json` of the themes |
| `meta`, `config` | Meta and configuration entries keyed by their type, e.g. `['meta-tags' => ['type' => 'meta-tags', 'data' => [...]]]` |

`Elements::add()` takes `type`, `name`, `lang` and `data`, while `Files::add()` stores an uploaded file and `Files::save()` accepts `name`, `lang`, `description` and `transcription` (both keyed by language, descriptions with up to 10000 and transcriptions with up to 1000000 characters per language, older texts exceeding this can still be saved if they are unchanged) and `meta`, which replaces the meta data of the file, e.g. `['focus' => [30, 60]]` for the focal point of an image as `[x, y]` in whole percent (unknown keys and invalid values are rejected, keys with `null` values or empty strings are removed). Extensions can [register more keys](../theme/README.md#meta-data-of-files) in their `schema.json`. The size of images is measured and stored as `size` in the meta data, e.g. `['size' => [1200, 600]]` as `[width, height]`. It only changes together with the stored file. A passed size is only used for new files which can't be measured and for videos replacing a file. Images added by URL together with an own preview aren't measured. Invalid values and unknown element types throw an `InvalidInputException`.

### Single and multiple items

- `x( string $id, ... )` changes one item and returns its model. It throws a `ModelNotFoundException` if the item doesn't exist.
- `xMany( array $ids, ... )` (e.g. `publishMany`, `dropMany`, `relocateMany`) changes several items and returns a `Collection` of the changed ones; IDs which don't exist are skipped. Up to 1,000 items (100 for `relocateMany`) can be changed at once.
- `bulk( array $ids, array $input, ... )` saves the same input to several items and returns a `BulkResult` object with the saved `ids`, their new `latest` version IDs, the applied `data` and the number of `failed` items.
- `Files::saveMany( array $inputs, ... )` saves different input to several files, e.g. `['<id>' => ['description' => ['en' => 'Beach']]]`, in one transaction. It accepts the same keys as `Files::save()` and returns a `Collection` of the saved files. If an input is invalid or a file can't be saved, none of the files is changed. Pass the version IDs the input is based on as `latestIds: ['<id>' => '<version id>']` to merge changes saved by others in the meantime.

`bulk()` and `Files::saveMany()` save several items in one transaction. If an own after commit callback, e.g. of a model event listener, throws an exception, the items are still saved and returned but the exception is only reported and the remaining after commit callbacks of that transaction are skipped. Catch exceptions in the callback if the others must always be executed.

The user is passed directly after the required arguments. Optional arguments like `at`, `ref` or `parent` are best passed as named arguments.

To avoid passing the same user to several calls, use `as()` of the facades:

```php
$pages = Pages::as( $request->user() );

$page = $pages->add( ['name' => 'About', 'path' => 'about'], parent: $rootId );
$page = $pages->publish( $page->id, at: '2030-01-01 00:00:00' );

Variants::as( $request->user() )->add( $page->id, 'de' );
```

It calls the methods of the resource with the user as named `user` argument, so optional arguments must be named too. Calls with `as( null )` are anonymous and throw a `PermissionException` unless they run inside `Permission::system()`.

### Permission checks

Each method checks the permission of its action for the passed user, e.g. `page:save` for `Pages::save()` or `file:relocate` for `Files::relocate()`, and throws a `PermissionException` if the user lacks it. If no user is passed (`null`), the call is anonymous and throws a `PermissionException` too. For system changes in commands, jobs, seeders or payment webhooks, wrap the calls in `Permission::system()`:

```php
use Aimeos\Cms\Permission;

Permission::system( fn() => Pages::publish( $pageId ) );
```

Inside `system()`, calls without user aren't checked and their changes are recorded with `system` as editor, while users passed explicitly are still checked. For your own write operations, `Permission::check( $action, $user )` throws the same way and `Permission::allowed( $action, $user )` returns the result instead, while `Permission::can( $action, $user )` is always `false` without user.

`system()` only applies to the current process. Queued AI translations started inside `system()` without user run as system in the queue worker too, but your own queued jobs must wrap the CMS calls in `handle()` with `Permission::system()` themselves.

Every call without user inside `system()` is trusted, including those of event listeners and synchronous jobs it triggers, and may also change the page `config`. Therefore:

- Keep the callbacks small and only wrap the CMS calls that need it
- Never pass `$request->user()` or `Auth::user()` inside `system()` because guests would become the system user
- Only pass fixed or validated values, e.g. a page ID from your own database instead of the payload of a payment webhook
- Calls without user aren't bound to a tenant, so initialize the tenant first in commands and jobs, e.g. `Tenancy::run( $tenantId, fn() => Permission::system( ... ) )`

`Permission::set( $user, $entries )` assigns roles and permissions without checking the acting user, so check whether the current user may manage permissions before calling it from your own controllers.

Write operations only use the passed user. Read operations decide about previews of unpublished drafts by the authenticated user (`Auth::user()`), so queued jobs must log in the user (`Auth::setUser()`) to read drafts as editor.

The actions are also Laravel Gate abilities, so the CMS roles, deny entries and tenant checks apply to your application code too:

```php
$request->user()->can( 'page:publish' );
$this->authorize( 'page:save' );
Route::post( '/reports', ReportController::class )->middleware( 'can:page:view' );
```

```blade
@can('page:publish') … @endcan
```

The CMS decides these abilities before your own gates and policies, while all other abilities are left to them.

### Exceptions

All exceptions extend `Aimeos\Cms\Exception`, so catching it handles every CMS error:

| Exception | Thrown if |
|-----------|-----------|
| `Aimeos\Cms\Exceptions\InvalidInputException` | The input is invalid, unknown or exceeds the limits |
| `Aimeos\Cms\Exceptions\ConflictException` | The stored data doesn't allow the operation, e.g. the language variant already exists or is the source variant |
| `Aimeos\Cms\Exceptions\PermissionException` | The user lacks the permission for the operation |

Missing items throw Laravel's `Illuminate\Database\Eloquent\ModelNotFoundException`.

The classes in `Aimeos\Cms\Resource\Support` and methods marked `@internal` aren't part of the public API and may change without notice.

### Events

The resource methods dispatch the events from `Aimeos\Cms\Events` listed below after the database transaction is committed, so rolled back changes are never announced. Only `Publishing`, `Dropping`, `Restoring` and `Purging` are dispatched before.

Operations on one item dispatch the event of the action, e.g. `Published`, while operations on several items dispatch a single `Bulk` event instead. The page variant actions `translated`, `source` and `ignored` have no event of their own and always dispatch `Bulk`, also for a single page. To handle every changed item regardless of how it was changed, use `Change::listen()`, which calls the listener once per item for both kinds of events:

```php
use Aimeos\Cms\ContentType;
use Aimeos\Cms\Events\Change;

$stop = Change::listen( 'published', function( Change $change ) {
    if( $change->type() === ContentType::Page && $change->published ) {
        // $change->id, $change->versionId, $change->lang, $change->path, $change->editor, ...
    }
} );

$stop(); // removes the listener again
```

Instead of a closure, the name of a listener class with a `handle( Change $change )` method can be passed, which is resolved from the service container. If the class implements `ShouldQueue`, the changed items of each event are passed to it in one queued job. It uses the `cms.queue` connection and queue name unless the listener class defines its own `$connection` or `$queue` property:

```php
use Aimeos\Cms\Events\Change;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifySearchIndex implements ShouldQueue
{
    public string $queue = 'search';

    public function handle( Change $change ) : void
    {
        // called once per changed item in the queue worker
    }
}

Change::listen( ['published', 'dropped'], NotifySearchIndex::class );
```

It accepts one or more action names (`added`, `saved`, `moved`, `published`, `dropped`, `restored`, `purged` and `translated`, `source`, `ignored` for page variants), the cases of the `Action` enum, or `*` for all actions. Unknown action names throw an `InvalidArgumentException`. A `Change` contains the `contentType` (also available as `ContentType` enum case by `type()`), `action`, `id`, `versionId` (the published version for publish actions), `published` (TRUE if the version became public, FALSE if it's only scheduled), `lang`, `path` and `domain` of pages if known, `editor`, `tenant` and `source`. The `changes()` method of the `Event` and `Bulk` classes returns the same objects.

| Event | Dispatched when |
|-------|-----------------|
| `Added` | A page, element or file (or a page copy) was created |
| `Saved` | A new draft version was saved |
| `Moved` | A page was moved in the page tree |
| `Published` | The latest version was published or scheduled |
| `Dropped` | An item was moved to the trash |
| `Restored` | A trashed item was restored |
| `Purged` | An item was permanently deleted |
| `Publishing`, `Dropping`, `Restoring`, `Purging` | Items are about to be published, trashed, restored or permanently deleted, see [Rejecting actions](#rejecting-actions) |
| `Bulk` | Several items were changed by one call (e.g. `bulk()` or `publishMany()`) instead of one event per item, or a page variant was translated, set as source or ignored |
| `PageInvalidated` | Rendered pages must be removed from caches, e.g. after publishing, moving or trashing them |
| `FilesRemoved` | Stored files aren't served from the public disk any more, e.g. to remove them from a CDN |
| `AccessChanged` | The access restrictions of pages were changed by `PageAccess::set()` |
| `PermissionChanged` | The CMS permissions of a user were changed by `Permission::set()` |
| `Observed` | A timing or metric value was recorded for monitoring |

`Added`, `Saved`, `Moved`, `Published`, `Dropped`, `Restored` and `Purged` share the properties of `Aimeos\Cms\Events\Event`:

| Property | Content |
|----------|---------|
| `contentType` | `page`, `element` or `file`, the `type()` method returns the case of the `Aimeos\Cms\ContentType` enum |
| `id` | ID of the item |
| `latestId` | ID of the latest version |
| `data` | Version data (without content, meta and config), the page route for lifecycle events of pages |
| `editor` | Name of the editor |
| `published`, `publishAt`, `updatedAt`, `deletedAt` | State of the item |
| `tenant` | Tenant ID |
| `source` | Interface which caused the change: `graphql`, `mcp` or `cli` |

`Bulk` contains the `contentType` (`type()` returns the enum case), the changed `ids`, the new `latest` version IDs by item ID, the shared `data`, the `editor`, the `action` (`saved` for `bulk()` calls, otherwise `published`, `dropped`, `translated`, etc.) and the page variant languages by page ID in `langs`. `PageInvalidated` contains the `tenant`, `domain` and the URL `paths`, `FilesRemoved` contains the `tenant` and the storage `paths`, and `AccessChanged` contains the `tenant`, the IDs of the changed `pages`, the new `access` values (`null` for public pages, an empty list for all logged-in users) and the `editor`. Pages whose restrictions didn't change aren't included.

#### Rejecting actions

`Publishing`, `Dropping`, `Restoring` and `Purging` are dispatched within the database transaction before pages, elements or files are published, moved to the trash, restored or permanently deleted. If a listener throws an exception, none of the items of the call are changed, e.g. to enforce a storage quota:

```php
use Aimeos\Cms\ContentType;
use Aimeos\Cms\Events\Restoring;
use Aimeos\Cms\Exceptions\ConflictException;
use Aimeos\Cms\Models\File;
use Illuminate\Support\Facades\Event;

Event::listen( Restoring::class, function( Restoring $event ) {
    if( $event->type() === ContentType::File )
    {
        // files restored by the former steps are included
        $used = File::query()->sum( 'kbytes' );
        $size = File::onlyTrashed()->whereIn( 'id', $event->ids )->sum( 'kbytes' );

        if( $used + $size > $quota ) {
            throw new ConflictException( 'Storage full' );
        }
    }
} );
```

They contain the `contentType`, the `ids` of the items, the `editor`, the `tenant` and the `lang` if only the page variants in that language are changed, otherwise `null`. `Publishing` also contains the IDs of the published `versions` by item ID and, if they are only scheduled, the date in `at`. Pages are always published per language. `Dropping` leaves out items which are trashed already, except pages with subpages which aren't, and `Restoring` the ones which aren't trashed. Listeners must not be queued and shouldn't have side effects because the transaction can be rolled back or repeated.

- **Subpages** change together with their pages but aren't included in `ids`, so listeners protecting a page must also check if one of its ancestors is in `ids`.
- **Publishing** a page or element also publishes the elements and files it uses, which are announced by their own events. If one of them is rejected, nothing is published. If the page or element is only scheduled, they are announced when it goes live.
- **Scheduled versions** are announced when they are scheduled and again when they go live. If they are rejected then, `cms:publish` reports the error and tries it again in the next run, while the other versions are published.
- **Several items**: Large numbers of items are changed in steps with one event each. If a later step is rejected, the former ones are undone. Limits must be checked against the current state in each step.

The events aren't dispatched for trashed items pruned by the scheduler or if the methods of the models are called directly. To reject new, saved or moved items, use the `creating`, `updating` and `saving` events of the Laravel models instead.

#### Broadcasting

If `cms.broadcast` is enabled, the single item and `Bulk` events are broadcast as `{contentType}.{action}`, e.g. `page.saved`. `Bulk` payloads contain `ids` instead of `id`. More than 50 items are split into several `Bulk` events because the size of broadcast messages is limited.

### Reading content

Pages are read through the `Aimeos\Cms\Models\PageView` model, which combines the page tree with one language variant per page. Its query methods choose the variant:

| Method | Returns |
|--------|---------|
| `language( ?string $lang )` | The variant of the language, pages without it are skipped; `null` uses the source language (default) |
| `fallback( string $lang )` | The variant of the language or of its fallback languages (e.g. `de-CH` → `de`, see `cms.locales`), else the source variant |
| `visible( string $lang )` | Like `fallback()`, but only published variants whose status isn't `0`, which is what visitors see. New variants are inactive until you save them with `status` `1` or `2` and publish them |
| `localized( string $lang, bool $editor )` | `fallback()` for editors and `visible()` for visitors |
| `allVariants()` | All variants, so each page is returned once per language |

The model attributes contain the **published** content. To show pages to visitors, use `live()`, which selects the variant like `visible()`, skips inactive pages (also for editors, unlike the `Status` scope) and pages the frontend user can't access, and loads the files and elements of the content:

```php
use Aimeos\Cms\Models\PageView;

$page = PageView::live( $request->user() )->whereKey( $pageId )->firstOrFail();

$page->title;   // published title of the variant
$page->lang;    // language of the variant, differs from the requested one for fallbacks
$page->content; // list of content element objects with id, type, group and data
$page->files;   // files referenced by the content
```

Without user, only public pages are returned, and the language defaults to the current locale, e.g. `PageView::live( $user, 'de' )` for German pages.

The language fallback reads the available variants from the `langs` column of the page. It's updated automatically if you change variants by the facades, the `PageVariant` model or its `insert()`, `update()`, `delete()` and `forceDelete()` queries. If you change the `lang`, `status` or `deleted_at` columns of `cms_page_variants` by SQL statements, `toBase()` queries or other methods like `upsert()`, `insertOrIgnore()` and `increment()`, call `Aimeos\Cms\Database\PageLangs::sync( $pageIds )` afterwards in the same transaction, or `PageLangs::rebuild()` for all pages. The rebuild doesn't lock the pages, so run it and the `php artisan migrate` command adding the column in maintenance mode if editors are working at the same time.

Every variant has its own URL path, e.g. `about` and `ueber-uns`, so look up pages by their URL with `allVariants()->where( 'path', $path )` like the theme package does. Use the page ID or `tag` to get the same page in different languages.

The unpublished draft of a page, including its page properties, content, meta data and configuration, is available in its latest version (`latest` relation). Pages are nested sets, so `children`, `ancestors` and `descendants` as well as the query methods of [aimeos/laravel-nestedset](https://github.com/aimeos/laravel-nestedset) are available too. The `Aimeos\Cms\Models\Element` and `Aimeos\Cms\Models\File` models of shared elements and files also contain the published data and their draft in `latest`. The theme package renders the pages, see [PagibleAI CMS Theme](../theme/README.md) to change the output.

## Testing

The CMS operations work against any database supported by Laravel, so tests can use an in-memory SQLite database with the `RefreshDatabase` trait (or Orchestra Testbench for packages). The factories of `PageView`, `Element` and `File` create the items through the facades as system user, so they get versions, search index entries and events like items created by editors:

```php
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Illuminate\Http\UploadedFile;

$root = PageView::factory()->published()->create( ['name' => 'Home', 'path' => ''] );
$page = PageView::factory()->for( $root, 'parent' )->published()->create( ['content' => [
    ['type' => 'text', 'data' => ['text' => 'Hello']],
]] );

PageView::factory()->count( 3 )->hidden()->create( ['parent_id' => $root->id] );
Element::factory()->published()->create( ['data' => ['type' => 'text', 'text' => 'Shared']] );
File::factory()->private()->create( ['file' => UploadedFile::fake()->createWithContent( 'doc.pdf', '%PDF-1.4' )] );
```

Without `published()`, only the draft is created and pages stay inactive on the live site. Pages are visible by default after publishing, `hidden()` hides them in the navigation and `inactive()` disables them. Files are fake 100x100 PNG images unless an uploaded file or URL is passed in `file`. For a complete page tree, `$this->artisan( 'cms:demo' )` of the theme package creates published demo pages.

Add the `HasCmsPermissions` traits to the user model and its factory to create editors in tests:

```php
class User extends Authenticatable
{
    use \Aimeos\Cms\Concerns\HasCmsPermissions;
}

class UserFactory extends Factory
{
    use \Aimeos\Cms\Database\Factories\HasCmsPermissions;
}

// test
$editor = User::factory()->cms( 'editor', '!page:drop' )->create();

$this->actingAs( $editor )->post( '/reports' )->assertOk();
$this->assertTrue( $editor->can( 'page:save' ) );
$this->assertEquals( ['editor', '!page:drop'], $editor->cmsPermissions() );
```

`cms()` stores the roles, permissions and deny entries directly, while `$user->setCmsPermissions( $entries )` validates them like `Permission::set()`. Wrap the facade calls in `Permission::system()` to skip the permission checks or pass an editor to test them:

```php
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Permission;

$page = PageView::factory()->create();
Permission::system( fn() => Pages::publish( $page->id ) );

$this->expectException( PermissionException::class );
Pages::publish( $page->id, User::factory()->cms( 'editor' )->create() );
```

To test your event handling, register a listener by `Change::listen()` and collect the passed `Change` objects (see [Events](#events)).

## Upgrading

After updating the packages with `composer update`, run the new migrations and publish the admin assets again, because the admin panel serves a published copy of them:

```bash
php artisan migrate
php artisan vendor:publish --tag=cms-admin --force
php artisan vendor:publish --tag=cms-graphql --force
```

The last command updates the published GraphQL schema files used by the admin panel.

The former `disk` setting in `config/cms.php` has been replaced by `disks.public` and `disks.private`. `php artisan cms:install:core` (also run by `cms:install`) converts an existing `disk` entry automatically.

The language settings have changed. `php artisan cms:install:core` converts the unchanged `locales` and `translate` entries of a published `config/cms.php` and reports the ones to change manually:

* `locales` is a comma separated string instead of an array. Replace `explode( ',', env( 'CMS_LOCALES', ... ) )` by `env( 'CMS_LOCALES', env( 'APP_LOCALE', 'en' ) )` in a published `config/cms.php`, otherwise all requests fail.
* `translate.fallback` has been renamed to `locales-mode` and its environment variable `CMS_TRANSLATE_FALLBACK` to `CMS_LOCALES_FALLBACK`. The converted configuration keeps using `CMS_TRANSLATE_FALLBACK`.
* `translate.chains` has been removed. Add the fallback languages to `CMS_LOCALES` instead, e.g. `CMS_LOCALES="en,de,fr,lb:de|fr"` for `['lb' => ['de', 'fr']]`.

## License

PagibleAI CMS Core is licensed under the [MIT](LICENSE) license.
