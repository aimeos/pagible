<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Agents\Changes;
use Aimeos\Cms\Agents\Collector;
use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Agents\Manager;
use Aimeos\Cms\Agents\Runner;
use Aimeos\Cms\Events\Saved;
use Aimeos\Cms\Facades\Elements;
use Aimeos\Cms\DB;
use Aimeos\Cms\Jobs\RunAgent;
use Aimeos\Cms\Listeners\AgentListener;
use Aimeos\Cms\Mcp\CmsServer;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Notifications\AgentFailed;
use Aimeos\Prisma\Prisma;
use Aimeos\Prisma\Responses\TextResponse;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Nuwave\Lighthouse\Testing\RefreshesSchemaCache;


class AgentsTest extends AiTestAbstract
{
    use CmsWithMigrations;
    use MakesGraphQLRequests;
    use RefreshDatabase;
    use RefreshesSchemaCache;

    protected $seeder = TestSeeder::class;


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'cache.default', 'array' );
        $app['config']->set( 'cms.ai.agents.enabled', true );
        $app['config']->set( 'lighthouse.schema_path', __DIR__ . '/default-schema.graphql' );
        $app['config']->set( 'lighthouse.namespaces.models', ['App\Models', 'Aimeos\\Cms\\Models'] );
        $app['config']->set( 'lighthouse.namespaces.mutations', ['Aimeos\\Cms\\GraphQL\\Mutations'] );
        $app['config']->set( 'lighthouse.namespaces.directives', ['Aimeos\\Cms\\GraphQL\\Directives'] );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\McpServiceProvider',
        ] );
    }


    protected function setUp(): void
    {
        parent::setUp();
        $this->bootRefreshesSchemaCache();

        $this->user = $this->user( 'editor@example.com', \Aimeos\Cms\Permission::all() );
    }


    protected function tearDown(): void
    {
        config( [
            'cms.ai.agents.enabled' => true,
            'cms.ai.agents.maxruns' => 100,
        ] );

        parent::tearDown();
    }


    public function testValidateOwner()
    {
        $this->expectException( \Aimeos\Cms\Exception::class );
        ( new Agent( ['name' => 'Test', 'prompt' => 'Do it'] ) )->save();
    }


    public function testValidateRequired()
    {
        $this->expectException( \Aimeos\Cms\Exception::class );
        ( new Agent( ['name' => 'Test', 'prompt' => ' '] ) )->owner( $this->user )->save();
    }


    public function testValidateEvents()
    {
        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->agent( ['events' => ['page.purged']] );
    }


    public function testValidateSchedule()
    {
        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->agent( ['schedule' => 'every hour'] );
    }


    public function testValidateScheduleImpossible()
    {
        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->agent( ['schedule' => '0 0 30 2 *'] );
    }


    public function testJobDuration()
    {
        try
        {
            config( ['cms.ai.timeout' => 300, 'cms.ai.maxtime' => 900] );
            $this->assertSame( 960, RunAgent::duration() );

            // no limit for the run if the AI requests have none
            config( ['cms.ai.timeout' => 0, 'cms.ai.maxtime' => 0] );
            $this->assertSame( 0, RunAgent::duration() );
        }
        finally
        {
            config( ['cms.ai.timeout' => 300, 'cms.ai.maxtime' => 900] );
        }
    }


    public function testNextRun()
    {
        $agent = $this->agent( ['status' => true, 'schedule' => '0 6 * * *'] );

        $this->assertNotNull( $agent->next_run_at );
        $this->assertSame( '06:00', $agent->next_run_at->format( 'H:i' ) );

        $agent->update( ['status' => false] );
        $this->assertNull( $agent->fresh()?->next_run_at );
    }


    public function testLatestRun()
    {
        $agent = $this->agent();
        $this->assertFalse( $agent->busy );
        $this->assertNull( $agent->last_status );

        $this->addRun( $agent, ['status' => AgentRun::FAILED, 'created_at' => now()->subHour()] );
        $this->addRun( $agent, ['status' => AgentRun::DONE, 'created_at' => now()->subMinute()] );

        $agent = Manager::search()->sole();

        $this->assertFalse( $agent->busy );
        $this->assertSame( 'done', $agent->last_status );
        $this->assertNotNull( $agent->last_run_at );

        $this->addRun( $agent );
        $agent = Manager::search()->sole();

        $this->assertTrue( $agent->busy );
        $this->assertSame( 'running', $agent->last_status );
    }


    public function testLatestRunEager()
    {
        $first = $this->agent( ['name' => 'First'] );
        $second = $this->agent( ['name' => 'Second'] );

        $this->addRun( $first, ['status' => AgentRun::FAILED, 'created_at' => now()->subHour()] );
        $this->addRun( $first, ['status' => AgentRun::DONE, 'created_at' => now()->subMinute()] );
        $this->addRun( $second, ['status' => AgentRun::FAILED, 'created_at' => now()->subMinutes( 2 )] );

        $sql = [];
        DB::connection()->listen( function( $query ) use ( &$sql ) { $sql[] = strtolower( $query->sql ); } );

        $agents = Manager::search()->keyBy( 'name' );

        $this->assertSame( 'done', $agents['First']->last_status );
        $this->assertSame( 'failed', $agents['Second']->last_status );
        // MAX() on UUID keys isn't supported by PostgreSQL and SQL Server
        $this->assertEmpty( array_filter( $sql, fn( $stmt ) => str_contains( $stmt, 'max(' ) ) );
    }


    public function testListener()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'version-1', 'editor', ['path' => 'about'], tenant: 'test', source: 'graphql' ) );
        $this->listen( new Saved( 'element', $this->itemId( 1001 ), 'version-2', 'editor', [], tenant: 'test', source: 'graphql' ) );
        $this->travel( 1 )->minutes();
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'version-3', 'editor', ['path' => 'about-us'], tenant: 'test', source: 'graphql' ) );

        $row = $this->changes()->sole();

        $this->assertSame( $agent->id, $row->agent_id );
        $this->assertSame( 'test', $row->tenant_id );
        $this->assertSame( \Aimeos\Cms\Models\Page::class, $row->changeable_type );
        $this->assertSame( $this->itemId( 1 ), $row->changeable_id );
        $this->assertSame( 'about-us', $row->path );
        $this->assertSame( 'saved', $row->action );
        $this->assertLessThan( $row->updated_at, $row->created_at );
        $this->assertSame( 0, AgentRun::count() );
    }


    public function testListenerEditors()
    {
        $this->agent( ['status' => true, 'events' => ['page.saved']] );

        $fewer = $this->user( 'fewer@example.com', ['page:view', 'page:save'] );
        $langs = $this->user( 'langs@example.com', \Aimeos\Cms\Permission::all() );
        \Aimeos\Cms\Permission::set( $langs, \Aimeos\Cms\Permission::all(), ['en'] );
        $equal = $this->user( 'equal@example.com', \Aimeos\Cms\Permission::all() );

        try {
            // editors with less write permissions or languages than the owner don't trigger the agent
            foreach( [$fewer, $langs] as $editor )
            {
                Auth::setUser( $editor->fresh() );
                $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
                $this->assertSame( 0, $this->changes()->count() );
            }

            foreach( [$equal, $this->user] as $num => $editor )
            {
                Auth::setUser( $editor->fresh() );
                $this->listen( new Saved( 'page', $this->itemId( $num ), 'v1', 'editor', [], tenant: 'test' ) );
                $this->assertSame( $num + 1, $this->changes()->count() );
            }
        } finally {
            Auth::forgetUser();
        }
    }


    public function testListenerOwnerChanged()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );

        // saving by the same owner keeps the collected changes
        Agent::findOrFail( $agent->id )->fill( ['name' => 'Same owner'] )->owner( $this->user )->save();
        $this->assertSame( 1, $this->changes()->count() );

        // the changes were checked against the permissions of the previous owner
        $other = $this->user( 'admin@example.com', \Aimeos\Cms\Permission::all() );
        Agent::findOrFail( $agent->id )->fill( ['name' => 'Other owner'] )->owner( $other )->save();
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testDropSwitchedOn()
    {
        $agent = $this->agent( ['status' => false, 'events' => ['page.saved']] );

        // recorded by a request which checked the agent before it was switched off
        $this->changes()->insert( [
            'tenant_id' => 'test', 'agent_id' => $agent->id, 'changeable_type' => \Aimeos\Cms\Models\Page::class, 'changeable_id' => $this->itemId( 1 ),
            'path' => null, 'action' => 'saved', 'created_at' => now(), 'updated_at' => now(),
        ] );

        $agent->update( ['status' => true] );

        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testListenerOwnerDeleted()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $editor = $this->user( 'other@example.com', \Aimeos\Cms\Permission::all() );
        Agent::whereKey( $agent->id )->update( ['user_id' => '999999'] );

        try {
            Auth::setUser( $editor->fresh() );
            $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
            $this->assertSame( 0, $this->changes()->count() );
        } finally {
            Auth::forgetUser();
        }
    }


    public function testListenerDisabled()
    {
        $this->agent( ['status' => false, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'version-1', 'editor', [], tenant: 'test' ) );

        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testListenerBulk()
    {
        $this->agent( ['status' => true, 'events' => ['page.saved']] );

        $this->listen( new \Aimeos\Cms\Events\Bulk( 'page', [$this->itemId( 1 ), $this->itemId( 2 ), $this->itemId( 1 )], ['v1', 'v2', 'v3'], [], tenant: 'test' ) );

        $this->assertSame( [$this->itemId( 1 ), $this->itemId( 2 )], $this->changes()->orderBy( 'changeable_id' )->pluck( 'changeable_id' )->all() );
    }


    public function testListenerAgentSource()
    {
        $this->agent( ['status' => true, 'events' => ['page.saved']] );
        app()->instance( Changes::class, $changes = new Changes() );

        try {
            $this->listen( new Saved( 'page', $this->itemId( 1 ), 'version-1', 'AI draft', [], tenant: 'test', source: Runner::SOURCE ) );
        } finally {
            app()->forgetInstance( Changes::class );
        }

        $this->assertSame( 0, $this->changes()->count() );
        $this->assertTrue( $changes->changed );
        $this->assertSame( [['type' => 'page', 'id' => $this->itemId( 1 ), 'path' => null, 'action' => 'saved']], $changes->items() );
    }


    public function testChanges()
    {
        $changes = new Changes();
        $changes->add( [] );

        $this->assertFalse( $changes->changed );

        $changes->add( [
            new \Aimeos\Cms\Events\Change( 'page', 'added', 'p1', 'v1', path: 'new' ),
            new \Aimeos\Cms\Events\Change( 'page', 'moved', 'p1', 'v2', path: 'moved' ),
            new \Aimeos\Cms\Events\Change( 'element', 'saved', 'e1', 'v3' ),
        ] );

        // the first action is kept, the path is updated
        $this->assertTrue( $changes->changed );
        $this->assertSame( [
            ['type' => 'page', 'id' => 'p1', 'path' => 'moved', 'action' => 'added'],
            ['type' => 'element', 'id' => 'e1', 'path' => null, 'action' => 'saved'],
        ], $changes->items() );

        $list = [];
        for( $i = 0; $i < Changes::MAXITEMS; $i++ ) {
            $list[] = new \Aimeos\Cms\Events\Change( 'file', 'saved', 'f' . $i, 'v' . $i );
        }
        $changes->add( $list );

        $this->assertCount( Changes::MAXITEMS, $changes->items() );
    }


    public function testListenerUnpublished()
    {
        $this->agent( ['status' => true, 'events' => ['page.published']] );
        $this->listen( new \Aimeos\Cms\Events\Published( 'page', $this->itemId( 1 ), 'version-1', 'editor', [], published: false, tenant: 'test' ) );

        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChanges()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        foreach( [$this->itemId( 1 ), $this->itemId( 2 ), $this->itemId( 1 )] as $id )
        {
            $this->listen( new Saved( 'page', $id, 'v-' . $id, 'editor', ['path' => $id], tenant: 'test' ) );
            $this->travel( 1 )->seconds();
        }

        // not ready before the debounce time passed
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 0, AgentRun::count() );

        $this->travel( 6 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $run = AgentRun::where( 'agent_id', $agent->id )->sole();

        $this->assertSame( AgentRun::RUNNING, $run->status );
        $this->assertSame( AgentRun::EVENT, $run->trigger );
        $this->assertSame( (string) $this->user->id, $run->user_id );
        $this->assertSame( [$this->itemId( 2 ), $this->itemId( 1 )], array_column( $run->items ?? [], 'id' ) );
        $this->assertSame( 0, $run->skipped );
        $this->assertSame( 0, $this->changes()->count() );
        Queue::assertPushed( RunAgent::class, fn( RunAgent $job ) => $job->runId === $run->id && $job->queue === 'cms-agents' );
    }


    public function testReadyTenant()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $this->travel( 6 )->minutes();

        $this->assertSame( [$agent->id], Collector::ready()->pluck( 'agent_id' )->all() );
        $this->assertSame( [$agent->id], Collector::ready( 'test' )->pluck( 'agent_id' )->all() );
        $this->assertSame( [], Collector::ready( 'other' )->pluck( 'agent_id' )->all() );
    }


    public function testReadyMaxWait()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        // further changes within the debounce time delay the agent until the oldest change waits too long
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $this->travel( 12 )->minutes();
        $this->listen( new Saved( 'page', $this->itemId( 2 ), 'v2', 'editor', [], tenant: 'test' ) );
        $this->assertSame( [], Collector::ready()->pluck( 'agent_id' )->all() );

        $this->travel( 4 )->minutes();
        $this->listen( new Saved( 'page', $this->itemId( 3 ), 'v3', 'editor', [], tenant: 'test' ) );
        $this->assertSame( [$agent->id], Collector::ready()->pluck( 'agent_id' )->all() );
    }


    public function testCommandChangesMaxItems()
    {
        Queue::fake();
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $ids = array_map( fn( $num ) => $this->itemId( $num ), range( 1, Collector::MAXITEMS + 2 ) );

        foreach( $ids as $id )
        {
            $this->listen( new Saved( 'page', $id, 'v-' . $id, 'editor', [], tenant: 'test' ) );
            $this->travel( 1 )->seconds();
        }

        $this->travel( 6 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $run = AgentRun::where( 'agent_id', $agent->id )->sole();

        $this->assertSame( array_slice( $ids, 2 ), array_column( $run->items ?? [], 'id' ) );
        $this->assertSame( 2, $run->skipped );
    }


    public function testTakeSameSecond()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        foreach( range( 1, Collector::MAXITEMS + 2 ) as $num ) {
            $this->listen( new Saved( 'page', $this->itemId( $num ), 'v' . $num, 'editor', [], tenant: 'test' ) );
        }

        $run = ( new AgentRun() )->forceFill( ['agent_id' => $agent->id] );
        Collector::take( $run );

        // bulk changes sharing one time are passed or skipped by a single run
        $this->assertCount( Collector::MAXITEMS, $run->items ?? [] );
        $this->assertSame( 2, $run->skipped );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesUpdating()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );

        // the item is saved again in the second the waiting changes are started
        $this->travel( 31 )->minutes();
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v2', 'editor', [], tenant: 'test' ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( [$this->itemId( 1 )], array_column( AgentRun::where( 'agent_id', $agent->id )->sole()->items ?? [], 'id' ) );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesEventRemoved()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved', 'page.published']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $agent->update( ['events' => ['page.published']] );
        $this->assertSame( 0, $this->changes()->count() );

        $this->travel( 6 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::count() );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesDisabled()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $agent->update( ['status' => false] );
        $this->assertSame( 0, $this->changes()->count() );

        $this->travel( 6 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::count() );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesWhileRunning()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->addRun( $agent );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );

        $this->travel( 6 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, $this->changes()->count() );
        Queue::assertNothingPushed();
    }


    public function testCommandChangesAfterRead()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $this->travel( 6 )->minutes();

        $added = false;
        $db = \Aimeos\Cms\DB::connection();

        // simulates a change committed by another editor after the changes were read, SQL Server uses "select top 20"
        $db->listen( function( $query ) use ( $agent, &$added ) {
            if( !$added && str_contains( str_replace( ['"', '`', '[', ']'], '', $query->sql ), 'changeable_type, changeable_id, path, action, updated_at from' ) )
            {
                $added = true;
                $this->changes()->insert( [
                    'tenant_id' => 'test', 'agent_id' => $agent->id, 'changeable_type' => \Aimeos\Cms\Models\Page::class, 'changeable_id' => $this->itemId( 2 ), 'path' => null,
                    'action' => 'saved', 'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute(),
                ] );
            }
        } );

        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertTrue( $added );
        $this->assertSame( [$this->itemId( 1 )], array_column( AgentRun::where( 'agent_id', $agent->id )->sole()->items ?? [], 'id' ) );
        $this->assertSame( [$this->itemId( 2 )], $this->changes()->pluck( 'changeable_id' )->all() );
    }


    public function testCommandScheduleImpossible()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        // stored before impossible schedules were rejected
        $broken = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        Agent::whereKey( $broken->id )->update( ['schedule' => '0 0 30 2 *'] );
        $invalid = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        Agent::whereKey( $invalid->id )->update( ['schedule' => 'every hour'] );

        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );
        $this->assertSame( 0, AgentRun::whereIn( 'agent_id', [$broken->id, $invalid->id] )->count() );
        $this->assertNull( $broken->fresh()?->next_run_at );
        $this->assertNull( $invalid->fresh()?->next_run_at );
    }


    public function testCommandSchedule()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );

        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $run = AgentRun::where( 'agent_id', $agent->id )->sole();

        $this->assertSame( AgentRun::SCHEDULE, $run->trigger );
        $this->assertSame( AgentRun::RUNNING, $run->status );
        $this->assertTrue( $agent->fresh()?->next_run_at?->isFuture() );
        Queue::assertPushed( RunAgent::class, 1 );

        // not due again in the next minute
        $run->forceFill( ['status' => AgentRun::DONE] )->save();
        $this->travel( 1 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );

        // runs missed while the agent is running aren't caught up
        $run->forceFill( ['status' => AgentRun::RUNNING] )->save();
        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );
    }


    public function testCommandScheduleSkipped()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );

        // due within the last minutes
        $this->travelTo( now()->addHour()->startOfHour()->addMinutes( 4 )->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );

        // nothing due before the full hour
        AgentRun::where( 'agent_id', $agent->id )->update( ['status' => AgentRun::DONE] );
        $this->travelTo( now()->addHour()->startOfHour()->subMinutes( 3 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );

        // runs missed by skipped calls are caught up
        $this->travel( 10 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 2, AgentRun::where( 'agent_id', $agent->id )->count() );
        $this->assertTrue( $agent->fresh()?->next_run_at?->isFuture() );
    }


    public function testCommandScheduleSaved()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        // stored value, SQL Server rounds the time
        $updated = $agent->fresh()?->updated_at;

        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        // advancing the next run doesn't reset the failure count
        $this->assertEquals( $updated, $agent->fresh()?->updated_at );

        // changing the schedule sets the next run
        $agent->update( ['schedule' => '30 6 * * *'] );
        $this->assertSame( '06:30', $agent->fresh()?->next_run_at?->format( 'H:i' ) );
    }


    public function testCommandScheduleOverlapping()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );

        // an overlapping command call advances the next run after this call fetched the agent
        Agent::retrieved( fn( Agent $model ) => Agent::withoutTenancy()->whereKey( $model->id )
            ->toBase()->update( ['next_run_at' => now()->addHour()] ) );

        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::where( 'agent_id', $agent->id )->count() );
        Queue::assertNothingPushed();
    }


    public function testCommandScheduleCatchUpLimit()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 5 * * *'] );

        $this->travelTo( today()->addDay()->setTime( 4, 0, 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        // runs missed more than an hour ago aren't caught up
        $this->travelTo( today()->setTime( 6, 30, 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::where( 'agent_id', $agent->id )->count() );

        // but runs missed within the last hour
        $this->travelTo( today()->addDay()->setTime( 4, 30, 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->travelTo( today()->setTime( 5, 20, 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );
    }


    public function testCommandLimited()
    {
        Queue::fake();
        config( ['cms.ai.agents.maxruns' => 1] );

        $first = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        $second = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );

        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, AgentRun::count() );
        $this->assertTrue( Dispatcher::limited() );
        Queue::assertPushed( RunAgent::class, 1 );

        // runs of the previous day don't count
        $this->travel( 1 )->days();
        $this->assertFalse( Dispatcher::limited() );
    }


    public function testCommandLost()
    {
        Notification::fake();
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        $lost = $this->addRun( $agent, ['created_at' => now()->subDay()->subMinute()] );

        // agents with lost runs aren't excluded as busy, starting them fails the lost runs
        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( AgentRun::FAILED, $lost->refresh()->status );
        $this->assertSame( 2, AgentRun::where( 'agent_id', $agent->id )->count() );
        Queue::assertPushed( RunAgent::class, 1 );
    }


    public function testCommandLostInactive()
    {
        Notification::fake();
        Queue::fake();

        $agent = $this->agent( ['status' => false] );
        $lost = $this->addRun( $agent, ['trigger' => AgentRun::MANUAL, 'created_at' => now()->subDay()->subMinute()] );
        $recent = $this->addRun( $agent, ['trigger' => AgentRun::MANUAL] );

        // inactive agents aren't started, so the hourly check fails their lost runs
        $this->travelTo( now()->addHour()->startOfHour()->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( AgentRun::FAILED, $lost->refresh()->status );
        $this->assertSame( AgentRun::RUNNING, $recent->refresh()->status );
        Queue::assertNothingPushed();
    }


    public function testCommandDisabled()
    {
        Queue::fake();
        config( ['cms.ai.agents.enabled' => false] );

        $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );

        $this->travel( 61 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::count() );
    }


    public function testManual()
    {
        Queue::fake();

        $agent = $this->agent();
        $run = Dispatcher::start( $agent, AgentRun::MANUAL );

        $this->assertSame( AgentRun::MANUAL, $run->trigger );
        $this->assertSame( AgentRun::RUNNING, $run->status );
        Queue::assertPushed( RunAgent::class, 1 );

        $this->expectException( \Aimeos\Cms\Exception::class );
        Dispatcher::start( $agent, AgentRun::MANUAL );
    }


    public function testManualWithChanges()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $this->travel( 1 )->seconds();

        // collected changes are passed to the next run of any trigger
        $run = Dispatcher::start( $agent, AgentRun::MANUAL );

        $this->assertSame( [$this->itemId( 1 )], array_column( $run->items ?? [], 'id' ) );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testManualLimited()
    {
        Queue::fake();
        config( ['cms.ai.agents.maxruns' => 1] );

        Dispatcher::start( $this->agent(), AgentRun::MANUAL );

        $this->expectException( \Aimeos\Cms\Exception::class );
        Dispatcher::start( $this->agent(), AgentRun::MANUAL );
    }


    public function testJob()
    {
        Prisma::fake( [TextResponse::fromText( 'Checked the pages' )] );

        $agent = $this->agent( ['status' => true] );
        $run = $this->addRun( $agent, ['items' => [['type' => 'page', 'id' => $this->itemId( 1 ), 'action' => 'saved']]] );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $run->refresh();
        $agent->refresh();

        $this->assertSame( AgentRun::DONE, $run->status );
        $this->assertSame( 'Checked the pages', $run->output );
        $this->assertSame( [], $run->steps );
        $this->assertNull( $run->changes );
        $this->assertNotNull( $run->finished_at );
        $this->assertSame( 'done', $agent->last_status );
        $this->assertFalse( request()->attributes->has( \Aimeos\Cms\Watch::SOURCE ) );
        $this->assertFalse( request()->attributes->has( \Aimeos\Cms\Utils::EDITOR ) );
        $this->assertFalse( app()->bound( Changes::class ) );
    }


    public function testJobRetry()
    {
        $run = $this->addRun( $this->agent() );
        Prisma::fake( [new \Aimeos\Prisma\Exceptions\RateLimitException( 'busy' )] );

        try {
            ( $job = new RunAgent( $run->id, 'test' ) )->withFakeQueueInteractions()->handle();
            $this->fail( 'Retryable error expected' );
        } catch( \Aimeos\Prisma\Exceptions\RateLimitException $e ) {
            $this->assertSame( 'busy', $e->getMessage() );
        }

        $job->assertNotFailed();
        $this->assertSame( AgentRun::RUNNING, $run->refresh()->status );
    }


    public function testJobRetryChanged()
    {
        $run = $this->addRun( $this->agent() );

        Prisma::fake( [new \Aimeos\Prisma\Exceptions\RateLimitException( 'busy' )] );
        // content changed by this attempt before the provider fails
        $element = Element::firstOrFail();
        \Illuminate\Support\Facades\Event::listen( \Aimeos\Cms\Events\Generated::class, fn() => Elements::save( $element->id, ['name' => 'Agent footer'], $this->user ) );

        // retries would repeat the changes, so the run fails
        ( $job = new RunAgent( $run->id, 'test' ) )->withFakeQueueInteractions()->handle();

        $job->assertFailedWith( \Aimeos\Cms\Exception::class );
        // the queue calls failed() with the error of the job
        $job->failed( $job->job->failedWith ); // @phpstan-ignore property.notFound

        $run->refresh();
        $this->assertSame( AgentRun::FAILED, $run->status );
        $this->assertStringContainsString( 'kept as drafts', (string) $run->error );
        // the drafts saved before the failure are listed in the run (MySQL JSON columns reorder the keys)
        $this->assertEquals( [['type' => 'element', 'id' => $element->id, 'path' => null, 'action' => 'saved']], $run->changes );
    }


    public function testJobDrafts()
    {
        Prisma::fake( [TextResponse::fromText( 'Renamed the footer' )] );

        $element = Element::firstOrFail();
        // the agent saves the element while it runs
        \Illuminate\Support\Facades\Event::listen( \Aimeos\Cms\Events\Generated::class, fn() => Elements::save( $element->id, ['name' => 'Agent footer'], $this->user ) );

        $run = $this->addRun( $this->agent() );
        ( new RunAgent( $run->id, 'test' ) )->handle();

        $element->refresh();

        $this->assertSame( AgentRun::DONE, $run->refresh()->status );
        // MySQL JSON columns reorder the keys
        $this->assertEquals( [['type' => 'element', 'id' => $element->id, 'path' => null, 'action' => 'saved']], $run->changes );
        // drafts of agents are found by the "AI draft" editor filter of the lists
        $this->assertSame( 'AI draft', $element->latest?->editor );
        $this->assertSame( 'Shared footer', $element->name );
    }


    public function testStartDeleted()
    {
        $agent = $this->agent();
        Agent::whereKey( $agent->id )->delete();

        try {
            Dispatcher::start( $agent, AgentRun::MANUAL );
            $this->fail( 'Exception expected' );
        } catch( \Aimeos\Cms\Exception $e ) {
            $this->assertSame( 'Agent not found', $e->getMessage() );
        }

        $this->assertSame( 0, AgentRun::count() );
    }


    public function testStartSync()
    {
        Prisma::fake( [TextResponse::fromText( 'Done' )] );
        $default = config( 'queue.default' );
        config( ['queue.default' => 'sync'] );

        try {
            $run = Manager::run( $this->agent()->id, $this->user );
        } finally {
            config( ['queue.default' => $default] );
        }

        // the finished run is returned, not the one before the job ran
        $this->assertSame( AgentRun::DONE, $run->status );
    }


    public function testStartQueueFailed()
    {
        $agent = $this->agent();
        $default = config( 'queue.default' );

        config( ['queue.default' => 'broken', 'queue.connections.broken' => ['driver' => 'broken']] );

        try {
            Dispatcher::start( $agent, AgentRun::MANUAL );
            $this->fail( 'Queue error expected' );
        } catch( \InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'broken', $e->getMessage() );
        } finally {
            config( ['queue.default' => $default] );
        }

        // the agent isn't blocked by a run without job
        $this->assertSame( AgentRun::FAILED, AgentRun::where( 'agent_id', $agent->id )->sole()->status );

        Queue::fake();
        Dispatcher::start( $agent, AgentRun::MANUAL );
        Queue::assertPushed( RunAgent::class, 1 );
    }


    public function testJobOwnerChanged()
    {
        Prisma::fake( [TextResponse::fromText( 'Done' )] );

        $agent = $this->agent();
        // saved by another user after the run was started
        $run = $this->addRun( $agent, ['user_id' => 'other'] );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $run->refresh();

        $this->assertSame( AgentRun::DONE, $run->status );
        $this->assertSame( (string) $this->user->id, $run->user_id );
    }


    public function testJobFailed()
    {
        Notification::fake();
        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *', 'events' => ['page.saved']] );

        for( $i = 1; $i < Dispatcher::MAXFAILURES; $i++ ) {
            $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()->subHour()] );
        }

        $run = $this->addRun( $agent );
        $this->listen( new Saved( 'page', $this->itemId( 1 ), 'v1', 'editor', [], tenant: 'test' ) );
        $this->assertSame( 1, $this->changes()->count() );

        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Invalid answer' ) );
        $this->assertSame( 0, $this->changes()->count() );

        $run->refresh();
        $agent->refresh();

        $this->assertSame( AgentRun::FAILED, $run->status );
        $this->assertSame( 'Invalid answer', $run->error );
        $this->assertNotNull( $run->finished_at );
        $this->assertSame( 'failed', $agent->last_status );
        $this->assertFalse( $agent->status );
        $this->assertNull( $agent->next_run_at );

        Notification::assertSentOnDemand( AgentFailed::class, function( AgentFailed $notification, array $channels, object $notifiable ) {
            return $notifiable->routes['mail'] === 'editor@example.com' && $notification->disabled
                && $notification instanceof \Illuminate\Contracts\Queue\ShouldQueue;
        } );

        // failed runs aren't recorded twice
        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Again' ) );

        $this->assertSame( 'Invalid answer', $run->refresh()->error );
        Notification::assertSentOnDemandTimes( AgentFailed::class, 1 );
    }


    public function testStartLostExhausted()
    {
        Notification::fake();
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );

        for( $i = 1; $i < Dispatcher::MAXFAILURES; $i++ ) {
            $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()] );
        }

        $lost = $this->addRun( $agent );

        // the new run doesn't hide that the lost run is the last of MAXFAILURES failures in a row
        $this->travel( 25 )->hours();
        Dispatcher::start( $agent, AgentRun::SCHEDULE );

        $this->assertSame( AgentRun::FAILED, $lost->refresh()->status );
        $this->assertFalse( $agent->refresh()->status );
        Notification::assertSentOnDemand( AgentFailed::class, fn( AgentFailed $notification ) => $notification->disabled );
    }


    public function testJobFailedAfterSave()
    {
        Notification::fake();
        $agent = $this->agent( ['status' => true] );

        for( $i = 1; $i < Dispatcher::MAXFAILURES; $i++ ) {
            $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()->subHour(), 'created_at' => now()->subHour()] );
        }

        $this->travel( 1 )->seconds();

        // saving the agent starts counting the failures again
        Manager::save( $agent->id, ['prompt' => 'Check the new pages'], $this->user );
        $run = $this->addRun( $agent );

        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Invalid answer' ) );

        $this->assertTrue( $agent->refresh()->status );
    }


    public function testJobFailedAfterSaveUnchanged()
    {
        Notification::fake();
        $agent = $this->agent( ['status' => true] );
        $this->travel( 1 )->hours();

        for( $i = 1; $i < Dispatcher::MAXFAILURES; $i++ ) {
            $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()] );
        }

        $this->travel( 1 )->seconds();

        // saving without changes starts counting the failures again, too
        Manager::save( $agent->id, ['prompt' => $agent->prompt], $this->user );
        $run = $this->addRun( $agent );

        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Invalid answer' ) );

        $this->assertTrue( $agent->refresh()->status );
    }


    public function testStartLostAfterAllAttempts()
    {
        Queue::fake();

        config( ['cms.ai.timeout' => 30000, 'cms.ai.maxtime' => 30000] );

        try {
            // all attempts of a run may take more than a day, the minimum of Dispatcher::LOST
            $this->assertGreaterThan( 86400, RunAgent::maxtime() );

            $agent = $this->agent();
            $this->addRun( $agent, ['created_at' => now()->subDays( 1 )->subHours( 4 )] );

            // runs whose jobs may still be retried by the queue aren't lost
            $this->expectExceptionMessage( 'The agent is already running' );
            Dispatcher::start( $agent, AgentRun::MANUAL );
        } finally {
            config( ['cms.ai.timeout' => 300, 'cms.ai.maxtime' => 900] );
        }
    }


    public function testStatusNameUnknown()
    {
        $this->expectException( \UnexpectedValueException::class );
        ( new AgentRun( ['status' => 9] ) )->statusName();
    }


    public function testJobDisabledAgent()
    {
        $agent = $this->agent( ['status' => false] );
        $run = $this->addRun( $agent, ['trigger' => AgentRun::SCHEDULE] );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $this->assertNull( AgentRun::find( $run->id ) );
    }


    public function testJobLost()
    {
        Notification::fake();
        Prisma::fake( [TextResponse::fromText( 'Done' )] );

        $agent = $this->agent();
        $run = $this->addRun( $agent );

        // marked as lost by the next start while the agent runs
        View::composer( 'cms::prompts.agent', fn() => Dispatcher::failed( $run, 'The agent run was lost' ) );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $run->refresh();

        $this->assertSame( AgentRun::FAILED, $run->status );
        $this->assertSame( 'The agent run was lost', $run->error );
        $this->assertNull( $run->output );
        $this->assertSame( 'failed', $agent->refresh()->last_status );
    }


    public function testJobFailOnTimeout()
    {
        $this->assertTrue( ( new RunAgent( 'run', 'agent', 'test' ) )->failOnTimeout );
    }


    public function testStartLost()
    {
        Notification::fake();
        Queue::fake();

        $agent = $this->agent();
        $lost = $this->addRun( $agent, ['created_at' => now()->subDay()->subMinute()] );

        // lost runs are failed when the agent starts the next time
        $run = Dispatcher::start( $agent, AgentRun::MANUAL );

        $this->assertSame( AgentRun::FAILED, $lost->refresh()->status );
        $this->assertSame( 'The agent run was lost', $lost->error );
        $this->assertSame( AgentRun::RUNNING, $run->status );
        Notification::assertSentOnDemandTimes( AgentFailed::class, 1 );

        // runs which may still be queued block the agent
        $this->expectExceptionMessage( 'The agent is already running' );
        Dispatcher::start( $agent, AgentRun::MANUAL );
    }


    public function testManagerRunsVisible()
    {
        $agent = $this->agent();
        $this->addRun( $agent, ['status' => AgentRun::DONE, 'user_id' => (string) $this->user->id, 'output' => 'Mine'] );
        $this->addRun( $agent, ['status' => AgentRun::DONE, 'user_id' => 'other', 'output' => 'Secret', 'changes' => [['type' => 'page']]] );

        $runs = Manager::runs( $agent->id, $this->user )->keyBy( 'user_id' );
        $outputs = $runs->pluck( 'output' )->all();

        $this->assertCount( 2, $outputs );
        $this->assertContains( 'Mine', $outputs );
        $this->assertContains( null, $outputs );
        $this->assertNotContains( 'Secret', $outputs );
        $this->assertNull( $runs['other']->changes );
        $this->assertTrue( $runs['other']->restricted );
        $this->assertFalse( $runs[(string) $this->user->id]->restricted );
    }


    public function testManagerRunsLimit()
    {
        $agent = $this->agent();

        foreach( range( 1, 3 ) as $num ) {
            $this->addRun( $agent, ['status' => AgentRun::DONE, 'created_at' => now()->subMinutes( $num )] );
        }

        $this->assertCount( 2, Manager::runs( $agent->id, $this->user, 2 ) );
        $this->assertCount( 1, Manager::runs( $agent->id, $this->user, 0 ) );
        $this->assertCount( 3, Manager::runs( $agent->id, $this->user ) );
    }


    public function testManagerSave()
    {
        $agent = $this->agent( ['status' => false] );

        $agent = Manager::save( $agent->id, ['status' => true, 'schedule' => '', 'events' => ['page.saved', 'page.saved']], $this->user );

        $this->assertTrue( $agent->status );
        $this->assertNull( $agent->schedule );
        $this->assertSame( ['page.saved'], $agent->events );
    }


    public function testManagerSaveNull()
    {
        $agent = $this->agent( ['status' => true] );

        $agent = Manager::save( $agent->id, ['status' => null], $this->user );

        $this->assertTrue( $agent->refresh()->status );
    }


    public function testManagerInvalidId()
    {
        $agent = $this->agent();
        $queried = false;

        // other IDs fail in databases with UUID columns like PostgreSQL
        \Aimeos\Cms\DB::connection()->listen( function( $query ) use ( &$queried ) {
            $queried = $queried || in_array( 'abc', $query->bindings, true );
        } );

        $this->assertCount( 0, Manager::runs( 'abc', $this->user ) );
        $this->assertSame( 1, Manager::drop( ['abc', $agent->id] ) );

        foreach( [fn() => Manager::run( 'abc', $this->user ), fn() => Manager::save( 'abc', [], $this->user )] as $fn )
        {
            try {
                $fn();
                $this->fail( 'Not found expected' );
            } catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
                $this->assertSame( Agent::class, $e->getModel() );
            }
        }

        $this->assertFalse( $queried );
    }


    public function testGraphql()
    {
        Queue::fake();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                addAgent(input: {name: "SEO", prompt: "Check the meta descriptions", status: true, events: ["page.published"]}) {
                    id name status events editor busy
                }
            }
        ' )->assertJsonPath( 'data.addAgent.name', 'SEO' )
            ->assertJsonPath( 'data.addAgent.events', ['page.published'] )
            ->assertJsonPath( 'data.addAgent.busy', false );

        $id = $response->json( 'data.addAgent.id' );

        $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!) { runAgent(id: $id) { id status trigger } }
        ', ['id' => $id] )->assertJsonPath( 'data.runAgent.status', 'running' );

        $this->actingAs( $this->user )->graphQL( '
            query { cmsAgents { id name busy } cmsAgentServer { enabled actions events editor } }
        ' )->assertJsonPath( 'data.cmsAgents.0.id', $id )
            ->assertJsonPath( 'data.cmsAgentServer.actions', ['save', 'run', 'drop'] )
            ->assertJsonPath( 'data.cmsAgents.0.busy', true )
            ->assertJsonPath( 'data.cmsAgentServer.editor', 'AI draft' )
            ->assertJsonPath( 'data.cmsAgentServer.enabled', true );

        $this->actingAs( $this->user )->graphQL( '
            query($id: ID!) { cmsAgentRuns(agent: $id, limit: 5) { id trigger status changes restricted } }
        ', ['id' => $id] )->assertJsonPath( 'data.cmsAgentRuns.0.trigger', AgentRun::MANUAL )
            ->assertJsonPath( 'data.cmsAgentRuns.0.changes', null )
            ->assertJsonPath( 'data.cmsAgentRuns.0.restricted', false );

        $this->actingAs( $this->user )->graphQL( '
            query($id: ID!) { cmsAgentRuns(agent: $id, limit: 101) { id } }
        ', ['id' => $id] )->assertGraphQLValidationKeys( ['limit'] );

        $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!) { dropAgent(id: [$id]) }
        ', ['id' => $id] );

        $this->assertSame( 0, Agent::count() );
        $this->assertSame( 0, AgentRun::count() );
    }


    public function testGraphqlPermission()
    {
        $user = $this->user( 'viewer@testbench', ['agent:view'] );

        $this->actingAs( $user )->graphQL( '
            mutation { addAgent(input: {name: "SEO", prompt: "Check"}) { id } }
        ' )->assertGraphQLErrorMessage( 'Insufficient permissions' );

        $this->actingAs( $user )->graphQL( '
            query { cmsAgentServer { actions } }
        ' )->assertJsonPath( 'data.cmsAgentServer.actions', [] );
    }


    public function testMcp()
    {
        Queue::fake();
        $agent = $this->agent();

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\RunAgent::class, ['id' => $agent->id] )
            ->assertOk()->assertSee( [AgentRun::MANUAL, 'running'] );

        $this->assertSame( AgentRun::RUNNING, AgentRun::sole()->status );
    }


    public function testMcpPermission()
    {
        $user = $this->user( 'viewer@testbench', ['agent:view'] );

        $agent = $this->agent();

        CmsServer::actingAs( $user )->tool( \Aimeos\Cms\Tools\RunAgent::class, ['id' => $agent->id] )
            ->assertHasErrors();

        $this->assertSame( 0, AgentRun::count() );
    }


    public function testPrune()
    {
        $agent = $this->agent();
        $old = $this->addRun( $agent, ['status' => AgentRun::DONE, 'created_at' => now()->subDays( 91 )] );
        $new = $this->addRun( $agent, ['status' => AgentRun::DONE] );

        $this->artisan( 'model:prune', ['--model' => [AgentRun::class]] )->assertSuccessful();

        $this->assertNull( AgentRun::find( $old->id ) );
        $this->assertNotNull( AgentRun::find( $new->id ) );
    }


    /**
     * Adds an agent owned by the test user.
     *
     * @param array<string, mixed> $data Agent fields
     */
    protected function agent( array $data = [] ) : Agent
    {
        $agent = ( new Agent( $data + ['name' => 'Test agent', 'prompt' => 'Check the pages'] ) )->owner( $this->user );
        $agent->save();

        return $agent;
    }


    /**
     * Passes the event to the agent listener.
     */
    protected function listen( object $event ) : void
    {
        app( AgentListener::class )->handle( $event );
    }


    /**
     * Returns the query for the collected changes.
     */
    protected function itemId( int $num ) : string
    {
        // item IDs are UUIDs, MariaDB rejects other values
        return sprintf( '00000000-0000-7000-8000-%012d', $num );
    }


    protected function changes() : \Illuminate\Database\Query\Builder
    {
        return \Aimeos\Cms\DB::connection()->table( 'cms_agent_changes' );
    }


    /**
     * Adds a run of the agent, running by default.
     *
     * @param array<string, mixed> $data Run fields
     */
    protected function addRun( Agent $agent, array $data = [] ) : AgentRun
    {
        $run = new AgentRun();
        $run->forceFill( $data + ['agent_id' => $agent->id, 'status' => AgentRun::RUNNING, 'trigger' => AgentRun::MANUAL, 'user_id' => $agent->user_id] )->save();

        return $run;
    }


    protected function user( string $email, array $perms ) : \App\Models\User
    {
        return \App\Models\User::forceCreate( [
            'name' => 'Test editor',
            'email' => $email,
            'password' => 'secret',
            'cmsperms' => $perms,
        ] );
    }
}
