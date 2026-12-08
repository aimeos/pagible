<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Maximum AI input
    |--------------------------------------------------------------------------
    |
    | Maximum serialized size in bytes accepted from AI API callers before it
    | is sent to a provider, and the nesting depth of structured content.
    | Files are sent within the requests and held in memory, so their size
    | is limited in MB by "maxmedia" (0 for no limit).
    |
    */
    'maxdepth' => (int) env( 'CMS_AI_MAXDEPTH', 20 ),
    'maxinput' => (int) env( 'CMS_AI_MAXINPUT', 1024 * 1024 ),
    'maxmedia' => (float) env( 'CMS_AI_MAXMEDIA', 20 ),


    /*
    |--------------------------------------------------------------------------
    | Request rate limit
    |--------------------------------------------------------------------------
    |
    | Maximum number of AI requests per minute and user made through the GraphQL
    | API and the chat. Don't confuse it with "ratelimit" below, which limits
    | the provider calls of translations per tenant. Use 0 for no limit.
    |
    */
    'limit' => (int) env( 'CMS_AI_LIMIT', 10 ),


    /*
    |--------------------------------------------------------------------------
    | Translation rate limit
    |--------------------------------------------------------------------------
    |
    | Maximum number of AI provider calls per minute and tenant (not per user
    | like "limit" above) made by queued page translations and file description
    | translations. Large pages are split into several calls, so a page can use
    | more than one. Jobs exceeding the limit are delayed, file translations are
    | rejected.
    |
    */
    'ratelimit' => (int) env( 'CMS_AI_RATELIMIT', 60 ),


    /*
    |--------------------------------------------------------------------------
    | Maximum tool steps
    |--------------------------------------------------------------------------
    |
    | Maximum number of steps the chat may take when the AI calls tools. Each
    | step is one request to the provider, so this caps the total number of
    | calls, the request time and the cost. The content refinement only uses
    | the tools to look up content and takes five steps at most, fewer for
    | large content.
    |
    */
    'maxsteps' => (int) env( 'CMS_AI_MAXSTEPS', 25 ),


    /*
    |--------------------------------------------------------------------------
    | Maximum tokens
    |--------------------------------------------------------------------------
    |
    | Maximum number of tokens an AI provider may generate per request. Caps the
    | length (and cost) of generated content; leave empty or use 0 to use the
    | provider/model default.
    |
    */
    'maxtoken' => (int) env( 'CMS_AI_MAXTOKEN', 0 ),


    /*
    |--------------------------------------------------------------------------
    | Chat route middleware
    |--------------------------------------------------------------------------
    |
    | Middleware applied to the "cmsapi/chat" streaming route. Throttled by
    | default; multi-tenant setups (e.g. stancl/tenancy) must also add their
    | tenancy-init middleware here so Tenancy::value() resolves to the right
    | tenant for the AI tool calls (page reads/creation) during the stream.
    |
    */
    'middleware' => ['web', 'throttle:cms-ai'],


    /*
    |--------------------------------------------------------------------------
    | Request timeout
    |--------------------------------------------------------------------------
    |
    | Maximum number of seconds an AI request may run. Applied both to the HTTP
    | client talking to the provider and to the PHP execution time of the
    | request handling it, so long content generations and chat streams are not
    | killed prematurely by PHP's default 30s limit. Requests with several
    | provider calls like chat answers may take "maxtime" seconds together at
    | most, so they don't occupy a PHP worker for hours (0 for no limit).
    |
    */
    'timeout' => (int) env( 'CMS_AI_TIMEOUT', 300 ),
    'maxtime' => (int) env( 'CMS_AI_MAXTIME', 900 ),


    /*
    |--------------------------------------------------------------------------
    | AI agents
    |--------------------------------------------------------------------------
    |
    | Agents run instructions on a schedule, after content changes or on demand
    | in queued jobs. They save drafts only unless publishing is enabled for an
    | agent. The "queue" is processed by its own workers, whose number limits
    | how many agents run at once. The "cms:agents" command is scheduled every
    | "interval" minutes to start due agents, "mininterval" is the minimum
    | number of minutes between scheduled runs and the maximum time changes
    | are collected. Events are collected until no change was made for
    | "debounce" seconds. "maxruns" limits the runs per tenant and day (0 for
    | no limit, scheduled runs beyond are skipped), agents are switched off
    | after "maxfailures" failed runs in a row since they were last saved,
    | "maxitems" changed items are passed to a run at most and runs are
    | deleted after "retention" days.
    |
    */
    'agents' => [
        'enabled' => (bool) env( 'CMS_AI_AGENTS', false ),
        'queue' => env( 'CMS_AI_AGENTS_QUEUE', 'cms-agents' ),
        'interval' => (int) env( 'CMS_AI_AGENTS_INTERVAL', 1 ),
        'mininterval' => (int) env( 'CMS_AI_AGENTS_MININTERVAL', 15 ),
        'maxruns' => (int) env( 'CMS_AI_AGENTS_MAXRUNS', 100 ),
        'maxfailures' => (int) env( 'CMS_AI_AGENTS_MAXFAILURES', 3 ),
        'maxitems' => (int) env( 'CMS_AI_AGENTS_MAXITEMS', 20 ),
        'retention' => (int) env( 'CMS_AI_AGENTS_RETENTION', 90 ),
        'debounce' => (int) env( 'CMS_AI_AGENTS_DEBOUNCE', 120 ),
    ],


    /*
    |--------------------------------------------------------------------------
    | AI tools
    |--------------------------------------------------------------------------
    |
    | Define the AI tools used for content generation. Each tool has a provider,
    | model, and API key. The base URL for the provider is optional. Use any
    | provider supported by Prisma. All other keys (e.g. "size" of "imagine")
    | are passed as request options to the provider, which ignores the ones
    | it doesn't support.
    |
    */
    'write' => [ // Generate text content based on prompts
        'provider' => env( 'CMS_AI_WRITE', 'gemini' ),
        'model' => env( 'CMS_AI_WRITE_MODEL' ),
        'api_key' => env( 'CMS_AI_WRITE_API_KEY' ),
    ],
    'agent' => [ // Run AI agents, uses "write" if no provider is set
        'provider' => env( 'CMS_AI_AGENT' ),
        'model' => env( 'CMS_AI_AGENT_MODEL' ),
        'api_key' => env( 'CMS_AI_AGENT_API_KEY' ),
    ],
    'refine' => [ // Return content in a defined structure
        'provider' => env( 'CMS_AI_REFINE', 'openai' ),
        'model' => env( 'CMS_AI_REFINE_MODEL' ),
        'api_key' => env( 'CMS_AI_REFINE_API_KEY' ),
    ],
    'describe' => [ // Generate summary of file content
        'provider' => env( 'CMS_AI_DESCRIBE', 'gemini' ),
        'model' => env( 'CMS_AI_DESCRIBE_MODEL' ),
        'api_key' => env( 'CMS_AI_DESCRIBE_API_KEY' ),
    ],
    'translate' => [ // Translate text content
        'provider' => env( 'CMS_AI_TRANSLATE', 'deepl' ),
        'model' => env( 'CMS_AI_TRANSLATE_MODEL' ),
        'api_key' => env( 'CMS_AI_TRANSLATE_API_KEY' ),
        'url' => env( 'CMS_AI_TRANSLATE_URL' ),
    ],

    'erase' => [ // Remove selected parts of images
        'provider' => env( 'CMS_AI_ERASE', 'clipdrop' ),
        'model' => env( 'CMS_AI_ERASE_MODEL' ),
        'api_key' => env( 'CMS_AI_ERASE_API_KEY' ),
    ],
    'imagine' => [ // Generate images from text prompts
        'provider' => env( 'CMS_AI_IMAGINE', 'gemini' ),
        'model' => env( 'CMS_AI_IMAGINE_MODEL' ),
        'api_key' => env( 'CMS_AI_IMAGINE_API_KEY' ),
        'size' => ['1536x1024', '1792x1024', '1024x1024'], // preferred image sizes, landscape first
    ],
    'inpaint' => [ // Change selected parts of images based on prompt
        'provider' => env( 'CMS_AI_INPAINT', 'gemini' ),
        'model' => env( 'CMS_AI_INPAINT_MODEL' ),
        'api_key' => env( 'CMS_AI_INPAINT_API_KEY' ),
    ],
    'isolate' => [ // Remove background from images
        'provider' => env( 'CMS_AI_ISOLATE', 'clipdrop' ),
        'model' => env( 'CMS_AI_ISOLATE_MODEL' ),
        'api_key' => env( 'CMS_AI_ISOLATE_API_KEY' ),
    ],
    'repaint' => [ // Change image based on prompt
        'provider' => env( 'CMS_AI_REPAINT', 'gemini' ),
        'model' => env( 'CMS_AI_REPAINT_MODEL' ),
        'api_key' => env( 'CMS_AI_REPAINT_API_KEY' ),
    ],
    'uncrop' => [ // Extend images
        'provider' => env( 'CMS_AI_UNCROP', 'clipdrop' ),
        'model' => env( 'CMS_AI_UNCROP_MODEL' ),
        'api_key' => env( 'CMS_AI_UNCROP_API_KEY' ),
    ],
    'upscale' => [ // Upscale images
        'provider' => env( 'CMS_AI_UPSCALE', 'clipdrop' ),
        'model' => env( 'CMS_AI_UPSCALE_MODEL' ),
        'api_key' => env( 'CMS_AI_UPSCALE_API_KEY' ),
    ],

    'transcribe' => [ // Transcribe audio
        'provider' => env( 'CMS_AI_TRANSCRIBE', 'openai' ),
        'model' => env( 'CMS_AI_TRANSCRIBE_MODEL' ),
        'api_key' => env( 'CMS_AI_TRANSCRIBE_API_KEY' ),
    ],
];
