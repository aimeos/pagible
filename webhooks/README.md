# Pagible Webhooks

Signed, tenant-scoped webhook notifications for [PagibleAI CMS](https://pagible.com) lifecycle events,
delivered through the Laravel queue.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Installation

```bash
composer require aimeos/pagible-webhooks
php artisan cms:install:webhooks
php artisan migrate
```

`php artisan cms:install` of `aimeos/pagible` runs `cms:install:webhooks` automatically if the package is installed.

`cms:install:webhooks` publishes the configuration file to `config/cms/webhooks.php` and the admin
panel assets to `public/vendor/cms/webhooks`, then clears the Lighthouse schema cache so the GraphQL
operations become available. The migration creating the `cms_webhooks` table is loaded from the
package.

The GraphQL operations require the `aimeos/pagible-graphql` package and the admin panel requires
`aimeos/pagible-admin`. Without them, subscriptions can only be managed
[in code](#managing-subscriptions-in-code).

Editors need the `config:webhook` [permission](../core/README.md#permissions) to see the webhook panel in the admin and to use the
GraphQL operations.

Enable webhooks and run a dedicated worker on an asynchronous queue connection:

```dotenv
CMS_WEBHOOKS_ENABLED=true
CMS_WEBHOOKS_QUEUE_CONNECTION=redis
CMS_WEBHOOKS_QUEUE=cms-webhooks
```

```bash
php artisan queue:work redis --queue=cms-webhooks
```

The `sync` driver delivers immediately without a worker, but failed deliveries aren't retried. The
`null` driver queues nothing and logs `cms.webhook.delivery_blocked` with the reason `invalid_queue`.

### Updating

After updating the package with `composer update`, publish the admin panel assets again so the browser loads the new version:

```bash
php artisan vendor:publish --tag=cms-admin --force
```

## Configuration

Settings are in `config/cms/webhooks.php`:

| Key | Default | Description |
|-----|---------|-------------|
| `enabled` | `false` | Turn webhooks on (`CMS_WEBHOOKS_ENABLED`) |
| `queue.connection` | app default | Queue connection (`CMS_WEBHOOKS_QUEUE_CONNECTION`) |
| `queue.name` | `cms-webhooks` | Queue name (`CMS_WEBHOOKS_QUEUE`) |
| `timeout` | `10` | Seconds to wait for the response |
| `limit` | `25` | Subscriptions per tenant |
| `endpoints` | `[]` | [Operator endpoints](#operator-endpoints) for internal services |
| `deny_cidrs` | `[]` | IP addresses and CIDR ranges denied for all destinations, e.g. `['10.1.0.0/16', '10.2.0.5']` |

Lowering the limit doesn't delete existing subscriptions, but none can be added until the tenant is
below the limit again. An invalid `deny_cidrs` entry blocks all deliveries until it's fixed.

## Operations

A broken webhook configuration never stops the application, it only stops the affected deliveries.
Run the check on every deploy. It lists each problem with the setting to fix and fails if there are any:

```bash
php artisan cms:webhooks:check
```

The command also reports:

* a queue `retry_after` (or broker visibility timeout) too low for the delivery timeout
* an `array` or `null` cache store, which can't pause destinations or throttle the log entries
  across servers
* subscriptions whose secrets were encrypted with a key that isn't available any more. This is only
  a warning because only the tenants can rotate their secrets.

### Workers and timeouts

Each destination is a separate job and a slow endpoint occupies a worker for up to the HTTP
timeout. Monitor queue depth, oldest job age and failed jobs, and add workers if scheduled
publications create bursts.

Workers abort a delivery that takes much longer than `timeout`, so keep the queue's `retry_after` above it (`cms:webhooks:check` reports a value that's too low), otherwise running deliveries are released twice. Configure short DNS resolver timeouts on the worker hosts, because slow name servers count against the delivery time.

### Retries

Temporary failures pause **all** deliveries to that destination for 30 seconds, and consecutive ones
for 2, 10 and then 30 minutes each:

* timeouts, connection, TLS and DNS errors
* HTTP 408, 425, 429 and 5xx responses

A `Retry-After` header in seconds extends the pause, up to 30 minutes.
After the pause, one delivery probes the destination while the others wait. Any other response,
including 4xx, resets the backoff and resumes all deliveries. Responses like 400, 404 or 410 are
terminal and never retried. Unexpected errors, e.g. database errors, go to the exception handler and
are retried with the same delays.

Deliveries still queued after 24 hours are dropped and logged as `cms.webhook.delivery_expired`.

The pause state lives in the application cache, which must be shared by all servers and workers.
Without it, deliveries are retried one by one.

Deliveries that can't be pushed to the queue, e.g. because the queue server is down, are lost. The
error is reported to the exception handler and the subscriptions show "Queue unavailable".

Pagible doesn't limit the payload size, so the queue backend and the receivers must accept the
encrypted queue messages and HTTP requests.

### Log entries

Entries are written to the log channel configured in `cms.watch.channel` (`CMS_LOG_CHANNEL`). Warnings fall back to the default log channel if it isn't set, while informational entries like `cms.webhook.delivered` are only logged if it's set. `delivery_retried`, `delivery_expired`, `delivery_blocked`, `endpoint_invalid`, `extra_dropped` and `extra_failed` are logged at most once every 10 minutes for the same problem and destination:

| Entry | Logged when |
|-------|-------------|
| `cms.webhook` | A subscription was `created`, `updated`, `secret_rotated` or `purged`, with the editor, ID, status, events, endpoint and changed fields |
| `cms.webhook.delivered` | An operator endpoint received a delivery (only if `CMS_LOG_CHANNEL` is set) |
| `cms.webhook.delivery_retried` | A delivery failed temporarily, with the reason and HTTP status |
| `cms.webhook.delivery_failed` | A delivery failed for good |
| `cms.webhook.delivery_expired` | A delivery was queued for more than 24 hours, i.e. workers can't keep up or were stopped too long |
| `cms.webhook.delivery_blocked` | Nothing was queued because of `invalid_queue`, `queue_failed` or `invalid_policy` |
| `cms.webhook.endpoint_invalid` | An operator endpoint is misconfigured and was skipped |
| `cms.webhook.extra_dropped` | Fields added by `WebhookConfig::payload()` exceeded 1 KB or couldn't be encoded as JSON for some changes and were left out, with the event name |
| `cms.webhook.extra_failed` | The callback of `WebhookConfig::payload()` failed, with the event name, the exception class and the location where it was thrown, the event was sent without the fields |

## Subscriptions

Tenants manage their subscriptions in the admin panel or through GraphQL. All operations require
the `config:webhook` permission:

| Operation | Type | Description |
|-----------|------|-------------|
| `cmsWebhooks` | Query | Subscriptions of the current tenant |
| `cmsWebhookEvents` | Query | Event names that can be subscribed to |
| `cmsWebhookServer` | Query | Server status, e.g. if webhooks are disabled or blocked |
| `addWebhook` | Mutation | Create a subscription, returns the secret |
| `saveWebhook` | Mutation | Change events, status and name |
| `rotateWebhook` | Mutation | Create a new secret, returns it |
| `pingWebhook` | Mutation | Send a test event |
| `purgeWebhook` | Mutation | Delete up to 100 subscriptions |


* New subscriptions are inactive unless created with `status: true`.
* The secret is only returned by the create and rotate operations, store it then.
* The URL isn't returned, only the `endpoint` without the query string and the last path segment,
  which may contain credentials, e.g. `https://hooks.slack.com/services/T0/B0/` for
  `https://hooks.slack.com/services/T0/B0/XXXX`.
* The URL can't be changed, delete the subscription and add a new one instead. The new one gets its
  own secret, so requests signed for one destination can't be replayed to the other.
* The optional `name` (up to 100 characters, e.g. "Shop sync") tells subscriptions to the same
  endpoint apart. Names are visible to all webhook editors, so don't put secrets in them. In
  GraphQL, an omitted `name` keeps the current one and an empty one removes it.
* Changing the events cancels queued deliveries of the removed events. Queued deliveries are dropped
  while the subscription is inactive.
* Rotating the secret keeps the status and queued deliveries. For 24 hours, requests are signed with
  the new and the previous secret, and rotating again drops the older one.
* "Test" in the edit dialog of the admin panel (`pingWebhook` mutation) immediately sends a signed
  `webhook.ping` event, even to inactive subscriptions, and returns the HTTP status or the error.
  Test events aren't retried and don't change the health, but a successful one resumes a paused
  destination.
* GraphQL returns dates in UTC, e.g. `2026-09-15T12:00:00.000000Z`.

### Health

After each attempt, `last_success_at` or `last_error` (reason, HTTP
status and time) is updated. The admin panel shows the last error, paused subscriptions with the end
of the pause (`paused_until`), and a warning above the list if webhooks are disabled or blocked
(`cmsWebhookServer` in GraphQL). Response bodies aren't read, only the HTTP status
counts.

| Reason | Meaning |
|--------|---------|
| `http_error` | HTTP error status, 3xx is shown as "Redirects aren't followed" |
| `timeout`, `connection_failed`, `resolution_failed`, `transport_error` | Network errors |
| `response_headers_too_large` | The response headers are too large |
| `destination_not_allowed` | The URL points to a denied address |
| `invalid_policy` | Blocked because of an invalid `deny_cidrs` entry |
| `queue_failed` | The delivery couldn't be pushed to the queue |
| `invalid_encryption` | The secret can't be decrypted with the current keys |
| `delivery_failed` | The queue worker failed |

## Application integrations

### Managing subscriptions in code

`Aimeos\Cms\WebhookManager` offers the operations of the admin panel, e.g. to create a subscription for each new tenant. All methods work in the current tenant and require a user with the `config:webhook` permission. Without user (`null`), they throw a `PermissionException` unless they run inside `Permission::system()`, e.g. in a listener for new tenants:

```php
use Aimeos\Cms\Permission;
use Aimeos\Cms\WebhookManager;

$result = app( WebhookManager::class )->add( 'https://example.com/hooks/cms', ['page.published'], true, $user, 'Shop sync' );

$result['webhook']->id; // subscription ID for save(), rotate(), ping() and purge()
$result['secret'];      // returned only once, store it now

// without user, e.g. when a new tenant is created
$result = Permission::system( fn() => app( WebhookManager::class )->add( 'https://example.com/hooks/cms', ['page.published'], true, null ) );
```

`save( $id, $events, $status, $user, $name )` changes the events, status and name, `rotate( $id, $user )` returns a new secret, `ping( $id, $user )` sends a test event and `purge( $ids, $user )` deletes subscriptions.

### Adding payload fields

Add fields of your application to the changes in the `boot()` method of a service provider, e.g. the public URL of a page or the ID of a related record. The callback receives all changes of an event at once, so bulk events need only one query, and returns the fields per change ID:

```php
use Aimeos\Cms\Events\Change;
use Aimeos\Cms\WebhookConfig;

WebhookConfig::payload( function( array $changes, string $event ) {
    $ids = array_map( fn( Change $change ) => $change->id, $changes );

    // all changes of an event belong to the same tenant
    return Product::where( 'tenant_id', $changes[0]->tenant )->whereIn( 'page_id', $ids )->pluck( 'sku', 'page_id' )
        ->map( fn( string $sku ) => ['sku' => $sku] )
        ->all();
} );
```

* The fields are added as `extra` object to the data of each change, so they never collide with the fields of the CMS. Changes without fields have no `extra` key.
* Each delivery is queued as a separate job containing the whole payload and bulk events contain up to 1000 changes, so the fields of a change are limited to 1 KB as JSON. Larger ones and fields which can't be encoded as JSON, e.g. due to invalid UTF-8, are dropped and logged as `cms.webhook.extra_dropped`, the fields of the other changes are kept.
* Add IDs or short values receivers can look up instead of content, because queues limit the job size too.
* The callback runs after the database transaction is committed but before the deliveries are queued, so keep it fast. If it throws an exception, the event is delivered without the fields and the error is logged as `cms.webhook.extra_failed`.
* The callback runs in the tenant of the changes, so `Tenancy::value()` and the CMS models use the right tenant even in commands and queue workers. Limit queries of your own models to `$change->tenant` if they don't use the CMS tenancy.
* The fields are readable by everyone with the `config:webhook` permission, who can send the payloads to any URL, and by all operator endpoints, so only add fields these users are allowed to see in your application.
* All subscriptions of the tenant and all endpoints receive the same payload and webhook URLs usually point to other systems, so don't add confidential or personal data like names and e-mail addresses of editors or customers.
* `WebhookConfig::payload( null )` removes the callback.

### Reacting in the same application

To react to content changes within your Laravel application, listen to the CMS events directly instead of sending webhooks to yourself. `Change::listen()` of the core package passes the same changes, also from queued listeners, without HTTP requests and signatures:

```php
use Aimeos\Cms\Events\Change;

Change::listen( ['published', 'dropped'], \App\Listeners\SyncShop::class );
```

## Receiving webhooks

These events are sent:

* `page.published`, `page.moved`, `page.deleted`, `page.restored`, `page.purged`
* `element.published`, `element.deleted`, `element.restored`, `element.purged`
* `file.published`, `file.deleted`, `file.restored`, `file.purged`

The payload contains the event name, the tenant, the UTC event time (the same for all attempts) and
the content and version IDs. Page events also contain the route if available:

```json
{
  "event": "page.published",
  "tenant_id": "tenant",
  "timestamp": "2026-09-14T12:00:00.000+00:00",
  "data": {
    "id": "01995d6a-cb84-7218-9bb9-79063c4bf681",
    "version_id": "01995d6a-cb84-7218-9bb9-79063c4bf682",
    "path": "products/example",
    "domain": "example.com",
    "lang": "en",
    "extra": {"sku": "P-1001"}
  }
}
```

The optional `extra` object contains the [fields added by the application](#adding-payload-fields). Bulk events contain an ordered array of `{id, version_id}` references in `data` (without `version_id` for items removed from the trash by the scheduler because their versions don't exist any more), page references also
contain the `lang` of the page variant. Fetch the details through the CMS API if needed.

The `page.deleted`, `page.restored` and `page.purged` events tell by `lang` what has been affected: If
`lang` is set, only the page variant in that language has been deleted, restored or purged. If `lang` is
missing, the whole page including all its language variants has been affected.

With a `Tenancy` callback registered, events without a tenant are dropped, so don't use the default
(empty) tenant ID for a site in multi-tenant installations.

### Verifying requests

Requests are signed like [Standard Webhooks](https://www.standardwebhooks.com), so their
[libraries](https://github.com/standard-webhooks/standard-webhooks) can verify them:

* `webhook-id`: delivery ID, the same for all attempts
* `webhook-timestamp`: Unix time of the attempt
* `webhook-signature`: `v1,<base64 hmac>`, space separated if signed with two secrets during a rotation

Without a library, verify each request before processing it:

1. Reject missing or malformed headers.
2. Reject a `webhook-timestamp` outside your allowed clock skew, e.g. five minutes.
3. Compute `v1,` + base64 of the HMAC-SHA256 over `<webhook-id>.<webhook-timestamp>.<raw body>`,
   keyed with the base64 decoded part of the secret after `whsec_`.
4. Accept the request if any received signature matches in a constant-time comparison.
5. Claim the `webhook-id` atomically and return 2xx for duplicates. Keep the claims for at least
   24 hours plus the clock skew.

A Laravel receiver (in `routes/api.php` or excluded from CSRF verification):

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

Route::post( '/hooks/cms', function( Request $request ) {

    $id = (string) $request->header( 'webhook-id' );
    $time = (string) $request->header( 'webhook-timestamp' );
    $signatures = explode( ' ', (string) $request->header( 'webhook-signature' ) );

    if( $id === '' || !ctype_digit( $time ) || abs( time() - (int) $time ) > 300 ) {
        abort( 401 );
    }

    // The key is the base64 part of the "whsec_..." secret and the body is the raw one,
    // not the decoded and re-encoded JSON
    $key = base64_decode( substr( (string) config( 'services.cms.webhook_secret' ), 6 ) );
    $hmac = hash_hmac( 'sha256', $id . '.' . $time . '.' . $request->getContent(), $key, true );
    $expected = 'v1,' . base64_encode( $hmac );

    if( !array_filter( $signatures, fn( $signature ) => hash_equals( $expected, $signature ) ) ) {
        abort( 401 );
    }

    // Delivered before: 24 hours delivery age plus 5 minutes clock skew
    if( !Cache::add( 'cms-delivery:' . $id, true, 86700 ) ) {
        return response()->noContent();
    }

    try {
        $event = json_decode( $request->getContent(), true, 512, JSON_THROW_ON_ERROR );
        // Process $event['event'] and $event['data'] ...
    } catch( \Throwable $e ) {
        Cache::forget( 'cms-delivery:' . $id ); // so the retry isn't skipped
        throw $e;
    }

    return response()->noContent();
} );
```

Deliveries can arrive out of order, so treat each one as a hint and fetch the current state through
the CMS API, or ignore events older than the last one processed for the same item. Return 2xx for
events you don't handle, e.g. `webhook.ping`, so they aren't recorded as failed.

## Destination security

|  | Subscriptions | Operator endpoints |
|--|---------------|--------------------|
| Scheme and port | HTTPS on port 443 | HTTP or HTTPS on any port |
| Private and loopback addresses | Blocked | Allowed |
| Link-local (e.g. `169.254.169.254`), multicast, transition and reserved addresses | Blocked | Blocked |
| `deny_cidrs` | Blocked | Blocked |
| Host names from `/etc/hosts` | No | Yes |

For both, redirects and environment proxies are disabled. The host name is resolved right before each
call and the delivery is rejected if it resolves to no allowed address.

## Operator endpoints

Internal services such as search indexers or cache purgers are configured in
`config/cms/webhooks.php` instead of the admin panel. They receive the events of all tenants, which
the `tenant_id` of the payload tells apart:

```php
'endpoints' => [
    'indexer' => [
        'url' => env( 'CMS_WEBHOOK_INDEXER_URL' ),        // e.g. http://indexer:8080/cms
        'secret' => env( 'CMS_WEBHOOK_INDEXER_SECRET' ),  // "whsec_..." or a list
        'events' => ['page.published', 'page.deleted'],
    ],
],
```

* Names may contain letters, digits, `_` and `-`.
* Create secrets with `echo "whsec_$(openssl rand -base64 32)"`. To rotate one, use a list of the new
  and the previous secret, empty entries are ignored:
  `'secret' => [env( 'CMS_WEBHOOK_INDEXER_SECRET' ), env( 'CMS_WEBHOOK_INDEXER_PREVIOUS_SECRET' )]`
* Prefer HTTPS if the traffic leaves the host. Certificates of a private CA must be trusted by the
  worker hosts, e.g. added with `update-ca-certificates` or by the `curl.cainfo` setting in `php.ini`.
* Endpoints are validated for each event. Invalid ones are skipped and logged while all others still
  receive the event.
* A changed URL or secret applies to queued deliveries too, removing an event cancels its queued
  deliveries. If the old URL was paused, the new one waits until the pause ends.
* Endpoints aren't shown in the admin panel and report through the log only.

## Maintenance

### Rotating `APP_KEY`

Secrets and queued deliveries are encrypted with the application key and aren't re-encrypted with a
new one. Keep the old key in `APP_PREVIOUS_KEYS` so they can still be decrypted. If the key was
rotated because it leaked, consider the secrets compromised too and let the tenants rotate them.

Once the old key is removed, deliveries still queued with it fail, and subscriptions whose secret
wasn't rotated since fail without retries until the tenant rotates the secret or deletes them. The
admin panel asks for the rotation and `php artisan cms:webhooks:check` reports the number of affected
subscriptions.

### Removing a tenant

Subscriptions are stored in the `cms_webhooks` table by `tenant_id`, so delete them together with the
other data of the tenant. Queued deliveries of deleted subscriptions are dropped.

## License

[MIT](LICENSE)
