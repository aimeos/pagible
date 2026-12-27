# Pagible Admin

Admin panel for [PagibleAI CMS](https://pagible.com), built with Vue 3, Vuetify and CKEditor 5. The user interface is available in 42 languages.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). To install the full CMS, use:

```bash
composer require aimeos/pagible
```

## Contents

- [Installation](#installation)
- [Sign-in and permissions](#sign-in-and-permissions)
- [Routes](#routes)
- [Configuration](#configuration)
- [Admin Extensions](#admin-extensions)
- [Upgrading](#upgrading)
- [License](#license)

## Installation

`php artisan cms:install` of the `aimeos/pagible` package already runs the admin installer. Only if you install this package standalone, run it yourself:

```bash
php artisan cms:install:admin
```

This publishes the admin assets to `public/vendor/cms/admin` (tag `cms-admin`) and the configuration to `config/cms/admin.php` (tag `cms-config`). The admin panel is then available at `/cmsadmin` (route `cms.admin`).

The [aimeos/pagible-theme](../theme/README.md) package, which `aimeos/pagible` includes, is required for the page preview links in the admin panel.

## Sign-in and permissions

The admin panel uses the Laravel session of the `web` middleware group, and the login form checks e-mail and password with the default authentication guard of your application. If users sign in differently, e.g. via single sign-on, set the [login](#login) URL (`CMS_ADMIN_LOGIN`).

Users need at least one CMS permission to sign in, otherwise the login is rejected with "Not a CMS editor". Each panel requires its own permission:

| Panel | Permission |
|-------|------------|
| Pages | `page:view` |
| Elements | `element:view` |
| Files | `file:view` |
| Access | `access:view`, `user:access`, `user:permission` or `user:create` |
| Extension panels | The `permission` of the [panel](#registering-panels) |

All permissions, roles and how to assign them are described in the [core README](../core/README.md#permissions).

## Routes

| Route | Name | Middleware | Description |
|-------|------|------------|-------------|
| `GET /cmsadmin/{path?}` | `cms.admin` | `web` | Admin single page application, the path can be changed by `CMS_ADMIN_PATH` (`cms.admin.path`) |
| `GET /cmsadminasset/{file}/{variant?}` | `cms.admin.asset` | `web`, `auth`, `throttle:cms-admin-asset` | Latest version of files on the private disk, or one of their preview sizes; requires the `file:view` permission |
| `GET /cmsproxy` | `cms.proxy` | `web`, `auth`, `throttle:cms-proxy` | Proxy for media from external URLs; requires the `file:view` permission and a signed token |

The `cms-admin-asset` rate limiter allows 300 requests per minute per user, `cms-proxy` allows 30 requests per minute per IP address. The middleware of the proxy route can be changed with the `proxy.middleware` option.

## Configuration

All options are in `config/cms/admin.php`.

### Theme Colors

The `colors` section defines the Vuetify theme for the `light` and `dark` modes. Each mode contains a `colors` list with 24 color tokens, e.g. `background`, `surface`, `surface-light`, `primary`, `secondary`, `error`, `info`, `success`, `warning`, `text-primary`, `text-secondary`, `map-accent`, `nav-accent`, `border-light` and the `on-*` colors, and a `variables` list with Vuetify theme variables like `selected-opacity`. Color values use the 6-digit hex format (`#RRGGBB`).

### Admin Path

| Option | Env variable | Default | Description |
|--------|--------------|---------|-------------|
| `path` | `CMS_ADMIN_PATH` | `cmsadmin` | URL path of the admin panel, e.g. `adm` for `https://example.com/adm`. The admin panel uses the URL of the `cms.admin` route, so no new build is required |

### Login

| Option | Env variable | Default | Description |
|--------|--------------|---------|-------------|
| `login` | `CMS_ADMIN_LOGIN` | | URL of the application login page if users don't sign in with e-mail and password, e.g. via single sign-on. If the session expires, the admin opens this page in a new tab. The `_url_` placeholder is replaced by the admin URL, e.g. `https://example.com/login?redirect=_url_` |

### Media Proxy

| Option | Env variable | Default | Description |
|--------|--------------|---------|-------------|
| `proxy.maxsize` | `CMS_PROXY_MAXSIZE` | `10` | Maximum file size in MB downloadable via the proxy |
| `proxy.timeout` | `CMS_PROXY_TIMEOUT` | `30` | Stream timeout in seconds |
| `proxy.ttl` | `CMS_PROXY_TTL` | `3600` | Lifetime in seconds of the signed token that authenticates proxy requests; the admin refreshes it before it expires |
| `proxy.middleware` | | `['web', 'auth', 'throttle:cms-proxy']` | Middleware applied to the proxy route |

## Admin Extensions

Composer packages can add their own panels to the admin backend.

### Registering Panels

Register top-level panels, or sub-panels for the page, element or file editors, with `Aimeos\Cms\Plugin::register()` in the `boot()` method of your service provider:

```php
use Aimeos\Cms\Plugin;

if( class_exists( Plugin::class ) ) {
    // top-level panel in the navigation
    Plugin::register( 'products', [
        'label' => 'Products',
        'component' => '/vendor/cms/commerce/index.js',
        'permission' => 'product:view',
        'icon' => 'M12,2A10,10 0 0,0 2,12 ...', // SVG path data, e.g. from @mdi/js
        'i18n' => 'commerce',
        'position' => 150, // between Pages and Media
    ] );

    // additional tab in the page editor
    Plugin::register( 'page:products', [
        'label' => 'Products',
        'component' => '/vendor/cms/commerce/page.js',
        'i18n' => 'commerce',
        'position' => 250, // between Content and Page
    ] );
}
```

| Key | Description |
|-----|-------------|
| `label` | Panel name shown in the navigation or as editor tab (required) |
| `component` | URL of the component module (required) |
| `permission` | Permission required to see the panel; required for top-level panels, sub-panels inherit the permission of the editor and can be restricted further |
| `icon` | Path data (`d` attribute) of a 24x24 SVG icon for a top-level panel in the navigation, e.g. from `@mdi/js` (optional) |
| `i18n` | Translation catalog key and gettext context of the panel (optional, see [Translations](#translations)) |
| `position` | Non-negative integer weight of the panel in the navigation or of the tab in the editor, `0` shows it first. Panels with equal weight or without position (`null`, the default, appends the panel) keep their registration order (optional, see below) |

Each top-level panel also registers the permission `panel:<key>` (e.g. `panel:products`), which can be used to [limit the panels](../core/README.md#limit-admin-panels) shown to users.

The built-in panels and editor tabs have these weights:

| Location | Weights |
|----------|---------|
| Navigation | Pages `100`, Media `200`, Shared elements `300`, Users `400`, Settings `500` |
| Page editor | Editor `100`, Content `200`, Page `300` |
| Element editor | Element `100`, Used by `200` |
| File editor | File `100`, Used by `200` |

Top-level panel keys consist of `a-z`, `0-9`, `_` and `-` (e.g. `products`) and the panel is shown at `/cmsadmin/<key>`. Sub-panel keys use the editor as prefix: `page:<name>`, `element:<name>` or `file:<name>`. Registering the same key twice with a different definition throws an exception.

- The component URL must be a same-origin absolute path (e.g. `/vendor/cms/commerce/index.js`), not a full or protocol-relative URL, and it must point to a Vite-built ES module whose default export is a Vue component.
- Components are loaded lazily.
- For top-level panels, the admin supplies the application shell.

To build a component with the shared Vite configuration of the admin package:

1. Install the `vite` and `@vitejs/plugin-vue` npm packages in your project.
2. Put the component into `src/index.js` in the `admin/` directory of your package.
3. Run `vite build --config <path>/plugin/vite.config.js` in that directory, where `<path>` is `vendor/aimeos/pagible-admin` when installed with Composer. It builds `src/index.js` to `dist/index.js`, inlines the CSS into the module and keeps `vue`, `vue-router`, `vuetify` (composables like `useDisplay`), `graphql-tag` and `vue-draggable-plus` (sortable lists) external, which the admin provides.
4. Publish `dist/` to the public directory, e.g. `public/vendor/cms/<key>`, with the `cms-admin` tag.

The admin injects these shared objects into all extension components:

| Injection | Description |
|-----------|-------------|
| `apollo` | Shared Apollo GraphQL client |
| `can` | Checks the permissions of the signed-in user like the admin, `can('page:save')` or `can(['page:save', 'page:add'])` for any of them |
| `confirm` | Purge confirmation, `await confirm.purge([{ name, info }], hint)` resolves to `true` if confirmed |
| `fileUrl` | Builds the URL of a public or private file for the admin, `fileUrl(file, path = null)` returns the URL of the original or of the given preview path |
| `messages` | Snackbar message store |
| `pageUrl` | Builds the frontend URL of a page, `pageUrl(page, absolute = false)` uses the `domain` and `path` of the page |
| `pluginAside` | Adds the filter sidebar to top-level panels, `null` in editor sub-panels |

To open the editors of the admin, use the route names `page:detail`, `file:detail` and `element:detail`, e.g. `this.$router.push({ name: 'page:detail', params: { id } })`.

`pluginAside(content, defaults)` shows the filter sidebar of the core list views together with its toggle button in the app bar. `content` is a function returning the filter groups, so translated labels stay up to date, and `defaults` contains the initial filter values used on reset. It returns the reactive filter, which the admin stores per user:

```js
export default {
  inject: { pluginAside: { default: null } },

  data() {
    const defaults = { status: null }
    return { filter: this.pluginAside?.(() => this.asideContent, defaults) ?? defaults }
  },

  computed: {
    asideContent() {
      return [{
        key: 'status',
        title: this.$pgettext('commerce', 'Status'),
        items: [
          { title: this.$pgettext('commerce', 'All'), icon: mdiPlaylistCheck, value: { status: null } },
          { title: this.$pgettext('commerce', 'Active'), icon: mdiCheckCircleOutline, value: { status: true } }
        ]
      }]
    }
  }
}
```

### Shared Components

Extensions should use the Vuetify and CMS components provided by the host, which the admin registers globally. This keeps a single Vuetify runtime and gives extensions the same form, layout, list, feedback and navigation primitives as the core admin. Components declared by the extension itself are preserved.

CMS components are loaded only when rendered:

| Component | Description |
|-----------|-------------|
| `CmsActionMenu` | Responsive action menu/dialog shell |
| `CmsDialog` | Standard dialog with header, content and actions |
| `CmsFilePicker` | Media dialog; accepts `v-model` and optional `filter` and `grid` props, emits `add` with the selected file |
| `CmsLoadingSpinner` | Shared loading indicator |
| `CmsMarkdown` | Sanitized Markdown text, e.g. generated by AI models; pass the Markdown in the `text` prop |

Extensions must register other components themselves.

### Translations

Extensions keep their translations in their own package:

1. Use the catalog key as the panel's `i18n` value. The catalog is loaded from the split JSON files published to `/vendor/cms/<key>/i18n/`.
2. For other locations, register the catalog URL with `Plugin::i18n()` before, e.g. `Plugin::i18n( 'commerce', '/assets/commerce/{locale}.json' )`. Like the component URL, it must be a same-origin absolute path and contain one `{locale}` placeholder.
3. Use the same key as gettext context for all extension strings, e.g. `$pgettext('commerce', 'Products')`.

The shared configuration in `plugin/gettext.config.mjs` extracts and compiles the strings with the `vue3-gettext` command line tools for the same languages as the admin. Run it in the `admin/` directory of your package:

```bash
vue-gettext-extract --config <path>/plugin/gettext.config.mjs
vue-gettext-compile --config <path>/plugin/gettext.config.mjs
```

The PO files are stored in `i18n/` and the compiled JSON files in `public/i18n/`, which Vite copies to `dist/i18n/` when building the plugin. Publishing `dist/` then makes the catalogs available in `/vendor/cms/<key>/i18n/`.

The admin loads the catalog of the active locale into its shared gettext instance without overwriting the core or other package contexts. Regional locales like `pt-BR` and `zh-TW` use the messages of their base language (`pt`, `zh`) if they are missing in the regional catalogs. All labels and messages of extensions must be translated.

How themes translate the elements of their `schema.json` is described in the [theme README](../theme/README.md).

## Upgrading

The admin panel serves a published copy of its assets, so publish them again after each update, otherwise the old version stays active:

```bash
php artisan vendor:publish --tag=cms-admin --force
```

## License

PagibleAI CMS Admin is licensed under the [MIT](LICENSE) license.
