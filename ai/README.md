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

The system prompts are Blade views in `ai/views/prompts/` of this package: `chat`, `write`, `refine`, `description` and `agent` (rules of the AI agents). To change one, copy it to `resources/views/vendor/cms/prompts/` of your application with the same file name, e.g. `resources/views/vendor/cms/prompts/write.blade.php`, and Laravel uses your version instead.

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
| `agent:view` | Viewing AI agents and their runs |
| `agent:save` | Adding and changing AI agents |
| `agent:run` | Starting AI agents manually |
| `agent:drop` | Deleting AI agents |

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

The `run-agent` tool requires the `agent:run` permission (see [AI agents](#ai-agents)).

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

The agent operations use the `cms-graphql` rate limiter except `runAgent`, which uses `cms-ai`. The runs themselves are limited by `cms.ai.agents.maxruns`:

| Operation | Permission | Description |
|-----------|------------|-------------|
| `cmsAgents` (query) | `agent:view` | Returns the agents of the tenant |
| `cmsAgentRuns` (query) | `agent:view` | Returns the latest 20 runs of an agent |
| `cmsAgentServer` (query) | `agent:view` | Returns whether agents are enabled, which actions the user may perform, the events and the editor name of agent drafts |
| `addAgent`, `saveAgent` | `agent:save` | Adds or changes an agent, the user becomes the editor the agent acts as |
| `runAgent` | `agent:run` | Starts an agent now |
| `dropAgent` | `agent:drop` | Deletes up to 500 agents including their runs |

## Audit logging

If a listener is registered, every AI provider call dispatches the `Aimeos\Cms\Events\Generated` event with the operation, provider, model, duration, editor, tenant, token usage and the redacted error message if the call failed. If `cms.watch.channel` is configured, the calls are written to that log channel with the message `cms.ai`.

## Page translation

The "Translate" action in the admin page list and in the page editor creates or updates the language variants of the selected pages from their source language. Translations run as batch of queued jobs on the queue configured in `cms.queue`, so a queue worker must be running (see [Queue and scheduler](../core/README.md#queue-and-scheduler)). The batches require the `job_batches` table of Laravel (`php artisan make:queue-batches-table` if it doesn't exist). Translations are saved as new drafts by the editor "AI draft", so they must be reviewed and published like any other change. The page history shows the changes of the translation and unwanted ones can be reverted there. Only the elements and fields which changed since the last translation are sent to the provider.

A translation is marked as "Needs update" when its source page is published with changes or when an old version of the translation is restored. "Ignore changes" marks it as up to date again without changing its content.

Large pages are split into several provider calls and all calls of a tenant are limited by `CMS_AI_RATELIMIT` (calls per minute). Jobs exceeding the limit are delayed instead of failing, while rate limit, overload and connection errors of the provider are retried several times with growing delays.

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

## AI agents

Agents carry out a task with the tools of the AI chat on a schedule, after content changes or when started manually, e.g. "Check the new pages for missing meta descriptions and add them". They are managed in the "Agents" panel of the admin or through GraphQL and are disabled by default:

```env
CMS_AI_AGENTS=true
```

| Key | Environment variable | Default | Description |
|-----|---------------------|---------|-------------|
| `agents.enabled` | `CMS_AI_AGENTS` | `false` | Enables agent runs, the event listeners and the scheduled `cms:agents` command |
| `agents.queue` | `CMS_AI_AGENTS_QUEUE` | `cms-agents` | Queue of the agent runs on the connection in `cms.queue` |
| `agents.maxruns` | `CMS_AI_AGENTS_MAXRUNS` | `100` | Maximum runs per tenant and day (0 for no limit), further scheduled runs are skipped, changes wait for the next day and manual runs are refused |
| `agents.retention` | `CMS_AI_AGENTS_RETENTION` | `90` | Days after which runs are deleted |

Agents use the `agent` AI provider (`CMS_AI_AGENT`, `CMS_AI_AGENT_MODEL` and `CMS_AI_AGENT_API_KEY`) and fall back to the `write` provider if none is configured.

### Running agents

Runs are queued jobs, so both the Laravel scheduler and a queue worker for the agent queue must be running (see [Queue and scheduler](../core/README.md#queue-and-scheduler)). A worker without `--queue` only processes the default queue and never starts agent runs, so run the agent worker in addition to the one for the CMS jobs:

```bash
php artisan queue:work
php artisan queue:work --queue=cms-agents
```

One worker can also process both queues, e.g. `php artisan queue:work --queue=default,cms-agents`, but then a running agent blocks all other jobs for up to `cms.ai.maxtime` seconds, so use separate workers in production.

- The number of workers is the number of agents running at once, one agent never runs twice at the same time. It controls the server load of the agents, while `cms.ai.agents.maxruns` limits the costs of the AI provider.
- The `retry_after` value of the queue connection must be larger than the longest run, which is `cms.ai.maxtime` plus one minute (960 seconds by default), otherwise a run may be started twice. Laravel's default is 90 seconds, so increase it in `queue.connections.<connection>.retry_after` of `config/queue.php`, e.g. with `DB_QUEUE_RETRY_AFTER=1000` for the `database` connection or `REDIS_QUEUE_RETRY_AFTER=1000` for `redis`. With `CMS_AI_MAXTIME=0` (no limit), runs have no timeout and no `retry_after` is safe.
- Agent runs set their own timeout (`cms.ai.maxtime` plus one minute) and number of attempts, so the `--timeout` and `--tries` options of the worker don't apply to them.
- Workers finish their current job when they are stopped. Give them enough time for the longest run before they are killed, e.g. `stopwaitsecs=1000` in Supervisor, `terminationGracePeriodSeconds: 1000` in Kubernetes or `TimeoutStopSec=1000` in systemd, otherwise deployments abort running agents. Run `php artisan queue:restart` after deploying, so the workers load the new code once their current job is done.
- Rate limit, overload and connection errors of the AI provider are retried, unless the agent changed content before. Then the run fails and the changes are kept as drafts, because a retry would make them again.
- With stancl/tenancy, the scheduler calls `tenants:run cms:agents` instead of `cms:agents`.
- Runs older than `retention` days are deleted by the daily scheduled `model:prune` command.

### Triggers

- **Schedule**: A cron expression in the application timezone (`app.timezone`) like `0 6 * * 1` (Mondays at 6:00). Runs missed while the agent was busy or the daily limit was reached aren't caught up, runs missed by a stopped or delayed scheduler only if they were due within the last hour.
- **Content changes**: The selected events like `page.published` or `file.added` collect the changed items and pass them to the next run of the agent, so a series of saves starts the agent only once. Collected changes start the agent when no change was made for five minutes, after 15 minutes at the latest, and the newest 20 items are passed to the run while the others are only counted. Changes made by agents don't start agents. Removing an event or switching the agent off drops the collected changes of it.
- **Manual**: "Run now" in the admin, `runAgent` or the `run-agent` MCP tool start an agent even if it's switched off.

### Permissions and drafts

An agent acts as the editor who saved it last, with the permissions of that editor at the time of the run, and the AI provider gets access to all content this editor can see. Its changes are saved as drafts by the editor "AI draft", so they can be reviewed, published or reverted in the page history like other changes. Agents can't publish, move, delete or restore content.

Items, outputs, tool calls and errors of a run are only shown to the editor the agent acted as, while others see its status and usage only. If a run fails, the editor is notified by mail if the editor name is an e-mail address, and the agent is switched off after three failed runs in a row since it was last saved. Runs which don't finish within a day, e.g. because the queue was cleared, are marked as failed.

**Note:** Content read by an agent may contain instructions which try to make the AI provider do something else (prompt injection). Changed items are passed as data, not as instructions, but this can't prevent it completely, so review the drafts of agents before publishing them. Therefore, content changes only trigger an agent if the editor who made them has at least the permissions of the agent owner to add and save pages and elements and to save files (`page:add`, `page:save`, `element:add`, `element:save`, `file:save`) and may write the same languages. Changes by the owner and by the server, e.g. scheduled publishing, always trigger the agent, also if an editor with fewer permissions saved the published version and scheduled its publishing. If another editor saves the agent, the changes collected until then are discarded.

This only limits who can trigger an agent, not what it reads: agents of all triggers read content written by any editor, so an editor with fewer permissions can still place instructions in content which an agent run later reads with the permissions of its owner. Let agents act as editors whose permissions match the task, e.g. a dedicated user which can only save the pages, elements and files the agent should change, especially if editors with different permissions work on the same site, and review the drafts of agents before publishing them.

### Reviewing drafts

Agents save their changes as drafts of the editor "AI draft". The "Review the drafts of the agents" links in the runs of an agent open the page, element and file lists filtered by this editor (also available as "AI drafts" in the editor filter of the lists). There, the drafts can be compared with the published versions and published in bulk or reverted in the history of the item. Items edited by someone else after the agent get that editor and drop out of the filter, so they aren't published unreviewed by accident.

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

### cms:agents

Starts the scheduled agents and the agents triggered by content changes.

```bash
php artisan cms:agents
php artisan cms:agents --tenant=demo
```

The command is scheduled every minute if agents are enabled, so it doesn't need to be run manually. Without `--tenant`, the agents of all tenants are started. Use `--tenant=` for the default (empty) tenant.

## License

[MIT](LICENSE)
