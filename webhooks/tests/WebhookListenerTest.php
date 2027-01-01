<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Events\Dropped;
use Aimeos\Cms\Events\Moved;
use Aimeos\Cms\Events\Published;
use Aimeos\Cms\Events\Purged;
use Aimeos\Cms\Events\Restored;
use Aimeos\Cms\Jobs\DeliverEndpoint;
use Aimeos\Cms\Jobs\DeliverWebhook;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\Webhook;
use Aimeos\Cms\WebhookClient;
use Aimeos\Cms\WebhookConfig;
use Aimeos\Cms\WebhookResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;


class WebhookListenerTest extends WebhookTestAbstract
{
    use RefreshDatabase;


    public function testMatchingEventDispatchesEncryptedTenantBoundJob() : void
    {
        $webhook = $this->webhook();
        $id = '01995d6a-cb84-7218-9bb9-79063c4bf681';
        Queue::fake();

        event( new Published(
            'page', $id, 'version-1', 'editor@testbench', [
                'path' => 'webhook-page', 'domain' => 'example.com', 'lang' => 'de',
            ], true,
            null, null, null, 'test', 'graphql',
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) use ( $id, $webhook ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return $job instanceof \Illuminate\Contracts\Queue\ShouldBeEncrypted
                && $job->webhookId === $webhook->id
                && $job->tenant === 'test'
                && $payload['event'] === 'page.published'
                && $payload['tenant_id'] === 'test'
                && preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}\+00:00$/', $payload['timestamp'] ) === 1
                && $payload['data'] === [
                    'id' => $id,
                    'version_id' => 'version-1',
                    'path' => 'webhook-page',
                    'domain' => 'example.com',
                    'lang' => 'de',
                ]
                && !isset( $payload['editor'] )
                && !str_contains( serialize( $job ), self::secret( 'test' ) )
                && !str_contains( serialize( $job ), 'example.com/hooks' );
        } );
    }


    public function testSubscriptionsAreReadOncePerScope() : void
    {
        $webhook = $this->webhook();
        Queue::fake();

        \Aimeos\Cms\DB::connection()->enableQueryLog();

        try
        {
            event( new Published( 'page', 'page-1', 'v', '', [], true, tenant: 'test' ) );
            event( new Published( 'page', 'page-2', 'v', '', [], true, tenant: 'test' ) );
            $queries = count( \Aimeos\Cms\DB::connection()->getQueryLog() );
        }
        finally
        {
            \Aimeos\Cms\DB::connection()->disableQueryLog();
            \Aimeos\Cms\DB::connection()->flushQueryLog();
        }

        $this->assertSame( 1, $queries );
        Queue::assertPushed( DeliverWebhook::class, 2 );

        // changed subscriptions discard the cached ones
        $webhook->forceFill( ['status' => false] )->save();
        Queue::fake();

        event( new Published( 'page', 'page-3', 'v', '', [], true, tenant: 'test' ) );

        Queue::assertNotPushed( DeliverWebhook::class );
    }


    public function testSubscriptionsChangedByOtherProcessesAreReadAfterExpiry() : void
    {
        $webhook = $this->webhook();
        Queue::fake();

        event( new Published( 'page', 'page-1', 'v', '', [], true, tenant: 'test' ) );

        // changed by another process without model events in this one
        Webhook::withoutTenancy()->whereKey( $webhook->id )->toBase()->update( ['status' => 0] );
        Queue::fake();

        event( new Published( 'page', 'page-2', 'v', '', [], true, tenant: 'test' ) );
        Queue::assertPushed( DeliverWebhook::class, 1 );

        $this->travel( 11 )->seconds();
        Queue::fake();

        event( new Published( 'page', 'page-3', 'v', '', [], true, tenant: 'test' ) );
        Queue::assertNotPushed( DeliverWebhook::class );
    }


    public function testConfiguredEndpointsDispatchForMatchingEventsOfAllTenants() : void
    {
        config( ['cms.webhooks.endpoints' => [
            'pages' => [
                'url' => 'http://indexer:8080/pages',
                'secret' => self::secret( 'a' ),
                'events' => ['page.published'],
            ],
            'files' => [
                'url' => 'http://indexer:8080/files',
                'secret' => self::secret( 'b' ),
                'events' => ['file.purged'],
            ],
        ]] );
        Queue::fake();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'acme' ) );
        } finally {
            config( ['cms.webhooks.endpoints' => []] );
        }

        Queue::assertNotPushed( DeliverWebhook::class );
        Queue::assertPushed( DeliverEndpoint::class, 2 );
        Queue::assertPushed( DeliverEndpoint::class, fn( DeliverEndpoint $job ) =>
            $job->endpoint === 'pages' && $job->tenant === 'test'
        );
        Queue::assertPushed( DeliverEndpoint::class, function( DeliverEndpoint $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            // Endpoints receive the events of all tenants and can distinguish them by the payload
            return $job instanceof \Illuminate\Contracts\Queue\ShouldBeEncrypted
                && $job->endpoint === 'pages'
                && $job->tenant === 'acme'
                && $job->event === 'page.published'
                && $payload['tenant_id'] === 'acme'
                && !str_contains( serialize( $job ), self::secret( 'a' ) )
                && !str_contains( serialize( $job ), 'indexer:8080' );
        } );
    }


    public function testSubscriptionsAndEndpointsShareOnePayload() : void
    {
        $this->webhook();
        config( ['cms.webhooks.endpoints' => ['indexer' => [
            'url' => 'http://indexer:8080/hook',
            'secret' => self::secret( 's' ),
            'events' => ['page.published'],
        ]]] );
        Queue::fake();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        } finally {
            config( ['cms.webhooks.endpoints' => []] );
        }

        $bodies = [];
        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) use ( &$bodies ) {
            $bodies[] = $job->body;
            return true;
        } );
        Queue::assertPushed( DeliverEndpoint::class, function( DeliverEndpoint $job ) use ( &$bodies ) {
            $bodies[] = $job->body;
            return true;
        } );

        $this->assertCount( 2, $bodies );
        $this->assertSame( $bodies[0], $bodies[1] );
    }


    public function testInvalidEndpointIsSkippedWithoutStoppingOtherDeliveries() : void
    {
        $this->webhook();
        config( ['cms.webhooks.endpoints' => [
            'broken' => [
                'url' => 'ftp://indexer/hook',
                'secret' => self::secret( 'a' ),
                'events' => ['page.published'],
            ],
            'indexer' => [
                'url' => 'http://indexer:8080/hook',
                'secret' => self::secret( 'b' ),
                'events' => ['page.published'],
            ],
        ]] );
        Queue::fake();
        Log::spy();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        } finally {
            config( ['cms.webhooks.endpoints' => []] );
        }

        Queue::assertPushed( DeliverWebhook::class, 1 );
        Queue::assertPushed( DeliverEndpoint::class, 1 );
        Queue::assertPushed( DeliverEndpoint::class, fn( DeliverEndpoint $job ) => $job->endpoint === 'indexer' );
        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.endpoint_invalid', \Mockery::on( fn( array $data ) =>
                $data['endpoint'] === 'broken' && $data['reason'] === 'invalid_url'
            )
        );
    }


    public function testInvalidDenyListBlocksAllDeliveries() : void
    {
        $webhook = $this->webhook();
        config( [
            'cms.webhooks.deny_cidrs' => ['not-a-cidr'],
            'cms.webhooks.endpoints' => ['indexer' => [
                'url' => 'http://indexer:8080/hook',
                'secret' => self::secret( 's' ),
                'events' => ['page.published'],
            ]],
        ] );
        Queue::fake();
        Log::spy();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        } finally {
            config( ['cms.webhooks.deny_cidrs' => [], 'cms.webhooks.endpoints' => []] );
        }

        // Logged once per interval instead of once per event
        Queue::assertNothingPushed();
        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.delivery_blocked', \Mockery::on( fn( array $data ) => $data['reason'] === 'invalid_policy' )
        );

        // The admin panel shows the server problem instead of an error of each subscription
        $this->assertNull( $webhook->refresh()->last_error );
    }


    public function testSyncQueueDeliversToAllDestinationsIfOneFails() : void
    {
        $default = config( 'queue.default' );
        $client = new class extends WebhookClient {
            /** @var list<string> */
            public array $calls = [];

            /**
             * @param array{url: string, secrets: list<string>, internal: bool} $target
             */
            public function send( array $target, string $deliveryId, string $body, ?int $deadline = null ) : WebhookResponse
            {
                $this->calls[] = $target['url'];
                return new WebhookResponse( str_ends_with( $target['url'], '/down' ) ? 503 : 204 );
            }
        };
        $this->app->instance( WebhookClient::class, $client );
        config( [
            'queue.default' => 'sync',
            'cms.webhooks.endpoints' => [
                'down' => [
                    'url' => 'http://indexer:8080/down',
                    'secret' => self::secret( 'a' ),
                    'events' => ['page.published'],
                ],
                'up' => [
                    'url' => 'http://indexer:8080/up',
                    'secret' => self::secret( 'b' ),
                    'events' => ['page.published'],
                ],
            ],
        ] );
        Log::spy();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        } finally {
            config( ['queue.default' => $default, 'cms.webhooks.endpoints' => []] );
        }

        $this->assertSame( ['http://indexer:8080/down', 'http://indexer:8080/up'], $client->calls );
        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.delivery_failed', \Mockery::on( fn( array $data ) =>
                $data['endpoint'] === 'down' && $data['status'] === 503
            )
        );
    }


    public function testUnusableQueueBlocksDeliveriesWithoutBreakingTheEvent() : void
    {
        $webhook = $this->webhook();
        $default = config( 'queue.default' );
        config( [
            'queue.default' => 'null',
            'queue.connections.null' => ['driver' => 'null'],
        ] );
        Queue::fake();
        Log::spy();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        } finally {
            config( ['queue.default' => $default] );
        }

        Queue::assertNothingPushed();
        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.delivery_blocked', \Mockery::on( fn( array $data ) => $data['reason'] === 'invalid_queue' )
        );
        $this->assertNull( $webhook->refresh()->last_error );
    }


    public static function failingQueueProvider() : iterable
    {
        yield 'push fails' => ['failing'];
        yield 'unknown driver' => ['unknown'];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider( 'failingQueueProvider' )]
    public function testFailedPushIsShownOnSubscriptions( string $driver ) : void
    {
        $webhook = $this->webhook();
        $this->failingQueue( $driver );
        Log::spy();

        try {
            event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        } finally {
            config( ['cms.webhooks.queue.connection' => null] );
        }

        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.delivery_blocked', \Mockery::on( fn( array $data ) => $data['reason'] === 'queue_failed' )
        );
        $this->assertSame( 'queue_failed', $webhook->refresh()->last_error['reason'] ?? null );
    }


    public function testPublishedEventUsesProjectedVersionWhenLatestDraftIsNewer() : void
    {
        $this->webhook();
        Queue::fake();

        event( new Published(
            'page', 'page-id', 'future-version', '', [
                'path' => 'future-route', 'domain' => 'future.example',
            ], false,
            tenant: 'test', projection: [
                'version_id' => 'published-version',
                'path' => 'published-route',
                'domain' => 'published.example',
                'lang' => 'de',
            ],
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return $job->event === 'page.published'
                && $payload['data'] === [
                    'id' => 'page-id',
                    'version_id' => 'published-version',
                    'path' => 'published-route',
                    'domain' => 'published.example',
                    'lang' => 'de',
                ];
        } );
    }


    public function testInactiveNonmatchingScheduledAndOtherTenantEventsAreSkipped() : void
    {
        $this->webhook( ['events' => ['file.deleted']] );
        $this->webhook( ['status' => false, 'url' => 'https://example.com/hooks/inactive'] );
        Queue::fake();

        event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'test' ) );
        event( new Published( 'page', 'page-id', 'v', '', [], false, tenant: 'test' ) );
        event( new Published( 'page', 'page-id', 'v', '', [], true, tenant: 'other' ) );

        Queue::assertNothingPushed();
    }


    public function testBulkEventContainsOnlyOrderedReferences() : void
    {
        $this->webhook();
        Queue::fake();

        event( new Bulk(
            'page', ['page-2', 'page-1'], ['page-1' => 'version-1', 'page-2' => 'version-2'],
            ['published' => true], tenant: 'test', action: 'published',
            projected: ['page-2' => 'published-version-2'],
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return $payload['data'] === [
                ['id' => 'page-2', 'version_id' => 'published-version-2'],
                ['id' => 'page-1', 'version_id' => 'version-1'],
            ];
        } );
    }


    public function testPayloadAddsExtraFieldsOfApplication() : void
    {
        $this->webhook();
        Queue::fake();

        WebhookConfig::payload( fn( array $changes, string $event ) => [
            'page-2' => ['url' => '/page-2', 'event' => $event, 'count' => count( $changes )],
            'page-1' => [],
            'unknown' => ['url' => '/unknown'],
        ] );

        event( new Bulk(
            'page', ['page-2', 'page-1'], ['page-1' => 'version-1', 'page-2' => 'version-2'],
            ['published' => true], tenant: 'test', action: 'published',
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            // all changes are passed at once and empty or unknown entries are skipped
            return $payload['data'] === [
                ['id' => 'page-2', 'version_id' => 'version-2', 'extra' => ['url' => '/page-2', 'event' => 'page.published', 'count' => 2]],
                ['id' => 'page-1', 'version_id' => 'version-1'],
            ];
        } );

        WebhookConfig::payload( null );
        $this->assertFalse( app()->bound( 'cms.webhooks.payload' ) );
    }


    public function testPayloadRunsInTenantOfEvent() : void
    {
        $this->webhook();
        Queue::fake();

        WebhookConfig::payload( fn( array $changes ) => ['page-1' => ['tenant' => \Aimeos\Cms\Tenancy::value()]] );

        // the current tenant is restored afterwards
        $current = \Aimeos\Cms\Tenancy::run( 'other', function() {
            event( new Bulk(
                'page', ['page-1'], ['page-1' => 'version-1'],
                ['published' => true], tenant: 'test', action: 'published',
            ) );

            return \Aimeos\Cms\Tenancy::value();
        } );

        $this->assertSame( 'other', $current );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );
            return $payload['data'][0]['extra'] === ['tenant' => 'test'];
        } );
    }


    /**
     * @return array<string, array{string}>
     */
    public static function droppedPayloads() : array
    {
        return [
            'exceeding limit' => [str_repeat( 'x', \Aimeos\Cms\WebhookPayload::MAX_EXTRA )],
            'invalid JSON' => ["\xB1\x31"],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider( 'droppedPayloads' )]
    public function testPayloadDropsInvalidExtraFieldsOnly( string $text ) : void
    {
        $this->webhook();
        Queue::fake();
        Log::spy();

        WebhookConfig::payload( fn() => [
            'page-1' => ['sku' => 'P-1001'],
            'page-2' => ['text' => $text],
        ] );

        event( new Bulk(
            'page', ['page-1', 'page-2'], ['page-1' => 'version-1', 'page-2' => 'version-2'],
            ['published' => true], tenant: 'test', action: 'published',
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return $payload['data'] === [
                ['id' => 'page-1', 'version_id' => 'version-1', 'extra' => ['sku' => 'P-1001']],
                ['id' => 'page-2', 'version_id' => 'version-2'],
            ];
        } );
        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.extra_dropped', \Mockery::on( fn( array $data ) => $data['event'] === 'page.published' )
        );
    }


    /**
     * @return array<string, array{\Closure}>
     */
    public static function brokenPayloads() : array
    {
        return [
            'exception' => [fn() => throw new \RuntimeException( 'broken ' . uniqid() )],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider( 'brokenPayloads' )]
    public function testBrokenPayloadIsDeliveredWithoutExtraFields( \Closure $callback ) : void
    {
        $this->webhook();
        Queue::fake();

        Log::spy();
        WebhookConfig::payload( $callback );

        // the same error is logged only once
        foreach( [1, 2] as $num ) {
            event( new Bulk(
                'page', ['page-1'], ['page-1' => 'version-1'],
                ['published' => true], tenant: 'test', action: 'published',
            ) );
        }

        Queue::assertPushed( DeliverWebhook::class, 2 );
        Log::shouldHaveReceived( 'warning' )->once()->with(
            'cms.webhook.extra_failed', \Mockery::on( fn( array $data ) => $data['event'] === 'page.published'
                && str_contains( $data['location'], '.php:' ) && !str_contains( serialize( $data ), 'broken' )
            )
        );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );
            return $payload['data'] === [['id' => 'page-1', 'version_id' => 'version-1']];
        } );
    }


    public function testBulkEventContainsPageLanguages() : void
    {
        $this->webhook();
        Queue::fake();

        event( new Bulk(
            'page', ['page-1', 'page-2'], ['page-1' => 'version-1', 'page-2' => 'version-2'],
            ['published' => true], tenant: 'test', action: 'published',
            langs: ['page-1' => 'de', 'page-2' => 'en'],
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return $payload['data'] === [
                ['id' => 'page-1', 'version_id' => 'version-1', 'lang' => 'de'],
                ['id' => 'page-2', 'version_id' => 'version-2', 'lang' => 'en'],
            ];
        } );
    }


    public function testPrunedItemsHaveNoVersion() : void
    {
        $this->webhook( ['events' => ['element.purged']] );
        $element = \Aimeos\Cms\Models\Element::forceCreate( ['type' => 'text', 'name' => 'Prune', 'lang' => 'en', 'data' => ['text' => 'Prune'], 'editor' => 'test'] );
        $element->delete();

        $this->travel( config( 'cms.prune', 30 ) + 1 )->days();
        Queue::fake();
        ( new \Aimeos\Cms\Models\Element() )->pruneAll();

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) use ( $element ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );
            return $payload['event'] === 'element.purged' && $payload['data'] === [['id' => $element->id]];
        } );
    }


    public function testLanguageOnlyForVariantLifecycleEvents() : void
    {
        $this->webhook( ['events' => ['page.purged']] );
        Queue::fake();

        // a whole page was purged
        event( new \Aimeos\Cms\Events\Purged( 'page', 'page-1', 'version-1', 'editor', [
            'path' => 'purged', 'domain' => 'example.com', 'lang' => 'en',
        ], tenant: 'test' ) );

        // only the "de" variant was purged
        event( new Bulk( 'page', ['page-2'], ['page-2' => 'version-2'], [], tenant: 'test', action: 'purged',
            langs: ['page-2' => 'de'] ) );

        $data = [];
        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) use ( &$data ) {
            $data[] = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR )['data'];
            return true;
        } );

        $this->assertEquals( [
            ['id' => 'page-1', 'version_id' => 'version-1', 'path' => 'purged', 'domain' => 'example.com'],
            [['id' => 'page-2', 'version_id' => 'version-2', 'lang' => 'de']],
        ], $data );
    }


    public function testMaximumBulkEventIsQueued() : void
    {
        $this->webhook();
        $ids = [];
        $latest = [];

        for( $i = 0; $i < Base::MAX_BULK; $i++ ) {
            $id = sprintf( '00000000-0000-4000-8000-%012d', $i );
            $ids[] = $id;
            $latest[$id] = sprintf( '00000000-0000-4000-8001-%012d', $i );
        }

        Queue::fake();
        event( new Bulk(
            'page', $ids, $latest, ['published' => true], tenant: 'test', action: 'published',
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return count( $payload['data'] ?? [] ) === Base::MAX_BULK;
        } );
    }


    public function testDroppedMapsToDeleted() : void
    {
        $webhook = $this->webhook( ['events' => ['page.deleted']] );
        Queue::fake();

        event( new Dropped(
            'page', 'page-id', 'version-id', '', ['path' => 'old-path', 'domain' => 'example.com'],
            tenant: 'test',
        ) );

        Queue::assertPushed( DeliverWebhook::class, function( DeliverWebhook $job ) use ( $webhook ) {
            $payload = json_decode( $job->body, true, flags: JSON_THROW_ON_ERROR );

            return $job->webhookId === $webhook->id
                && $job->event === 'page.deleted'
                && $payload['data'] === [
                    'id' => 'page-id',
                    'version_id' => 'version-id',
                    'path' => 'old-path',
                    'domain' => 'example.com',
                ];
        } );
    }


    public function testLifecycleNamesAreDerivedAndAllowlisted() : void
    {
        $this->webhook( ['events' => [
            'page.moved', 'element.restored', 'file.purged', 'file.deleted',
        ]] );
        Queue::fake();

        event( new Moved( 'page', 'page-id', 'version-id', '', [], tenant: 'test' ) );
        event( new Restored( 'element', 'element-id', 'version-id', '', [], tenant: 'test' ) );
        event( new Purged( 'file', 'file-id', 'version-id', '', [], tenant: 'test' ) );
        event( new Bulk(
            'file', ['file-id'], ['file-id' => 'version-id'], [], tenant: 'test', action: 'dropped',
        ) );

        foreach( ['page.moved', 'element.restored', 'file.purged', 'file.deleted'] as $name ) {
            Queue::assertPushed( DeliverWebhook::class, fn( DeliverWebhook $job ) => $job->event === $name );
        }
    }


    /**
     * Uses a queue connection whose jobs can't be pushed, the "failing" driver rejects all jobs.
     */
    private function failingQueue( string $driver ) : void
    {
        Queue::extend( 'failing', fn() => new class implements \Illuminate\Queue\Connectors\ConnectorInterface {
            public function connect( array $config )
            {
                return new class extends \Illuminate\Queue\NullQueue {
                    public function bulk( $jobs, $data = '', $queue = null )
                    {
                        throw new \RuntimeException( 'Queue unavailable' );
                    }
                };
            }
        } );

        config( [
            'cms.webhooks.queue.connection' => 'broken',
            'queue.connections.broken' => ['driver' => $driver],
        ] );
    }
}
