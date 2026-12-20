<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\CashierAccess;
use Aimeos\Cms\CashierProvider;
use Aimeos\Cms\CashierToken;
use Aimeos\Cms\Events\CashierChanged;
use Aimeos\Cms\Listeners\LogListener;
use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;


class CashierChangedTest extends CashierTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    private \App\Models\User $stored;


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'cms.watch.channel', 'cms' );
    }


    protected function setUp(): void
    {
        parent::setUp();

        Event::fake( [CashierChanged::class] );

        $this->stored = \App\Models\User::forceCreate( [
            'name' => 'Test',
            'email' => 'test@example.com',
            'password' => 'password',
        ] );
    }


    public function testGrantDispatchesAuditEvent(): void
    {
        app( CashierAccess::class )->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', now()->addMonth() );

        Event::assertDispatchedTimes( CashierChanged::class, 1 );
        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->entry->action === 'grant' && CashierEvent::sole()->is( $e->entry )
        );
    }


    public function testRenewalDispatchesAuditEventOnlyForNewEnd(): void
    {
        $access = app( CashierAccess::class );
        $end = now()->addMonth()->startOfSecond();
        $at = now()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at );
        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at->copy()->addSecond() );
        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end->copy()->addMonth(), $at->copy()->addSeconds( 2 ) );

        Event::assertDispatchedTimes( CashierChanged::class, 2 );
        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->entry->action === 'renew' && $e->entry->ends_at?->getTimestamp() === $end->copy()->addMonth()->timestamp
        );
    }


    public function testQuantityChangeDispatchesRenewal(): void
    {
        $access = app( CashierAccess::class );
        $end = now()->addMonth()->startOfSecond();
        $at = now()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at );
        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at->copy()->addSecond(), 5 );

        Event::assertDispatchedTimes( CashierChanged::class, 2 );
        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->entry->action === 'renew' && $e->entry->quantity === 5
        );
    }


    public function testRoleChangeDispatchesGrant(): void
    {
        $access = app( CashierAccess::class );
        $at = now()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.old', 'stripe', 'sub_1', now()->addMonth(), $at );
        $access->grant( $this->stored, 'test', 'frontend.new', 'stripe', 'sub_1', now()->addMonth(), $at->copy()->addSecond() );

        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->entry->action === 'grant' && $e->entry->role === 'frontend.new'
        );
    }


    public function testRevocationDispatchesAuditEvent(): void
    {
        $access = app( CashierAccess::class );
        $at = now()->subMinute()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'pi_1', null, $at );
        $access->remove( $this->stored, 'test', 'stripe', 'pi_1', $at->copy()->addSecond() );

        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->entry->action === 'revoke'
            && $e->entry->role === 'frontend.pro'
            && $e->entry->source_id === 'pi_1'
            && $e->entry->occurred_at->getTimestamp() === $at->copy()->addSecond()->timestamp
        );
    }


    public function testQuantityOfSignedPaymentIsGrantedAndRevoked(): void
    {
        $this->provider()->paid( ['metadata' => ['cms' => $this->token( 'once', quantity: 3 )]], 'pi_1', 'once' );
        app( CashierAccess::class )->remove( $this->stored, 'test', 'stripe', 'pi_1', now()->addSecond() );

        $this->assertDatabaseHas( 'cms_cashier_events', ['action' => 'grant', 'quantity' => 3] );
        $this->assertDatabaseHas( 'cms_cashier_events', ['action' => 'revoke', 'quantity' => 3] );
    }


    public function testRevocationWithoutAccessIsNotAudited(): void
    {
        app( CashierAccess::class )->remove( $this->stored, 'test', 'stripe', 'pi_1' );

        Event::assertNotDispatched( CashierChanged::class );
    }


    public function testRolledBackChangeIsNotAudited(): void
    {
        try
        {
            DB::transaction( function() {
                app( CashierAccess::class )->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'pi_1', null );
                throw new \RuntimeException( 'rollback' );
            } );
        }
        catch( \RuntimeException )
        {
        }

        Event::assertNotDispatched( CashierChanged::class );
        $this->assertDatabaseCount( 'cms_cashier_events', 0 );
    }


    #[DataProvider( 'rejectedPayments' )]
    public function testRejectedCmsPaymentDispatchesIgnored( string $kind, ?string $user, string $reason ): void
    {
        $this->provider()->paid( ['metadata' => ['cms' => $this->token( $kind, $user )]], 'pi_1', 'once' );

        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) => $e->entry->action === 'ignored' );
        $this->assertDatabaseHas( 'cms_cashier_events', [
            'tenant_id' => 'test',
            'user_id' => $user ?? (string) $this->stored->id,
            'action' => 'ignored',
            'provider' => 'stripe',
            'source_id' => 'pi_1',
            'role' => 'frontend.pro',
            'quantity' => 1,
            'reason' => $reason,
        ] );
    }


    public static function rejectedPayments(): iterable
    {
        yield 'kind mismatch' => ['subscription', null, 'metadata'];
        yield 'unknown user' => ['once', '999999', 'user'];
    }


    public function testPaymentWithoutCmsMetadataIsNotAudited(): void
    {
        $this->provider()->paid( ['metadata' => []], 'pi_1', 'once' );

        Event::assertNotDispatched( CashierChanged::class );
        $this->assertDatabaseCount( 'cms_cashier_events', 0 );
    }


    public function testListenerWritesInfoLine(): void
    {
        $logger = \Mockery::mock( \Psr\Log\LoggerInterface::class );
        $logger->shouldReceive( 'info' )->once()->with( 'cms.cashier', \Mockery::on( fn( $ctx ) =>
            $ctx['action'] === 'grant'
            && $ctx['user_id'] === '1'
            && $ctx['provider'] === 'stripe'
            && $ctx['source_id'] === 'sub_1'
            && $ctx['role'] === 'frontend.pro'
            && $ctx['quantity'] === 3
            && $ctx['ends_at'] === '2027-01-01T00:00:00+00:00'
            && $ctx['occurred_at'] === '2026-12-01T00:00:00+00:00'
            && $ctx['tenant_id'] === 'test'
            && !isset( $ctx['reason'] )
        ) );
        Log::shouldReceive( 'channel' )->with( 'cms' )->andReturn( $logger );

        ( new LogListener() )->handle( new CashierChanged( ( new CashierEvent() )->forceFill( [
            'tenant_id' => 'test',
            'user_id' => '1',
            'action' => 'grant',
            'provider' => 'stripe',
            'source_id' => 'sub_1',
            'role' => 'frontend.pro',
            'quantity' => 3,
            'ends_at' => '2027-01-01 00:00:00',
            'occurred_at' => '2026-12-01 00:00:00',
        ] ) ) );
    }


    public function testListenerWritesIgnoredAsWarning(): void
    {
        $logger = \Mockery::mock( \Psr\Log\LoggerInterface::class );
        $logger->shouldReceive( 'warning' )->once()->with( 'cms.cashier', \Mockery::on( fn( $ctx ) =>
            $ctx['action'] === 'ignored' && $ctx['reason'] === 'verify'
        ) );
        Log::shouldReceive( 'channel' )->with( 'cms' )->andReturn( $logger );

        ( new LogListener() )->handle( new CashierChanged( ( new CashierEvent() )->forceFill( [
            'user_id' => '1',
            'action' => 'ignored',
            'reason' => 'verify',
            'occurred_at' => now(),
        ] ) ) );
    }


    private function provider(): CashierProvider
    {
        return new class( app( CashierAccess::class ), app( CashierToken::class ) ) extends CashierProvider
        {
            protected string $provider = 'stripe';


            public function cancel( Authenticatable $user, string $subscription ): void
            {
            }


            /**
             * @param array<string, mixed> $data
             */
            public function paid( array $data, string $id, string $kind ): void
            {
                $this->grant( $data, $id, $kind );
            }


            protected function start( Authenticatable $user, array $product, array $metadata ): mixed
            {
                return null;
            }
        };
    }


    private function token( string $kind, ?string $user = null, int $quantity = 1 ): string
    {
        $owner = $user ? ( new \App\Models\User() )->forceFill( ['id' => $user] ) : $this->stored;

        return app( CashierToken::class )->create( $owner, 'stripe', [
            'access' => 'frontend.pro',
            'kind' => $kind,
            'quantity' => $quantity,
            'reference' => 'price_1',
        ] );
    }
}
