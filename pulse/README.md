# Pagible Pulse

Laravel Pulse dashboard integration for [PagibleAI CMS](https://pagible.com), covering GraphQL, MCP, search, contact forms, page requests, JSON:API requests, and CDN purges.

This package is an optional add-on for the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). Install it separately when Laravel Pulse metrics are needed.

## Installation

### 1. Install the package

The package requires PHP 8.2 or newer and a working PagibleAI CMS installation (`aimeos/pagible-core`). Laravel Pulse 1.7 or newer is installed automatically as a dependency:

```bash
composer require aimeos/pagible-pulse
```

Laravel registers the service provider through package discovery.

### 2. Prepare Laravel Pulse

Publish the Pulse configuration and migrations, then create its tables:

```bash
php artisan vendor:publish --provider="Laravel\Pulse\PulseServiceProvider"
php artisan migrate
```

Pulse can be switched off entirely with `PULSE_ENABLED=false`. For higher-traffic sites, configure its ingest driver as described in the [Laravel Pulse documentation](https://laravel.com/docs/pulse).

### 3. Publish the CMS dashboard

```bash
php artisan cms:install:pulse
```

`php artisan cms:install` of `aimeos/pagible` runs this command automatically if the package is installed.

This publishes the Pulse dashboard containing the CMS cards to `resources/views/vendor/pulse/dashboard.blade.php` (tag `cms-pulse-dashboard`).

The published dashboard replaces the default cards of Laravel Pulse with the CMS cards. If `resources/views/vendor/pulse/dashboard.blade.php` already exists, it isn't overwritten. In this case, add the CMS cards to your existing dashboard instead, one per configured card, e.g.:

```blade
<livewire:cms-metric-card metric="graphql" cols="4" />
```

To customize the shared metric-card view, publish it to `resources/views/vendor/cms-pulse`:

```bash
php artisan vendor:publish --tag=cms-pulse-views
```

As long as the copy exists, it's used instead of the package view, so updates of the package view don't apply.

The dashboard is available at `/pulse` of your application.

### 4. Grant dashboard access

The `viewPulse` gate requires the authenticated user to hold the `pulse:view` CMS permission and have access to the current tenant.

```bash
php artisan cms:user -a admin editor@example.com
# or
php artisan cms:user -a editor -a pulse:view editor@example.com
```

To use your own rules instead, define the `viewPulse` gate in the `boot()` method of any service provider. This package only defines the gate if none exists or if it's the default gate of Laravel Pulse.

## How metrics are collected

Metrics are recorded per tenant as `cms_<source>` Pulse entries. Pulse is independent of the structured audit log, so `cms.watch.channel` does not need to be enabled.

High-volume page, search, and JSON:API observations are sampled with `cms.watch.sample` (`CMS_WATCH_SAMPLE`, default `1.0`, i.e. all requests). GraphQL, MCP, contact and CDN metrics are always recorded completely, like the content, auth and contact entries of the audit log.

| Card | Metrics |
|------|---------|
| Page requests | Page views by path, domain and HTTP status, including latency |
| Search | Search activity by domain and language, including latency |
| Contact | Contact-form submissions and latency |
| JSON:API | Read and search activity by domain, including latency |
| GraphQL | Operations by domain, latency and success rate |
| MCP | Tool calls by domain, latency and success rate |
| CDN purges | Purges and full clears per CDN client, latency and success rate |

Metrics are collected from the time the package is installed; existing activity is not backfilled.

## Configuring cards

Publish `config/cms/pulse.php` to change the cards:

```bash
php artisan vendor:publish --provider="Aimeos\Cms\PulseServiceProvider" --tag=cms-config
```

Cards are keyed by observation source and rendered in configuration order. Each reads the corresponding `cms_<source>` metric with count, average duration, and maximum duration. Remove an entry to hide a card. The options per card are:

| Option | Default | Description |
|--------|---------|-------------|
| `title` | | Heading shown on the card |
| `group` | `action` | Field the rows are grouped by |
| `details` | `[]` | Fields shown in the detail line of each row |
| `success` | `false` | Adds the success rate to the detail line |
| `requires` | `[]` | Class names that must exist for the card to appear, e.g. the service provider of the producing package |

```php
'cards' => [
    'graphql' => [
        'title' => 'GraphQL',
        'details' => ['domain'],
        'success' => true,
        'requires' => ['Aimeos\\Cms\\GraphqlServiceProvider'],
    ],

    'custom' => [
        'title' => 'Custom',
        'details' => ['domain'],
    ],
],
```

Emit the matching observation from the producing package:

```php
use Aimeos\Cms\Watch;

Watch::observe(
    source: 'custom',
    action: 'import',
    durationMs: $duration,
    dimensions: ['domain' => $domain],
);
```

## License

[MIT](LICENSE)
