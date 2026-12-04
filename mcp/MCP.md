# Pagible MCP Server

PagibleAI CMS provides an [MCP](https://modelcontextprotocol.io/) server with tools for managing pages, shared content elements, media files, and AI-powered content operations. Any MCP-compatible client (ChatGPT, Claude, Codex, VS Code Copilot, etc.) can connect and manage your CMS content.

## Server Setup

### 1. Web login

The OAuth authorization screen requires a web login, e.g. a Laravel starter kit, Breeze or Fortify.

### 2. OAuth with Laravel Passport

```bash
php artisan install:api --passport
```

#### Update User model

Add the `OAuthenticatable` interface and the `HasApiTokens` trait to your existing `./app/Models/User.php` and keep its other traits and casts:

```php
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
    // existing traits, properties and casts
}
```

#### Add API guard

In `./config/auth.php` add in `guards`:

```php
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
        'api' => [
            'driver' => 'passport',
            'provider' => 'users',
        ],
    ],
```

#### Add Passport keys

```bash
php artisan passport:keys
```

Add to environment variables:

```
PASSPORT_PRIVATE_KEY="-----BEGIN RSA PRIVATE KEY-----
<private key here>
-----END RSA PRIVATE KEY-----"

PASSPORT_PUBLIC_KEY="-----BEGIN PUBLIC KEY-----
<public key here>
-----END PUBLIC KEY-----"
```

#### Kubernetes (optional)

When deploying to Kubernetes, you can store the keys as secrets:

```bash
kubectl create secret generic pagible-oauth-private --from-file=oauth-private=storage/oauth-private.key -n <namespace>
kubectl create secret generic pagible-oauth-public --from-file=oauth-public=storage/oauth-public.key -n <namespace>
```

And use them as environment variables in the deployment:

```yml
        - name: PASSPORT_PRIVATE_KEY
          valueFrom:
            secretKeyRef:
              name: pagible-oauth-private
              key: oauth-private
        - name: PASSPORT_PUBLIC_KEY
          valueFrom:
            secretKeyRef:
              name: pagible-oauth-public
              key: oauth-public
```

### 3. Register the MCP server

`php artisan cms:install:mcp` (also run by `php artisan cms:install`) publishes `./routes/ai.php` of Laravel MCP. Add the CMS server there:

```php
Mcp::oauthRoutes();
Mcp::web('/mcp/cms', \Aimeos\Cms\Mcp\CmsServer::class)->middleware(['auth:api', 'throttle:cms-mcp']);
```

Setup for Passport:

```bash
php artisan vendor:publish --tag=mcp-views
```

Update `./app/Providers/AppServiceProvider.php`:

```php
use Laravel\Passport\Passport;

public function boot(): void
{
    Passport::authorizationView(function ($parameters) {
        return view('mcp.authorize', $parameters);
    });
}
```

### 4. Grant CMS permissions

Users signing in by OAuth need CMS permissions, otherwise no tools are offered to them. To grant all permissions, use:

```bash
php artisan cms:user -e editor@example.com
```

Or assign a role like `editor` by `-a editor` instead. See [Permissions](../core/README.md#permissions) for details.

## Client Configuration

The MCP server URL is `https://example.com/mcp/cms/` for example. Replace `example.com` with your actual server domain.

### ChatGPT

In ChatGPT, go to **Settings → Apps → Create**. Enter a name (e.g. "Pagible") and paste the MCP server URL. Available on Pro, Team, Enterprise, and Edu plans.

### Claude.ai

In Claude.ai, go to **Settings → Connectors → Add custom connector**. Paste the MCP server URL and complete the OAuth flow. Available on Free (1 connector), Pro, Max, Team, and Enterprise plans.

### Claude Code (CLI)

```bash
claude mcp add --transport http --scope user pagible https://example.com/mcp/cms/
```

### Claude Desktop

In Claude Desktop, go to **Settings → Connectors → Add custom connector**. Paste the MCP server URL and complete the OAuth flow. The `claude_desktop_config.json` file only supports local servers, so use the `mcp-remote` bridge there if you must configure the server by file:

```json
{
  "mcpServers": {
    "pagible": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/mcp/cms/"]
    }
  }
}
```

### OpenAI Codex CLI

In `~/.codex/config.toml` (global) or `.codex/config.toml` (project-scoped):

```toml
[mcp_servers.pagible]
url = "https://example.com/mcp/cms/"
```

Then authenticate via OAuth:

```bash
codex mcp login pagible
```

### VS Code / GitHub Copilot

In `.vscode/mcp.json` in your project root:

```json
{
  "servers": {
    "pagible": {
      "type": "http",
      "url": "https://example.com/mcp/cms/"
    }
  }
}
```

## Key Concepts

**Draft/Publish workflow:** Creating or updating pages, elements, and files produces a draft version. Use the `publish-*` tools to make changes live. Scheduled publishing is supported via the `at` parameter (ISO 8601 datetime).

**Frontend access:** Page access is immediate and independent from page versions. `get-page` always returns the `restricted` state; callers with `page:access` additionally receive `null` for public access, an empty access list for authenticated users, or named access values. Use `get-access` with `access:view` for general catalog discovery and `set-page-access` to replace page state, optionally for one complete subtree. Page restriction reads and changes require `page:access`; this fixed page permission is not part of `access:*`.

**Permissions:** Each tool requires a specific permission (e.g. `page:view`, `page:add`, `file:relocate`). A tool's own permission is enough to see its result; reading other items still requires their view permission. The user's `cmsperms` JSON array column controls access. See [Permissions](../core/README.md#permissions) for the full list.

**Multi-tenancy:** All operations are scoped to the authenticated user's tenant. Content from other tenants is never visible or modifiable.
