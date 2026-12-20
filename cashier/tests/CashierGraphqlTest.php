<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Nuwave\Lighthouse\Testing\RefreshesSchemaCache;


class CashierGraphqlTest extends CashierTestAbstract
{
    use CmsWithMigrations;
    use MakesGraphQLRequests;
    use RefreshDatabase;
    use RefreshesSchemaCache;

    private \App\Models\User $buyer;


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $provider = new \ReflectionClass( \Aimeos\Cms\GraphqlServiceProvider::class );
        $schema = sys_get_temp_dir() . '/cms-cashier-' . getmypid() . '.graphql';
        $base = file_get_contents( __DIR__ . '/default-schema.graphql' );
        $cms = file_get_contents( dirname( (string) $provider->getFileName(), 2 ) . '/schema/cms.graphql' );

        file_put_contents( $schema, (string) $base . PHP_EOL . (string) $cms );
        $app['config']->set( 'lighthouse.schema_path', $schema );
        $app['config']->set( 'lighthouse.namespaces.models', ['App\\Models', 'Aimeos\\Cms\\Models'] );
        $app['config']->set( 'lighthouse.namespaces.directives', ['Aimeos\\Cms\\GraphQL\\Directives'] );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( [
            \Nuwave\Lighthouse\LighthouseServiceProvider::class,
            \Nuwave\Lighthouse\Auth\AuthServiceProvider::class,
            \Nuwave\Lighthouse\Pagination\PaginationServiceProvider::class,
            \Nuwave\Lighthouse\Validation\ValidationServiceProvider::class,
            \Aimeos\Cms\GraphqlServiceProvider::class,
        ], parent::getPackageProviders( $app ) );
    }


    protected function setUp(): void
    {
        parent::setUp();
        $this->bootRefreshesSchemaCache();

        $this->user = new \App\Models\User( [
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => ['cashier:view'],
        ] );

        $this->buyer = \App\Models\User::forceCreate( [
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => 'password',
        ] );
    }


    public function testEventsAreListedNewestFirst(): void
    {
        $this->entry( 'grant', 'sub_1', now()->subDays( 2 ) );
        $this->entry( 'revoke', 'sub_1', now()->subDay() );
        $this->entry( 'grant', 'sub_2', now(), 'other' );

        $response = $this->actingAs( $this->user )->graphQL( /** @lang GraphQL */ '
            query {
              cmsCashierEvents(first: 10) {
                data { action source_id role quantity reason user_id user { name email } ends_at occurred_at }
                paginatorInfo { total }
              }
            }
        ' );

        $response->assertGraphQLErrorFree();
        $this->assertSame( 2, $response->json( 'data.cmsCashierEvents.paginatorInfo.total' ) );
        $this->assertSame( ['revoke', 'grant'], array_column( $response->json( 'data.cmsCashierEvents.data' ), 'action' ) );
        $this->assertSame( ['name' => 'Buyer', 'email' => 'buyer@example.com'], $response->json( 'data.cmsCashierEvents.data.0.user' ) );
        $this->assertSame( (string) $this->buyer->id, $response->json( 'data.cmsCashierEvents.data.0.user_id' ) );
        $this->assertSame( 1, $response->json( 'data.cmsCashierEvents.data.0.quantity' ) );
    }


    public function testEventsAreFiltered(): void
    {
        $this->entry( 'grant', 'sub_1', now()->subDay() );
        $this->entry( 'revoke', 'sub_2', now() );

        $query = /** @lang GraphQL */ '
            query ($action: String, $term: String) {
              cmsCashierEvents(action: $action, term: $term, first: 10) { data { source_id } paginatorInfo { total } }
            }
        ';
        $ids = fn( array $vars ) => array_column(
            $this->actingAs( $this->user )->graphQL( $query, $vars )->assertGraphQLErrorFree()->json( 'data.cmsCashierEvents.data' ),
            'source_id'
        );

        $this->assertSame( ['sub_1'], $ids( ['action' => 'grant'] ) );
        $this->assertSame( ['sub_2'], $ids( ['term' => 'sub_2'] ) );
        $this->assertSame( ['sub_2', 'sub_1'], $ids( ['term' => 'frontend.pro'] ) );
        $this->assertSame( ['sub_2', 'sub_1'], $ids( ['term' => 'buyer@example.com'] ) );
        $this->assertSame( [], $ids( ['term' => 'unknown@example.com'] ) );

        $this->assertSame( 1, $this->actingAs( $this->user )->graphQL( $query, ['action' => 'revoke'] )
            ->json( 'data.cmsCashierEvents.paginatorInfo.total' ) );
    }


    public function testInvalidActionIsRejected(): void
    {
        $this->actingAs( $this->user )->graphQL( /** @lang GraphQL */ '
            query { cmsCashierEvents(action: "delete", first: 10) { data { id } } }
        ' )->assertGraphQLValidationKeys( ['action'] );
    }


    public function testPermissionIsRequired(): void
    {
        $this->user->forceFill( ['cmsperms' => ['page:view']] );

        $this->actingAs( $this->user )->graphQL( /** @lang GraphQL */ '
            query { cmsCashierEvents(first: 10) { data { id } } }
        ' )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    private function entry( string $action, string $source, \DateTimeInterface $at, string $tenant = 'test' ): void
    {
        ( new CashierEvent() )->forceFill( [
            'tenant_id' => $tenant,
            'user_id' => (string) $this->buyer->id,
            'action' => $action,
            'provider' => 'stripe',
            'source_id' => $source,
            'role' => 'frontend.pro',
            'occurred_at' => $at,
        ] )->save();
    }
}
