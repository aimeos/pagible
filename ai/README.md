# Pagible AI

AI features for [PagibleAI CMS](https://pagible.com) powered by [PHP Prisma](https://github.com/aimeos/prisma). Supports content generation, translation, image manipulation, and transcription.

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible). For full installation, use:

```bash
composer require aimeos/pagible
```

## Configuration

After installation, the configuration is available in `config/cms/ai.php`. Each AI feature can use a different provider and model:

| Feature | Default provider | Description |
|---------|------------------|-------------|
| `write` | `gemini` | Content generation and the admin AI chat |
| `refine` | `openai` | Content refinement |
| `describe` | `gemini` | File description generation |
| `translate` | `deepl` | Text translation |
| `imagine` | `gemini` | Image generation |
| `inpaint` | `gemini` | Image inpainting |
| `repaint` | `gemini` | Image repainting |
| `erase` | `clipdrop` | Object removal from images |
| `isolate` | `clipdrop` | Background removal |
| `uncrop` | `clipdrop` | Image extension |
| `upscale` | `clipdrop` | Image upscaling |
| `transcribe` | `openai` | Audio transcription |

All providers supported by PHP Prisma can be used for the features they implement, see the [list of supported providers](https://github.com/aimeos/prisma#supported-providers).

If no model is configured, the provider's default model is used. Other keys of a feature are passed as request options to the provider, which ignores the ones it doesn't support. The `imagine` feature uses this for its `size` option, a list of preferred image sizes (default: `['1536x1024', '1792x1024', '1024x1024']`, landscape first).

Global settings:

| Option | Env Variable | Default | Description |
|--------|-------------|---------|-------------|
| `maxtoken` | `CMS_AI_MAXTOKEN` | provider default | Maximum tokens per AI response |
| `maxsteps` | `CMS_AI_MAXSTEPS` | `25` | Maximum tool steps of the admin AI chat |
| `timeout` | `CMS_AI_TIMEOUT` | `300` | Maximum seconds a single AI provider request may run |
| `maxtime` | `CMS_AI_MAXTIME` | `900` | Maximum seconds of all provider requests of an AI request together, e.g. a chat answer (0 for no limit) |
| `maxinput` | `CMS_AI_MAXINPUT` | `1048576` | Maximum input size in bytes sent to a provider |
| `maxdepth` | `CMS_AI_MAXDEPTH` | `20` | Maximum nesting depth of structured input |
| `maxmedia` | `CMS_AI_MAXMEDIA` | `20` | Maximum size in MB of the files sent to a provider in one request (0 for no limit) |
| `limit` | `CMS_AI_LIMIT` | `10` | Maximum AI requests per minute and user through GraphQL and the chat, used by the `cms-ai` rate limiter (0 for no limit) |
| `ratelimit` | `CMS_AI_RATELIMIT` | `60` | Maximum AI provider calls per minute and tenant made by page and file description translations |
| `middleware` | | `['web', 'throttle:cms-ai']` | Middleware of the `cmsapi/chat` streaming route |

### Environment Variables

Each feature supports its own set of environment variables:

```
CMS_AI_{FEATURE}          # Provider name (e.g., gemini, deepl, openai, clipdrop)
CMS_AI_{FEATURE}_MODEL    # Model identifier
CMS_AI_{FEATURE}_API_KEY  # API authentication key
```

For example, to configure the write feature:

```env
CMS_AI_WRITE=gemini
CMS_AI_WRITE_API_KEY=your-api-key
```

The translate feature also supports `CMS_AI_TRANSLATE_URL` for a custom endpoint.

## Customizing prompts

The system prompts are Blade views in `ai/views/prompts/` of this package: `chat`, `write`, `refine` and `description`. To change one, copy it to `resources/views/vendor/cms/prompts/` of your application with the same file name, e.g. `resources/views/vendor/cms/prompts/write.blade.php`, and Laravel uses your version instead.

## Permissions

The package registers these permissions, which can be granted to users or roles like the core permissions:

| Permission | Allows |
|------------|--------|
| `text:write` | Generating texts from prompts |
| `text:translate` | Translating texts, pages and file descriptions |
| `page:refine` | Refining existing page content |
| `page:chat` | Using the AI chat in the page editor |
| `element:chat` | Using the AI chat for shared elements |
| `file:chat` | Using the AI chat for files |
| `file:describe` | Generating file descriptions |
| `audio:transcribe` | Transcribing audio files |
| `image:imagine` | Generating images |
| `image:inpaint` | Editing masked parts of images by prompt |
| `image:repaint` | Editing images by prompt |
| `image:erase` | Removing masked objects from images |
| `image:isolate` | Removing image backgrounds |
| `image:uncrop` | Extending images |
| `image:upscale` | Upscaling images |

Translating pages also requires `page:save` and translating file descriptions `file:save`. See [Permissions](../core/README.md#permissions) for how to grant them.

## Chat and MCP tools

The admin AI chat streams its answers as plain text from `POST cmsapi/chat`, which uses the middleware in `cms.ai.middleware`. Multi-tenant setups must add their tenancy middleware there.

If the MCP package is installed, these tools are added to the CMS MCP server: `refine-content`, `translate-content`, `translate-page`, `describe-file`, `transcribe-audio`, `generate-image`, `repaint-image`, `isolate-image`, `upscale-image`, `uncrop-image`, `erase-image` and `inpaint-image`. Each tool requires the matching permission above and some also need core permissions:

| Tool | Additional permissions |
|------|------------------------|
| `refine-content` | `page:view` |
| `translate-page` | `page:save` |
| `describe-file`, `transcribe-audio` | `file:view` |
| `generate-image` | `file:add` |
| `repaint-image`, `isolate-image`, `upscale-image`, `uncrop-image`, `erase-image`, `inpaint-image` | `file:view` and `file:save` |

## GraphQL API

`cms:install:ai` adds these operations to the GraphQL schema. All require a signed-in user with the listed permission and are limited by the `cms-ai` rate limiter, except `translateProgress`, which uses `cms-graphql`.

| Operation | Permission | Description |
|-----------|------------|-------------|
| `write` | `text:write` | Generates text from a prompt, optional context and files |
| `refine` | `page:refine` | Refines existing page content |
| `translate` | `text:translate` | Translates up to 50 texts |
| `translatePage` | `page:save`, `text:translate` | Queues translations of up to 1,000 pages into up to 100 languages and returns the batch |
| `translateProgress` (query) | `page:save` | Returns the progress of a translation batch |
| `translateFiles` | `file:save`, `text:translate` | Translates the descriptions of up to 100 files into up to 5 languages and saves them as new file drafts |
| `describe` | `file:describe` | Describes the content of a file |
| `transcribe` | `audio:transcribe` | Transcribes an uploaded audio file |
| `imagine` | `image:imagine` | Generates an image from a prompt and optional files |
| `inpaint` | `image:inpaint` | Edits the masked part of an image by prompt |
| `repaint` | `image:repaint` | Edits an image by prompt |
| `erase` | `image:erase` | Removes the masked part of an image |
| `isolate` | `image:isolate` | Removes the image background |
| `uncrop` | `image:uncrop` | Extends an image |
| `upscale` | `image:upscale` | Upscales an image by factor 2 to 4 |

The image operations return the new image base64 encoded.

## Audit logging

If a listener is registered, every AI provider call dispatches the `Aimeos\Cms\Events\Generated` event with the operation, provider, model, duration, editor, tenant, token usage and the redacted error message if the call failed. If `cms.watch.channel` is configured, the calls are written to that log channel with the message `cms.ai`.

## Page translation

The "Translate" action in the admin page list and in the page editor creates or updates the language variants of the selected pages from their source language. Translations run as batch of queued jobs on the queue configured in `cms.queue`, so a queue worker must be running (see [Queue and scheduler](../core/README.md#queue-and-scheduler)). The batches require the `job_batches` table of Laravel (`php artisan make:queue-batches-table` if it doesn't exist). Translations are saved as new drafts by the editor "AI draft", so they must be reviewed and published like any other change. The page history shows the changes of the translation and unwanted ones can be reverted there. Only the elements and fields which changed since the last translation are sent to the provider.

A translation is marked as "Needs update" when its source page is published with changes or when an old version of the translation is restored. "Ignore changes" marks it as up to date again without changing its content.

Large pages are split into several provider calls and all calls of a tenant are limited by `CMS_AI_RATELIMIT` (calls per minute). Jobs exceeding the limit are delayed instead of failing, while rate limit, overload and connection errors of the provider are retried after 10 seconds, 1 minute and 5 minutes.

### Excluding content from translation

Texts of the field types `string`, `text`, `plaintext` and `markdown` as well as table cells are translated, including fields within `items`. Add `"translate": false` in the `schema.json` of a theme to keep the value of a field unchanged in all languages, e.g. for codes or reference numbers:

```json
"currency": {
    "type": "string",
    "translate": false,
    "label": "Currency"
}
```

The same flag on an element type excludes all of its fields, e.g. for source code:

```json
"code": {
    "group": "basic",
    "translate": false,
    "fields": { ... }
}
```

## Commands

### cms:install:ai

Installs the Pagible AI package.

```bash
php artisan cms:install:ai
```

Publishes `config/cms/ai.php` and `graphql/cms-ai.graphql` and adds `#import cms-ai.graphql` to `graphql/schema.graphql`.

Publish the GraphQL schema again after updating the package to get the new operations and fields:

```bash
php artisan vendor:publish --tag=cms-graphql --force
```

### cms:description

Generates missing descriptions for pages and files using AI.

```bash
php artisan cms:description
php artisan cms:description --tenant=demo
```

Without `--tenant`, the pages and files of all tenants are processed. Use `--tenant=` for the default (empty) tenant.

- **Pages**: Generates SEO meta descriptions (max 160 characters) for pages that have content but no description. Uses the `write` AI provider.
- **Files**: Generates descriptions for images (JPEG, PNG, WebP), audio, and video files with empty descriptions. Uses the `describe` AI provider.

## License

[MIT](LICENSE)
