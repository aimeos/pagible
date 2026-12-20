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
        $end = now()->addMonth()->startOfSecond();
        $at = now()->startOfSecond();

        app( CashierAccess::class )->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at );

        Event::assertDispatchedTimes( CashierChanged::class, 1 );
        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->action === 'grant'
            && $e->userId === (string) $this->stored->id
            && $e->provider === 'stripe'
            && $e->sourceId === 'sub_1'
            && $e->role === 'frontend.pro'
            && $e->end === $end->timestamp * 1000
            && $e->occurred === $at->timestamp * 1000
            && $e->tenant === 'test'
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
            $e->action === 'renew' && $e->end === $end->copy()->addMonth()->timestamp * 1000
        );
    }


    public function testRoleChangeDispatchesGrant(): void
    {
        $access = app( CashierAccess::class );
        $at = now()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.old', 'stripe', 'sub_1', now()->addMonth(), $at );
        $access->grant( $this->stored, 'test', 'frontend.new', 'stripe', 'sub_1', now()->addMonth(), $at->copy()->addSecond() );

        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->action === 'grant' && $e->role === 'frontend.new'
        );
    }


    public function testRevocationDispatchesAuditEvent(): void
    {
        $access = app( CashierAccess::class );
        $at = now()->subMinute()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'pi_1', null, $at );
        $access->remove( $this->stored, 'test', 'stripe', 'pi_1', $at->copy()->addSecond() );

        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->action === 'revoke'
            && $e->role === 'frontend.pro'
            && $e->sourceId === 'pi_1'
            && $e->occurred === $at->copy()->addSecond()->timestamp * 1000
        );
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
    }


    #[DataProvider( 'rejectedPayments' )]
    public function testRejectedCmsPaymentDispatchesIgnored( string $kind, ?string $user, string $reason ): void
    {
        $this->provider()->paid( ['metadata' => ['cms' => $this->token( $kind, $user )]], 'pi_1', 'once' );

        Event::assertDispatched( CashierChanged::class, fn( CashierChanged $e ) =>
            $e->action === 'ignored'
            && $e->reason === $reason
            && $e->userId === ( $user ?? (string) $this->stored->id )
            && $e->provider === 'stripe'
            && $e->sourceId === 'pi_1'
            && $e->role === 'frontend.pro'
            && $e->tenant === 'test'
        );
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
            && $ctx['end'] === '2027-01-01T00:00:00+00:00'
            && $ctx['occurred_at'] === '2026-12-01T00:00:00+00:00'
            && $ctx['tenant_id'] === 'test'
            && !isset( $ctx['reason'] )
        ) );
        Log::shouldReceive( 'channel' )->with( 'cms' )->andReturn( $logger );

        ( new LogListener() )->handle( new CashierChanged(
            action: 'grant',
            userId: '1',
            provider: 'stripe',
            sourceId: 'sub_1',
            role: 'frontend.pro',
            end: 1798761600000,
            occurred: 1796083200000,
            tenant: 'test',
        ) );
    }


    public function testListenerWritesIgnoredAsWarning(): void
    {
        $logger = \Mockery::mock( \Psr\Log\LoggerInterface::class );
        $logger->shouldReceive( 'warning' )->once()->with( 'cms.cashier', \Mockery::on( fn( $ctx ) =>
            $ctx['action'] === 'ignored' && $ctx['reason'] === 'verify'
        ) );
        Log::shouldReceive( 'channel' )->with( 'cms' )->andReturn( $logger );

        ( new LogListener() )->handle( new CashierChanged( action: 'ignored', userId: '1', reason: 'verify' ) );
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


    private function token( string $kind, ?string $user = null ): string
    {
        $owner = $user ? ( new \App\Models\User() )->forceFill( ['id' => $user] ) : $this->stored;

        return app( CashierToken::class )->create( $owner, 'stripe', [
            'access' => 'frontend.pro',
            'kind' => $kind,
            'reference' => 'price_1',
        ] );
    }
}
