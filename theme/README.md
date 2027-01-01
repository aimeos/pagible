# Pagible Theme

Frontend rendering for [PagibleAI CMS](https://pagible.com). Provides page rendering, search, sitemap, and contact form with Blade templates.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

## Contents

- [Installation](#installation)
- [Configuration](#configuration)
- [Public endpoints](#public-endpoints)
- [Custom content elements](#custom-content-elements)
- [Building a theme](#building-a-theme)
- [Deployment and caching](#deployment-and-caching)
- [Commands](#commands)
- [Template helpers](#template-helpers)
- [Blade Directives](#blade-directives)
- [Blade Components](#blade-components)
- [License](#license)

## Installation

The full `aimeos/pagible` package already contains the theme package and `php artisan cms:install` runs its installer together with the ones of the other packages. To install the theme package on its own, e.g. next to `aimeos/pagible-core`, use:

```bash
composer require aimeos/pagible-theme
php artisan cms:install:theme
```

The core package must be installed and migrated before (`php artisan cms:install:core`). See [cms:install:theme](#cmsinstalltheme) for what the installer does.

## Configuration

After installation, the configuration is available in `config/cms/theme.php`:

| Option | Env Variable | Default | Description |
|--------|-------------|---------|-------------|
| `cache` | `CMS_THEME_CACHE` | `file` (or `array` in debug) | Cache store for rendered pages (from `config/cache.php`) |
| `lock` | `CMS_THEME_LOCK` | `5` | Complete-page render lock lifetime in seconds |
| `stale` | `CMS_THEME_STALE` | `10` | Seconds an expired complete page remains available during revalidation |
| `ttl` | `CMS_THEME_TTL` | `86400` (or `0` in debug) | Cache lifetime in seconds for the discovered tenant-uploaded themes; `0` disables caching. The lifetime of cached pages is set by the `cache` minutes of each page |
| `disk` | `CMS_THEME_DISK` | | Filesystem disk for tenant-uploaded themes, see [Tenant themes](#tenant-themes); disabled if unconfigured |
| `min-search` | `CMS_SEARCH_MIN` | `2` | Minimum length of search terms (1-10) |
| `sitemap` | `CMS_SITEMAP` | `sitemap` | URL path prefix for XML and news sitemaps (`/{sitemap}.xml`, `/{sitemap}-news.xml`, `/{sitemap}-{page}.xml`) |
| `pageroute` | `CMS_PAGEROUTE` | `{}` | JSON object with catch-all page route options (Laravel route group); `null` disables the page route |
| `watch` | `CMS_THEME_WATCH` | `false` | Logs search queries and contact form submissions if `cms.watch.channel` is configured |

The `csp` settings are described in [Content Security Policy](#content-security-policy).

## Public endpoints

Besides the catch-all page route, the package registers these routes:

| Route | Rate limiter | Description |
|-------|--------------|-------------|
| `POST /cmsapi/contact` | `cms-contact` (2 per minute and IP) | Sends the contact form to the `mail.from.address` e-mail address, protected by hCaptcha if `services.hcaptcha.secret` is configured and the application doesn't run in the `local` environment |
| `GET /cmsapi/search` | `cms-search` (60 per minute and IP) | Returns the found pages as JSON, parameters are `q` (search term), `size` (5-100) and `locale` |
| `GET /cmsapi/csrf` | 60 per minute | Returns a CSRF token as JSON, so cached pages don't need to contain one |
| `GET /robots.txt` | | See [robots.txt](#robotstxt) |
| `GET /security.txt` | | RFC 9116 security contact, generated from the `security` config of the published root page; `404` if no contact or expiry date is set |
| `GET /{sitemap}.xml` | `cms-sitemap` (10 per minute and IP) | Sitemap index |
| `GET /{sitemap}-{page}.xml` | `cms-sitemap` | Sitemap chunks referenced by the index |
| `GET /{sitemap}-news.xml` | `cms-sitemap` | News sitemap |

Contact form submissions and searches dispatch the `Aimeos\Cms\Events\CmsContact` and `Aimeos\Cms\Events\CmsSearch` events if a listener is registered for them. With `watch` enabled and `cms.watch.channel` configured, they are written to the log channel.

## Custom content elements

Your application can add its own element types next to the bundled ones. Describe them in a `schema.json` file, e.g. `resources/cms/schema.json`:

```json
{
    "label": "App",
    "content": {
        "promo": {
            "label": "Promotion",
            "group": "app",
            "fields": {
                "title": {"type": "string", "label": "Title", "required": true, "max": 100},
                "text": {"type": "markdown", "label": "Text"},
                "file": {"type": "image", "label": "Image"},
                "action": {"type": "hidden", "value": "\\App\\Cms\\Promotions"}
            }
        }
    }
}
```

Register the schema and its views in the `boot()` method of a service provider:

```php
use Aimeos\Cms\Schema;
use Illuminate\Support\Facades\View;

Schema::register( resource_path( 'cms' ), 'app' );
View::addNamespace( 'app', resource_path( 'cms/views' ) );
```

Element types are stored with the schema name as prefix (`app::promo`) and rendered by the first existing view of `<theme>::app.promo`, `app::promo`, `cms::promo` and `cms::invalid`. Themes can therefore bring their own view for the elements of other packages in a sub-directory named like the prefix, e.g. `views/app/promo.blade.php`. The view `resources/cms/views/promo.blade.php` gets:

| Variable | Content |
|----------|---------|
| `$data` | Element fields as object, e.g. `$data->title` |
| `$files` | Files of the page keyed by ID, e.g. `cms( $files, $data->file?->id ?? null )` |
| `$action` | Return value of the action class or `null` |
| `$page`, `$theme`, `$nav` | Current page, theme name and navigation of the layout |

Elements shared by several themes are registered without prefix by setting `protected bool $prefix = false;` in the [`ThemeProvider`](#building-a-theme) of the package (or with `Schema::register( $path, 'app', prefix: false )` and `View::addNamespace( 'cms', $path . '/views' )` in an application). Their types have no prefix (`promo`) and each theme renders them with its own view (`<theme>::promo`), otherwise the view of the package in the `cms` namespace is used (`cms::promo`). This way pages keep their content when the theme changes. Schemas without page `types` only add elements and aren't selectable as themes, while themes with page `types` must keep the prefix for their layouts and theme config. The bundled elements and names registered before are kept and `cms:schema:check` warns about them. Don't use the names of bundled elements for the views of such packages, because they can replace the bundled views in the shared `cms` namespace.

```blade
<section class="promo">
    <h2>{{ $data->title }}</h2>
    @markdown($data->text ?? '')
</section>
```

Available field types are `audio`, `autocomplete`, `checkbox`, `color`, `combobox`, `date`, `file`, `hidden`, `html`, `image`, `images`, `items`, `map`, `markdown`, `media`, `number`, `plaintext`, `radio`, `range`, `select`, `slider`, `string`, `switch`, `table`, `text`, `url` and `video`. Fields accept `label`, `hint`, `placeholder`, `required`, `default`, `min`, `max`, `step`, `pattern`, `options`, `multiple` and `translate` (`false` excludes the field from AI translation), while `items` fields contain their nested fields in `item`. Hints and placeholders are translated with the `fh` context. Some types have additional properties:

| Property | Type | Description |
|----------|------|-------------|
| `uppercase` | `string` | Converts the input to uppercase, e.g. for currency codes |
| `precision` | `number` | Maximum number of fractional digits |
| `on`, `off` | `checkbox` | Values stored when checked or unchecked, `true` and `false` by default |
| `accept` | `file`, `image`, `images` | Accepted file types for uploads, e.g. `application/pdf` |
| `identity` | `items` | Property that gets a generated unique ID in every item |
| `zoom` | `map` | Default OpenStreetMap zoom level (1-19) |
| `allowed` | `url` | Allowed URL schemes, `["http", "https"]` by default |
| `absolute` | `url` | Rejects relative paths and links starting with `#` or `?` |
| `rel` | `url` | `true` shows link relationship options for external links, stored in the sibling `<field>-rel` value |
| `api-type` | `autocomplete` | `GQL` searches the entries using `query`, `REST` using `url` |
| `query` | `autocomplete` | GraphQL query of the admin API, `_term_` is replaced by the search term |
| `url` | `autocomplete` | REST URL, `_term_` is replaced by the search term |
| `list-key` | `autocomplete` | Slash separated path to the list of entries in the response |
| `item-title` | `autocomplete` | Slash separated path to the label of each entry |
| `item-value` | `autocomplete` | Slash separated path to the stored value of each entry |
| `empty-text` | `autocomplete` | Text shown if no entries are found |

The `parent-page` field of the bundled `blog` element searches pages by title:

```json
"parent-page": {
    "type": "autocomplete",
    "hint": "Page whose subpages are listed",
    "api-type": "GQL",
    "query": "query{pages(filter:{title: _term_}){data{id title latest{data}}}}",
    "list-key": "pages/data",
    "item-title": "title",
    "item-value": "id"
}
```

`cms:schema:check` reports `autocomplete` fields without `options`, `query` or `url`. See `theme/schema.json` for more examples.

### Meta data of files

Extensions can store additional meta data for files next to the built-in `focus` and `size`. Define the keys with their types and limits in the `file` section of the `schema.json`:

```json
{
    "label": "Photos",
    "file": {
        "taken": {"type": "number", "step": 1, "label": "Taken"},
        "camera": {"type": "string", "max": 100, "label": "Camera"}
    }
}
```

After registering it by `Schema::register( $path, 'photos' )`, the values are stored in the `meta` property of the files using the schema name as prefix, or without prefix if `prefix: false` is passed:

```php
Files::save( $id, ['meta' => ['photos::taken' => 1784019600] + (array) $file->latest->data->meta], $user );
```

The types `color`, `date`, `markdown`, `number`, `plaintext`, `select` (without `multiple`), `string`, `switch`, `text` and `url` are supported and `min`, `max`, `step`, `pattern` and `options` are enforced. Numbers must be integers by default, set `step` to allow fractions, e.g. `"step": 0.1`. The options `allowed`, `on`, `off`, `rel`, `required` and `secret` aren't supported and `default` is ignored. `pattern` is only supported for `string`. Texts are limited to 255 characters unless `max` is set, and URLs to 2048 characters or a lower `max`. Invalid values and keys which aren't registered are rejected unless the file or one of its versions already contains them. PHP code setting `meta` directly at the `File` model isn't checked. Editors can change the values in the detail view of the files in the admin panel, using the `label` as name of the input field.

- The meta data of files is public, e.g. it's part of the JSON:API responses. Don't store confidential data like the location of private photos.
- Texts are stored unchanged and can contain HTML, so escape them in your views, e.g. by using `{{ }}` in Blade templates.
- If the extension is removed, its values stay in the files and are still public until `meta` is saved without them.
- If a limit is tightened, stored values exceeding it are kept until they are changed, but editors have to correct them before they can save the file in the admin panel.

Fields with unknown types aren't shown in the admin panel, so check your schemas after changing them:

```bash
php artisan cms:schema:check app
```

The class of the hidden `action` field is resolved by `app()->call()` with the `page` and the element `item`, so the content can come from your application:

```php
namespace App\Cms;

use Aimeos\Cms\Models\PageView;

class Promotions
{
    public function __invoke( PageView $page, object $item ): array
    {
        return \App\Models\Promotion::active()->limit( 3 )->get()->all();
    }
}
```

Anonymous responses are stored in the page cache for the `cache` minutes of the page, so set `cache` to `0` for pages whose action results must always be current.

A schema without `types` only adds elements and isn't offered as theme in the admin panel.

## Building a theme

A theme is a Composer package with a `schema.json` that also defines the page `types` and their content `sections`:

```json
{
    "label": "My theme",
    "types": {
        "page": {"sections": ["main", "footer"]},
        "blog": {"sections": ["main", "footer"]}
    },
    "content": {
        "promo": {
            "label": "Promotion",
            "description": "Highlighted offer with image and button",
            "icon": "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 24 24\">...</svg>",
            "group": "mytheme",
            "fields": {
                "title": {"type": "string", "label": "Title", "required": true}
            }
        }
    },
    "config": {
        "theme": {
            "group": "theme",
            "fields": {
                "--pico-primary": {"type": "color", "hint": "Color of links and buttons", "default": "#1E5BB8"}
            }
        }
    }
}
```

The `--pico-*` defaults should match the `:root` rules of the theme's `public/cms.css`; `cms:schema:check` verifies the color defaults. The element `description` is translated with the `sd` context and the `group` with `sg`.


```
my-theme/
├── composer.json        PSR-4 autoload and Laravel provider discovery
├── schema.json          label, types, content, meta and config definitions
├── public/              CSS, JS and images, published to public/vendor/cms/mytheme/
├── views/
│   ├── layouts/main.blade.php   Main layout, extended by all page type layouts
│   └── hero.blade.php           Overrides the core hero element
├── database/seeders/MythemeDemo.php   Optional demo content for cms:demo
└── src/MythemeServiceProvider.php
```

```php
namespace Aimeos\Cms;

class MythemeServiceProvider extends ThemeProvider
{
    protected string $name = 'mytheme';
}
```

`ThemeProvider` registers the schema and the `mytheme` view namespace, loads the JSON translations of an optional `lang/` directory, registers the admin catalog in `public/i18n/` and publishes `public/` with the `cms-theme` tag. Override `boot()` and call `parent::boot()` for additional services.

- Layouts
  - Pages of type `blog` use the first existing layout of `mytheme::layouts.blog`, `cms::layouts.blog` and `cms::layouts.page`, and the core layouts extend `mytheme::layouts.main`
  - Main layouts render [`<x-cms::head>`](#blade-components) in `<head>` and `cms::layouts.foot` at the end of `<body>`
  - `cms::elements` renders a list of content elements in sections
  - Views with the name of a core element (e.g. `hero.blade.php`) replace it for pages using the theme
- Styling and colors
  - The `--pico-*` variables of the `theme` config are pushed to the `head` stack, so the layout must render `@stack('head')` after its stylesheets
  - Themes with light and dark mode define a `theme-dark` config with the dark colors, the colors of the `theme` config then only apply to the light mode
  - The theme color is the configured or default background color, `theme-color="#0B1530"` sets a fixed one
- Assets
  - Files in `public/` are published to `public/vendor/cms/mytheme/` by `vendor:publish --tag=cms-theme`
  - `cmstheme( $page, 'hero.css' )` returns the versioned URL of the theme asset and falls back to the core theme file
- Demo content
  - `Database\Seeders\MythemeDemo` extends `Database\Seeders\AbstractDemo` and provides the demo pages created by `cms:demo`

The [bundled themes](https://github.com/aimeos/pagible/tree/master/themes) are complete examples. For AI coding agents, the [pagible-themes skill](https://github.com/aimeos/pagible/tree/master/skills/pagible-themes) describes how to build elements and themes.

### Translating schema labels

The admin panel translates the names, descriptions, groups, fields, hints and options of the `schema.json` elements using these gettext contexts:

| Context | Translated string |
|---------|-------------------|
| `st` | Element `label` (element selector and history) and element type, e.g. `mytheme::promo` (element lists); a type without translation falls back to the unprefixed name (`promo`) |
| `sd` | Element description |
| `sg` | Element group |
| `fn` | Field label, or the field name if it has no label |
| `fh` | Field hint and placeholder |
| `op` | Option label |

`ThemeProvider` registers the catalogs in the `public/i18n/` directory of the theme with `Plugin::i18n()` automatically, so they are available at `/vendor/cms/mytheme/i18n/<locale>.json` after publishing the theme assets:

```json
{"de": {
    "Promotion": {"st": "Aktion"},
    "mytheme::promo": {"st": "Aktion"},
    "Highlighted offer with image and button": {"sd": "Hervorgehobenes Angebot mit Bild und Button"},
    "Title": {"fn": "Titel"}
}}
```

Strings the admin or the core theme already translate don't need an entry. The [admin README](https://github.com/aimeos/pagible-admin#translations) describes how to extract and compile the catalogs.

### Tenant themes

In multi-tenant setups, tenants can use themes which aren't Composer packages. Set the `disk` option to a Laravel filesystem disk containing one directory per theme:

```
mytheme/
├── schema.json      Required, the directory name must match [a-zA-Z0-9-]+
├── preview.webp     Optional preview image of the theme
└── views/           Blade views like in a theme package
```

Pagible doesn't upload the themes, store them on the disk yourself. Their directories are read from the root of the disk, so use a disk whose root differs per tenant if each tenant has its own themes. The discovered themes are cached for `ttl` seconds per tenant. The views are copied to `storage/app/cms-themes/<tenant>/<theme>/` and copied again when the modification time of `schema.json` changes (checked after `ttl` seconds), so update `schema.json` last. Tenant themes are only used if a tenant is set and can't publish assets to `public/vendor/cms/`, so `cmstheme()` returns the files of the core theme for them.

## Deployment and caching

### robots.txt

The `/robots.txt` route always advertises the main and news sitemap using the
configured `sitemap` prefix. Fresh Laravel applications also contain a static
`public/robots.txt`, which the development and common production web servers serve
before Laravel routing. If it contains custom rules, first copy them into the
`robots.txt` configuration element on a root page and publish the change. Then
remove the static file to make the dynamic route reachable:

```bash
rm public/robots.txt
```

Alternatively, configure the web server to pass `/robots.txt` to Laravel even when
the static file exists.

Pagible adds the sitemap declarations after the published rules unless they are already contained.

### Authenticated page caching

Anonymous public pages are cached as complete responses by the `ServeCachedPage` middleware, which runs before the `web` middleware group. Requests with the Laravel session cookie or an `Authorization` header bypass the cache and are rendered privately. Visitors with access links get the pages cached for the visitors with the same links instead, which are only served by the application. For production:

- Register a bypass callback if your application uses other authentication indicators, e.g. an SSO cookie:

  ```php
  \Aimeos\Cms\Http\Middleware\ServeCachedPage::bypassUsing(
      fn($request) => $request->hasCookie('sso')
  );
  ```

- Configure trusted proxies, because only requests whose scheme and port (and hostname in single-domain mode) match `APP_URL` are cached
- Enable Laravel's `TrustHosts` middleware or a host allowlist in the web server, because Pagible doesn't reject unknown hosts
- In multi-tenant applications, run the tenancy initializer globally or in the `pageroute.middleware` group before `ServeCachedPage`, not in `web` (see the [Stancl tenancy section](https://github.com/aimeos/pagible-core#stancl-tenancy-mode) of the core README)
- Apply the same bypass rules in your CDN, otherwise it may return cached HTML to logged in users
- Use a shared lock-capable cache store such as Redis for the `cache` option if several application servers are running

### Security headers on cached pages

Cached pages don't contain the headers added by middleware in the `web` group, so add security-header middleware globally or to the `pageroute.middleware` group:

```php
// config/cms/theme.php
'pageroute' => [
    'middleware' => [
        \App\Http\Middleware\SecurityHeaders::class,
    ],
],
```

Static headers like HSTS can also be added by the web server or CDN.

### Restricted-page login redirects

Restricted pages throw Laravel's `AuthenticationException` for guests and return `403 Forbidden` for authenticated users without a matching frontend access value. To redirect browser guests to a login page, configure Laravel's standard guest redirect in the host application's `bootstrap/app.php`:

```php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    // ...
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(
            fn (Request $request) => route('login')
        );
    })
    // ...
    ->create();
```

The named `login` route must be public and registered before the CMS catch-all route. Requests that expect JSON receive `401 Unauthorized` instead of a redirect. Without a configured guest redirect, Laravel returns `401 Unauthorized` for restricted guest requests.

### Cache invalidation

Publishing, deleting or changing the access of a page removes its cached HTML. Pages already stored by a CDN or another external cache stay visible until their `s-maxage` expires.

### Content Security Policy

CSP directives are configured under the `csp` key, with defaults for hCaptcha and OpenStreetMap embeds. `media-src` is also used for `img-src` and allows the images, videos and icons of the demo content by default, so restrict it for production:

| Option | Env Variable | Default |
|--------|-------------|---------|
| `csp.media-src` | `CMS_CSP_MEDIA_SRC` | `https://images.unsplash.com https://media.w3.org https://assets.mixkit.co https://api.iconify.design` |
| `csp.style-src` | `CMS_CSP_STYLE_SRC` | `https://hcaptcha.com https://*.hcaptcha.com` |
| `csp.frame-src` | `CMS_CSP_FRAME_SRC` | `https://hcaptcha.com https://*.hcaptcha.com https://www.openstreetmap.org` |
| `csp.script-src` | `CMS_CSP_SCRIPT_SRC` | `https://hcaptcha.com https://*.hcaptcha.com` |
| `csp.connect-src` | `CMS_CSP_CONNECT_SRC` | `https://hcaptcha.com https://*.hcaptcha.com` |

Scripts from your own domain are only allowed if they are part of the theme (`public/vendor/cms/<theme>/*.js`), otherwise uploaded files could be executed as scripts. If your templates load other scripts, add their complete URLs and keep the defaults if you use hCaptcha, e.g. `CMS_CSP_SCRIPT_SRC="https://hcaptcha.com https://*.hcaptcha.com https://example.com/js/app.js"`. Don't allow your whole domain or directories.

## Commands

### cms:install:theme

Installs the Pagible Theme package.

```bash
php artisan cms:install:theme
```

Publishes theme files and adds hCaptcha configuration to `config/services.php`. Requires `HCAPTCHA_SITEKEY` and `HCAPTCHA_SECRET` environment variables for contact form spam protection. hCaptcha isn't checked in the `local` environment.

After updating the package or a theme, publish the theme assets again so the application serves the new files:

```bash
php artisan vendor:publish --tag=cms-theme --force
```

This copies the `public/` directories of the core theme and all theme packages to `public/vendor/cms/<theme>/`.

### cms:demo

Creates demo pages for a theme using the `Database\Seeders\<Theme>Demo` seeder of the theme, or the default demo content if it has none.

```bash
php artisan cms:demo
php artisan cms:demo --theme=mytheme
php artisan cms:demo --theme=mytheme --tenant=demo
php artisan cms:demo --all
```

| Option | Description |
|--------|-------------|
| `--theme` | Theme applied to the demo pages (default theme if empty) |
| `--tenant` | Tenant ID the demo content is created for (theme name if empty) |
| `--all` | Seeds every registered theme into its own tenant named like the theme |
| `--force` | Replaces the content in production without asking for confirmation |

Seeding first force-deletes all pages, elements, versions and files of the target tenant, so the command asks for confirmation in production. Without `--tenant`, the tenant is the theme name, so single-tenant sites must pass an empty tenant:

```bash
php artisan cms:demo --theme=mytheme --tenant=
```

### cms:schema:check

Checks the schemas of the registered themes, or only of the given ones, for unknown field types, `select` and `radio` fields without options, `autocomplete` fields without data source, missing action classes and element types without view.

```bash
php artisan cms:schema:check
php artisan cms:schema:check app estate
```

It also warns if a color default of the `theme` or `theme-dark` configuration differs from the same property in the `:root` rules of the theme's `public/cms.css`. Pages use the `cms.css` colors until an editor changes them, while the admin panel shows the schema defaults. Warnings don't change the exit code.

The command exits with code 1 if errors are found, so it can run in your CI pipeline.

## Template helpers

These PHP functions are available in all views:

| Function | Description |
|----------|-------------|
| `cms($item, $prop, $default = null)` | Returns a nested property like `title` or `data.text`, using the latest unpublished version in previews, or the default |
| `cmsasset($page, $file, $variant = null)` | Returns the URL of a file or of one of its previews (width or path), private files use the access-checked page route |
| `cmsattr($name)` | Replaces characters other than letters, digits, `-` and `_` by hyphens for use in HTML attributes |
| `cmsconfig($page, $path, $default = null)` | Returns the config value of the page or its nearest ancestor, e.g. `website.data.title` |
| `cmsfile($page, $fileId)` | Returns the file of the page with the given ID or `null` |
| `cmsjson($value)` | Encodes a value as JSON for `<script>` blocks like JSON-LD |
| `cmslink($url)` | Returns the URL if it's relative or uses `http`, `https`, `mailto` or `tel`, otherwise an empty string |
| `cmsplain($text)` | Strips common Markdown syntax and returns plain text |
| `cmsref($page, $item)` | Returns the shared element of a reference element or the element itself |
| `cmsroute($route, $params = [], $domain = null)` | Returns the URL of a page (or its redirect target) or of a named route, adding the domain in multi-domain setups |
| `cmstext($page, $file, $prop)` | Returns a file text like `description` or `transcription` in the page language or a fallback language |
| `cmstheme($page, $file, $version = true)` | Returns the URL of a theme asset with a version parameter, falling back to the core theme file |

## Blade Directives

| Directive | Description |
|-----------|-------------|
| `@element($page, $item)` | Renders a content element or a reference to a shared element with the view of the page theme for its type (falling back to the view of the package for prefixed types, `cms::<type>` and `cms::invalid`), passing its data, the page files and the result of its schema action |
| `@localDate($date, $format)` | Formats a date in the current locale: no format for day and month (e.g. "October 5"), `short`, `medium`, `long` or `full` for ICU date styles, otherwise a Carbon `isoFormat` pattern |
| `@markdown($text)` | Converts Markdown to HTML using GitHub-flavored CommonMark |
| `@text($text)` | Converts inline Markdown like emphasis, links and code to HTML without paragraphs, e.g. for headings and short texts; HTML in the text is stripped |

## Blade Components

`<x-cms::head>` renders the content of `<head>` in the main layout: charset, viewport, theme color, CSRF token for logged in users, Content-Security-Policy (built from the `cms.theme.csp.*` settings and the hashes of the custom styles and scripts of the page, omitted if `app.debug` is enabled), title, canonical URL, meta elements, favicon and the `--pico-*` variables of the `theme` config:

```blade
<x-cms::head :page="$page" :nav="$nav" />
<x-cms::head :page="$page" :nav="$nav" theme-color="#0B1530" />
```

| Attribute | Description |
|-----------|-------------|
| `page` | Current page |
| `nav` | Navigation of the layout, passed to the views of the meta elements (default: `null`) |
| `theme-color` | Fixed theme color instead of the background color of the `theme` config, not used if a `theme-dark` config exists (default: `null`) |

`<x-cms::image>` renders a responsive `<picture>` with `srcset`, lazy loading and the alt text in the page language:

```blade
<x-cms::image :page="$page" :file="$file" />
<x-cms::image :page="$page" :file="$bg" main class="background" sizes="(min-width: 768px) 50vw, 100vw" />
```

| Attribute | Description |
|-----------|-------------|
| `page` | Current page, used for the language and the URLs of private files |
| `file` | File from `$files` (e.g. `cms($files, $data->file?->id ?? null)`) |
| `main` | Main image of the page, loaded eagerly with high priority (default: `false`) |
| `sizes` | Value of the `sizes` attribute (default: `100vw`) |
| `class` | CSS class string or array |

Other attributes like `id` or `data-*` are added to the `<picture>` element.

If the file has a focal point in its meta data (`meta.focus`), the `<img>` gets its position in percent, e.g. `style="object-position: 30% 60%"`, which keeps it visible in images cropped with `object-fit: cover`.

If the size of the file is known (`meta.size`), `<x-cms::image>` and `<x-cms::video>` add the `width` and `height` attributes, so browsers reserve the space before the file is loaded. Images without a CSS width are displayed in their own size at most. Themes setting a fixed `height` for videos should set a `width` too.

`<x-cms::video>` renders a `<video>` with the title in the page language and the last preview image as poster. Without `autoplay`, it shows the player controls and loads nothing until played; with `autoplay`, it plays muted in a loop like an animated image. The slot is the fallback content for browsers without video support:

```blade
<x-cms::video :page="$page" :file="$file">{{ __('Download file') }}</x-cms::video>
<x-cms::video :page="$page" :file="$file" autoplay />
```

`<x-cms::buttons>` renders the buttons of an element (`label`, `url` and `url-rel` each) as links within `<div class="actions">` and skips buttons without a valid URL. Nothing is rendered if the list is empty:

```blade
<x-cms::buttons :buttons="$data->buttons ?? []" />
```

The layout components build the page header from the current `$page` and the `$nav` navigation passed to the layout:

```blade
<nav>
    <ul>
        <li class="brand"><x-cms::brand :page="$page" :nav="$nav" /></li>
    </ul>
    <ul>
        <x-cms::menu :page="$page" :nav="$nav" />
        <x-cms::languages :page="$page" :nav="$nav" />
    </ul>
</nav>
<x-cms::breadcrumb :page="$page" :nav="$nav" />
<x-cms::search :page="$page" />
```

| Component | Output |
|-----------|--------|
| `brand` | Link to the home page with the logo of the nearest page that has one, or the website title. `alternative` prefers the alternative logo (for dark headers), `name` replaces the website title and other attributes like `class` are added to the link |
| `menu` | One `<li>` per menu item, with a dropdown for items with sub-pages. Active links get the `active` class and the current page gets `aria-current="page"`. `:dropdown="false"` renders top-level links only, `parent` adds the parent page as first dropdown link, `highlight="contact"` adds the class `contact` to the item with that path and `link-class` adds a class to all links |
| `languages` | `<li class="languages">` with a dropdown linking all published language variants of the page, only rendered if there are at least two |
| `breadcrumb` | Breadcrumb navigation of the ancestors below the root page, only rendered for pages below the first level |
| `search` | Search dialog `#modal-search` used by the search script of the theme |

## License

MIT
