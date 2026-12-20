<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\CashierAccess;
use Aimeos\Cms\Concerns\CashierAccess as CashierAccessConcern;
use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;


class CashierEventTest extends CashierTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    private CashierEventUser $stored;


    protected function setUp(): void
    {
        parent::setUp();

        $this->stored = CashierEventUser::forceCreate( [
            'name' => 'Test',
            'email' => 'test@example.com',
            'password' => 'password',
        ] );
    }


    protected function tearDown(): void
    {
        config( ['cms.cashier.retention' => null] );
        parent::tearDown();
    }


    public function testAccessChangesAreRecorded(): void
    {
        $access = app( CashierAccess::class );
        $end = now()->addMonth()->startOfSecond();
        $at = now()->subMinute()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at );
        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end->copy()->addMonth(), $at->copy()->addSecond() );
        $access->remove( $this->stored, 'test', 'stripe', 'sub_1', $at->copy()->addSeconds( 2 ) );

        $events = CashierEvent::orderBy( 'id' )->get();

        $this->assertSame( ['grant', 'renew', 'revoke'], $events->pluck( 'action' )->all() );
        $this->assertSame( (string) $this->stored->id, $events[0]->user_id );
        $this->assertSame( 'stripe', $events[0]->provider );
        $this->assertSame( 'sub_1', $events[0]->source_id );
        $this->assertSame( 'frontend.pro', $events[0]->role );
        $this->assertSame( 1, $events[0]->quantity );
        $this->assertSame( '', $events[0]->reason );
        $this->assertSame( $end->getTimestamp(), $events[0]->ends_at?->getTimestamp() );
        $this->assertSame( $at->getTimestamp(), $events[0]->occurred_at->getTimestamp() );
        $this->assertSame( $end->copy()->addMonth()->getTimestamp(), $events[1]->ends_at?->getTimestamp() );
        $this->assertSame( $this->stored->email, $events[0]->user?->getAttribute( 'email' ) );
    }


    public function testUnchangedAccessIsNotRecorded(): void
    {
        $access = app( CashierAccess::class );
        $end = now()->addMonth()->startOfSecond();
        $at = now()->subMinute()->startOfSecond();

        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at );
        $access->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', $end, $at->copy()->addSecond() );
        $access->remove( $this->stored, 'test', 'stripe', 'pi_unknown' );

        $this->assertSame( 1, CashierEvent::count() );
    }


    public function testEntriesAreLimitedToTenant(): void
    {
        app( CashierAccess::class )->grant( $this->stored, 'other', 'frontend.pro', 'stripe', 'sub_1', null );

        $this->assertSame( 0, CashierEvent::count() );
        $this->assertSame( 'other', CashierEvent::withoutTenancy()->sole()->tenant_id );
    }


    public function testEntriesAreDeletedWithUser(): void
    {
        $other = CashierEventUser::forceCreate( ['name' => 'Other', 'email' => 'other@example.com', 'password' => 'password'] );

        app( CashierAccess::class )->grant( $this->stored, 'test', 'frontend.pro', 'stripe', 'sub_1', null );
        app( CashierAccess::class )->grant( $this->stored, 'other', 'frontend.pro', 'stripe', 'sub_2', null );
        app( CashierAccess::class )->grant( $other, 'test', 'frontend.pro', 'stripe', 'sub_3', null );

        $this->stored->delete();

        $this->assertSame( ['sub_3'], CashierEvent::withoutTenancy()->pluck( 'source_id' )->all() );
    }


    public function testSoftDeletedUsersKeepEntriesUntilForceDeleted(): void
    {
        new CashierEventSoftUser(); // boots the model and its traits
        $dispatcher = CashierEventSoftUser::getEventDispatcher();

        $this->assertNotNull( $dispatcher );
        $this->assertTrue( $dispatcher->hasListeners( 'eloquent.forceDeleted: ' . CashierEventSoftUser::class ) );
        $this->assertFalse( $dispatcher->hasListeners( 'eloquent.deleted: ' . CashierEventSoftUser::class ) );
    }


    public function testEntriesUseConnectionOfUsers(): void
    {
        $class = config( 'auth.providers.users.model' );
        config( ['auth.providers.users.model' => CashierEventOtherUser::class] );

        try {
            $this->assertSame( 'other', ( new CashierEvent() )->getConnectionName() );
        } finally {
            config( ['auth.providers.users.model' => $class] );
        }
    }


    public function testPruneKeepsEntriesWithoutRetention(): void
    {
        $this->entry( now()->subYears( 5 ) );

        foreach( [null, 0, -1, '0.5'] as $days )
        {
            config( ['cms.cashier.retention' => $days] );
            $this->artisan( 'model:prune', ['--model' => [CashierEvent::class]] )->assertSuccessful();
        }

        $this->assertSame( 1, CashierEvent::withoutTenancy()->count() );
    }


    public function testPruneDeletesEntriesOlderThanRetention(): void
    {
        $this->entry( now()->subDays( 31 ), 'other' );
        $this->entry( now()->subDays( 29 ) );

        config( ['cms.cashier.retention' => 30] );
        $this->artisan( 'model:prune', ['--model' => [CashierEvent::class]] )->assertSuccessful();

        $this->assertSame( ['test'], CashierEvent::withoutTenancy()->pluck( 'tenant_id' )->all() );
    }


    public function testPruneIsScheduled(): void
    {
        $this->assertTrue( $this->schedule()->contains( fn( $e ) => str_contains( (string) $e->command, 'CashierEvent' ) ) );
    }


    private function entry( \DateTimeInterface $at, string $tenant = 'test' ): void
    {
        ( new CashierEvent() )->forceFill( [
            'tenant_id' => $tenant,
            'user_id' => (string) $this->stored->id,
            'action' => 'grant',
            'provider' => 'stripe',
            'source_id' => 'sub_1',
            'role' => 'frontend.pro',
            'occurred_at' => $at,
        ] )->save();
    }


    /**
     * @return \Illuminate\Support\Collection<int, \Illuminate\Console\Scheduling\Event>
     */
    private function schedule(): \Illuminate\Support\Collection
    {
        $this->app->forgetInstance( Schedule::class );
        return collect( $this->app->make( Schedule::class )->events() );
    }
}


class CashierEventUser extends \App\Models\User
{
    use CashierAccessConcern;

    protected $table = 'users';
}


class CashierEventOtherUser extends \App\Models\User
{
    protected $connection = 'other';
    protected $table = 'users';
}


class CashierEventSoftUser extends \App\Models\User
{
    use CashierAccessConcern;
    use SoftDeletes;

    protected $table = 'users';
}
