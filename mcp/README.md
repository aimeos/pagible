# Pagible MCP

MCP server for [PagibleAI CMS](https://pagible.com) with tools for managing pages, elements, files and frontend access. Other Pagible packages add their own tools when installed:

- **AI**: content refinement, translation, file descriptions, audio transcription and image generation and editing
- **Metrics**: page metrics, keyword volume and related keywords

See [MCP.md](MCP.md) for setup and usage.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

## Route

Register the server in `routes/ai.php` with the authentication guard of your application and the `cms-mcp` rate limiter (120 requests per minute and user):

```php
use Laravel\Mcp\Facades\Mcp;

Mcp::oauthRoutes();
Mcp::web('/mcp/cms', \Aimeos\Cms\Mcp\CmsServer::class)->middleware(['auth:api', 'throttle:cms-mcp']);
```

The `auth:api` guard and `Mcp::oauthRoutes()` require Laravel Passport, which lets MCP clients sign in by OAuth. Set it up as described in [MCP.md](MCP.md#server-setup) or use another authentication guard of your application instead.

To change the limit, register a limiter with the same name by `RateLimiter::for('cms-mcp', ...)` in the `boot()` method of your application service provider.

## Tools

The package provides these tools, which are only offered to users with the required [permissions](../core/README.md#permissions):

| Area | Tools |
|------|-------|
| General | `get-access`, `get-locales`, `get-schemas` |
| Pages | `get-page`, `get-page-tree`, `get-page-history`, `search-pages`, `add-page`, `save-page`, `set-page-access`, `add-page-link`, `publish-page`, `drop-page`, `drop-page-variant`, `restore-page`, `restore-page-variant`, `move-page`, `copy-page` |
| Elements | `get-element`, `search-elements`, `add-element`, `save-element`, `publish-element`, `drop-element`, `restore-element` |
| Files | `get-file`, `search-files`, `add-file`, `relocate-file`, `save-file`, `publish-file`, `drop-file`, `restore-file` |

Each tool requires the `<resource>:<action>` permission of its name, e.g. `page:save` for `save-page` or `file:publish` for `publish-file`. Exceptions are the read tools of pages, elements and files (`get-page`, `get-page-tree`, `get-page-history`, `search-pages`, etc.), which need `page:view`, `element:view` or `file:view`, `restore-*` (`page:keep`, `element:keep`, `file:keep`), `copy-page` (`page:add`), `set-page-access` and `add-page-link` (`page:access`), `get-access` (`access:view`) and the variant tools (`variant:drop`, `variant:keep`, also granted by `page:drop` and `page:keep`). `get-locales` and `get-schemas` are available to all users with any CMS permission.

## Custom tools

Your application can offer its own tools next to the CMS tools, e.g. to give agents access to your orders. Extend `Aimeos\Cms\Tools\Tool`, which checks the permissions in `PERMISSIONS` before calling `run()` and hides the tool from users without them (an empty list denies access to everyone):

```php
namespace App\Mcp;

use Aimeos\Cms\Tools\Tool;
use App\Models\Order;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-orders')]
#[Description('Returns the latest orders with their ID, status and total.')]
class GetOrders extends Tool
{
    protected const PERMISSIONS = ['order:view'];

    public function schema( JsonSchema $schema ) : array
    {
        return [
            'limit' => $schema->integer()->description( 'Number of orders, 10 by default' ),
        ];
    }

    protected function run( Request $request ) : ResponseFactory
    {
        $v = $request->validate( ['limit' => 'nullable|integer|min:1|max:50'] );
        $orders = Order::latest()->limit( $v['limit'] ?? 10 )->get( ['id', 'status', 'total'] );

        return Response::structured( ['orders' => $orders->toArray()] );
    }
}
```

Register the tool and its permission in the `boot()` method of a service provider:

```php
use Aimeos\Cms\Mcp\CmsServer;
use Aimeos\Cms\Permission;

Permission::register( 'order:view' );
CmsServer::register( [\App\Mcp\GetOrders::class] );
```

Users with the `admin` role get new permissions by its `*` wildcard. Grant them to others by `Permission::set()` or add them to a role in `cms.roles`. Within `run()`, `$request->user()` is the authenticated user, so pass it to the facades in `Aimeos\Cms\Facades` to apply the CMS permissions to content changes too. Thrown `Aimeos\Cms\Exception` errors and missing models are returned as `error` message to the client.

Registered tools are offered by the MCP server only, the AI chat of the admin panel uses the built-in CMS tools.

## Commands

### cms:install:mcp

Installs the Pagible MCP package.

```bash
php artisan cms:install:mcp
```

Publishes the Laravel MCP routes file `routes/ai.php`. It doesn't add the server route, so add the `Mcp::web()` line from [Route](#route) yourself.

## License

[MIT](LICENSE)
