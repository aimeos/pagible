# Pagible Metrics

Page metrics and keyword research for [PagibleAI CMS](https://pagible.com). It adds:

- a **Metrics** tab to the page editor of the admin panel (views, visits, conversions, Google Search queries and page speed), requires `aimeos/pagible-admin`
- the `metrics` GraphQL mutation used by the admin panel, requires `aimeos/pagible-graphql`
- the `get-page-metrics`, `get-keyword-volume` and `get-related-keywords` MCP tools, require `aimeos/pagible-mcp`; all three are also available in the AI chat of the admin panel

Page metrics come from the [Laravel Analytics Bridge](https://github.com/aimeos/laravel-analytics-bridge) and keyword data from the [Laravel Keywords Bridge](https://github.com/aimeos/laravel-keywords-bridge).

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible) and installed by default with:

```bash
composer require aimeos/pagible
```

## Configuration

The analytics driver and its credentials are configured in `config/analytics-bridge.php`, published by `cms:install:metrics`. The default driver is `none`, set `ANALYTICS_DRIVER` to `cloudflare`, `ga4` or `matomo` and add the credentials of the driver, e.g. `MATOMO_URL`, `MATOMO_TOKEN` and `MATOMO_SITEID`. Google Search data uses `GOOGLE_AUTH` (base64 encoded JSON credentials of a Google service account) and page speed data `CRUX_API_KEY`.

For keyword research, install one of the drivers and set `KEYWORDS_DRIVER` and its credentials in `.env`, e.g. `KEYWORDS_DRIVER=semrush` and `SEMRUSH_API_KEY`. The keywords bridge reads its settings from the environment, so publishing `config/keywords-bridge.php` is optional:

```bash
composer require aimeos/laravel-keywords-google
# or aimeos/laravel-keywords-ahrefs, aimeos/laravel-keywords-semrush
```

The analytics drivers are separate packages too, e.g. `aimeos/laravel-analytics-matomo`. The `cloudflare` driver expects the Zone ID of the domain in `CLOUDFLARE_SITETAG` and an API token with the Zone Analytics Read permission in `CLOUDFLARE_TOKEN`; it reads the HTTP traffic of the zone, so the site must be proxied through Cloudflare. The full setup of each service is described in [Install the Metrics Package](https://pagible.com/install-metrics-package).

## Caching

Page metrics are cached for one hour per source (analytics, Google Search, queries and page speed) and keyword data for seven days. The `days` argument of the mutation and the MCP tool accepts 1 to 90 days and defaults to 30.

## Permissions

Users need the `page:metrics` permission to see the Metrics tab and to use the GraphQL mutation and the MCP tools. See [Permissions](../core/README.md#permissions) for how to grant it.

## Admin panel

The Metrics tab is an admin panel plugin. `cms:install:metrics` doesn't publish its assets, so publish them after installing and again after each update of the package:

```bash
php artisan vendor:publish --tag=cms-admin --force
```

## Commands

### cms:install:metrics

Installs the Pagible Metrics package.

```bash
php artisan cms:install:metrics
```

Publishes `config/analytics-bridge.php` and clears the Lighthouse schema cache if the GraphQL package is installed, so the `metrics` mutation becomes available.

## License

[MIT](LICENSE)
