<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Agents\Changes;
use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Agents\Manager;
use Aimeos\Cms\Agents\Published;
use Aimeos\Cms\Agents\Runner;
use Aimeos\Cms\Events\Change;
use Aimeos\Cms\Events\Saved;
use Aimeos\Cms\DB;
use Aimeos\Cms\Facades\Elements;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Jobs\RunAgent;
use Aimeos\Cms\Listeners\AgentListener;
use Aimeos\Cms\Mcp\CmsServer;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Notifications\AgentFailed;
use Aimeos\Cms\Tools\PublishPage;
use Aimeos\Prisma\Prisma;
use Aimeos\Prisma\Responses\TextResponse;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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
            'cms.ai.agents.interval' => 1,
            'cms.ai.agents.maxruns' => 100,
            'cms.ai.agents.maxfailures' => 3,
            'cms.ai.agents.maxitems' => 20,
            'cms.ai.agents.debounce' => 120,
            'cms.ai.agents.mininterval' => 15,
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


    public function testValidateParent()
    {
        $page = PageView::firstOrFail();
        $this->assertSame( $page->id, $this->agent( ['parent_id' => $page->id] )->parent_id );

        foreach( ['home', '0194e4c5-0000-7000-8000-000000000000'] as $id )
        {
            try {
                $this->agent( ['parent_id' => $id] );
                $this->fail( 'Exception expected for ' . $id );
            } catch( \Aimeos\Cms\Exception $e ) {
                $this->assertSame( 'Page not found', $e->getMessage() );
            }
        }
    }


    public function testValidateInterval()
    {
        $this->expectException( \Aimeos\Cms\Exception::class );
        $this->expectExceptionMessage( '15 minutes' );
        // runs every five minutes during the night only
        $this->agent( ['schedule' => '*/5 1-2 * * *'] );
    }


    public function testInterval()
    {
        $expected = [0 => 1, 1 => 1, 5 => 5, 7 => 6, 45 => 30, 90 => 60];

        foreach( $expected as $value => $interval )
        {
            config( ['cms.ai.agents.interval' => $value] );
            $this->assertSame( $interval, Dispatcher::interval() );
        }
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


    public function testOwnerWithoutPublish()
    {
        $user = $this->user( 'nopublish@testbench', ['page:view', 'page:save'] );
        $agent = ( new Agent( ['name' => 'Test', 'prompt' => 'Do it', 'publish' => true] ) )->owner( $user );

        $this->assertFalse( $agent->publish );
        $this->assertSame( (string) $user->id, $agent->user_id );
        $this->assertSame( 'nopublish@testbench', $agent->editor );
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
        $this->assertSame( AgentRun::DONE, $agent->last_status );
        $this->assertNotNull( $agent->last_run_at );

        $this->addRun( $agent );
        $agent = Manager::search()->sole();

        $this->assertTrue( $agent->busy );
        $this->assertSame( AgentRun::RUNNING, $agent->last_status );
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

        $this->assertSame( AgentRun::DONE, $agents['First']->last_status );
        $this->assertSame( AgentRun::FAILED, $agents['Second']->last_status );
        // MAX() on UUID keys isn't supported by PostgreSQL and SQL Server
        $this->assertEmpty( array_filter( $sql, fn( $stmt ) => str_contains( $stmt, 'max(' ) ) );
    }


    public function testListener()
    {
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        $this->listen( new Saved( 'page', 'page-1', 'version-1', 'editor', ['path' => 'about'], tenant: 'test', source: 'graphql' ) );
        $this->listen( new Saved( 'element', 'element-1', 'version-2', 'editor', [], tenant: 'test', source: 'graphql' ) );
        $this->travel( 1 )->minutes();
        $this->listen( new Saved( 'page', 'page-1', 'version-3', 'editor', ['path' => 'about-us'], tenant: 'test', source: 'graphql' ) );

        $row = $this->changes()->sole();

        $this->assertSame( $agent->id, $row->agent_id );
        $this->assertSame( 'test', $row->tenant_id );
        $this->assertSame( 'page', $row->item_type );
        $this->assertSame( 'page-1', $row->item_id );
        $this->assertSame( 'about-us', $row->item_path );
        $this->assertSame( 'saved', $row->item_action );
        $this->assertLessThan( $row->updated_at, $row->created_at );
        $this->assertSame( 0, AgentRun::count() );
    }


    public function testListenerDisabled()
    {
        $this->agent( ['status' => false, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', 'page-1', 'version-1', 'editor', [], tenant: 'test' ) );

        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testListenerBulk()
    {
        $this->agent( ['status' => true, 'events' => ['page.saved']] );

        $this->listen( new \Aimeos\Cms\Events\Bulk( 'page', ['page-1', 'page-2', 'page-1'], ['v1', 'v2', 'v3'], [], tenant: 'test' ) );

        $this->assertSame( ['page-1', 'page-2'], $this->changes()->orderBy( 'item_id' )->pluck( 'item_id' )->all() );
    }


    public function testListenerParent()
    {
        $root = PageView::where( 'tag', 'root' )->firstOrFail();
        $child = PageView::where( 'parent_id', $root->id )->firstOrFail();
        $agent = $this->agent( ['status' => true, 'events' => ['page.saved', 'element.saved'], 'parent_id' => $child->id] );

        $this->listen( new Saved( 'page', $root->id, 'version-1', 'editor', [], tenant: 'test' ) );
        $this->listen( new Saved( 'element', 'element-1', 'version-2', 'editor', [], tenant: 'test' ) );
        $this->listen( new Saved( 'page', $child->id, 'version-3', 'editor', [], tenant: 'test' ) );

        $this->assertSame( [$child->id], $this->changes()->where( 'agent_id', $agent->id )->pluck( 'item_id' )->all() );
    }


    public function testListenerAgentSource()
    {
        $this->agent( ['status' => true, 'events' => ['page.saved']] );
        app()->instance( Changes::class, $changes = new Changes() );

        try {
            $this->listen( new Saved( 'page', 'page-1', 'version-1', 'AI draft', [], tenant: 'test', source: Runner::SOURCE ) );
        } finally {
            app()->forgetInstance( Changes::class );
        }

        $this->assertSame( 0, $this->changes()->count() );
        $this->assertTrue( $changes->has( 'version-1' ) );
        $this->assertFalse( $changes->has( 'version-2' ) );
    }


    public function testListenerUnpublished()
    {
        $this->agent( ['status' => true, 'events' => ['page.published']] );
        $this->listen( new \Aimeos\Cms\Events\Published( 'page', 'page-1', 'version-1', 'editor', [], published: false, tenant: 'test' ) );

        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChanges()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        foreach( ['page-1', 'page-2', 'page-1'] as $id )
        {
            $this->listen( new Saved( 'page', $id, 'v-' . $id, 'editor', ['path' => $id], tenant: 'test' ) );
            $this->travel( 1 )->seconds();
        }

        // not ready before the debounce time passed
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 0, AgentRun::count() );

        $this->travel( 3 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $run = AgentRun::where( 'agent_id', $agent->id )->sole();

        $this->assertSame( AgentRun::RUNNING, $run->status );
        $this->assertSame( AgentRun::EVENT, $run->trigger );
        $this->assertSame( (string) $this->user->id, $run->user_id );
        $this->assertSame( ['page-2', 'page-1'], array_column( $run->items ?? [], 'id' ) );
        $this->assertSame( 0, $run->skipped );
        $this->assertSame( 0, $this->changes()->count() );
        Queue::assertPushed( RunAgent::class, fn( RunAgent $job ) => $job->runId === $run->id && $job->queue === 'cms-agents' );
    }


    public function testCommandChangesMaxItems()
    {
        Queue::fake();
        config( ['cms.ai.agents.maxitems' => 1] );

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );

        foreach( ['page-1', 'page-2', 'page-3'] as $id )
        {
            $this->listen( new Saved( 'page', $id, 'v-' . $id, 'editor', [], tenant: 'test' ) );
            $this->travel( 1 )->seconds();
        }

        $this->travel( 3 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $run = AgentRun::where( 'agent_id', $agent->id )->sole();

        $this->assertSame( ['page-3'], array_column( $run->items ?? [], 'id' ) );
        $this->assertSame( 2, $run->skipped );
    }


    public function testCommandChangesUpdating()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', 'page-1', 'v1', 'editor', [], tenant: 'test' ) );

        // the item is saved again in the second the waiting changes are started
        $this->travel( 31 )->minutes();
        $this->listen( new Saved( 'page', 'page-1', 'v2', 'editor', [], tenant: 'test' ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( ['page-1'], array_column( AgentRun::where( 'agent_id', $agent->id )->sole()->items ?? [], 'id' ) );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesEventRemoved()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved', 'page.published']] );
        $this->listen( new Saved( 'page', 'page-1', 'v1', 'editor', [], tenant: 'test' ) );
        $agent->update( ['events' => ['page.published']] );

        $this->travel( 3 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::count() );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesDisabled()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', 'page-1', 'v1', 'editor', [], tenant: 'test' ) );
        $agent->update( ['status' => false] );

        $this->travel( 3 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 0, AgentRun::count() );
        $this->assertSame( 0, $this->changes()->count() );
    }


    public function testCommandChangesWhileRunning()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->addRun( $agent );
        $this->listen( new Saved( 'page', 'page-1', 'v1', 'editor', [], tenant: 'test' ) );

        $this->travel( 3 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( 1, $this->changes()->count() );
        Queue::assertNothingPushed();
    }


    public function testCommandChangesAfterRead()
    {
        Queue::fake();

        $agent = $this->agent( ['status' => true, 'events' => ['page.saved']] );
        $this->listen( new Saved( 'page', 'page-1', 'v1', 'editor', [], tenant: 'test' ) );
        $this->travel( 3 )->minutes();

        $added = false;
        $db = \Aimeos\Cms\DB::connection();

        // simulates a change committed by another editor after the changes were read
        $db->listen( function( $query ) use ( $agent, &$added ) {
            if( !$added && str_starts_with( $query->sql, 'select "item_type", "item_id", "item_path", "item_action"' ) )
            {
                $added = true;
                $this->changes()->insert( [
                    'tenant_id' => 'test', 'agent_id' => $agent->id, 'item_type' => 'page', 'item_id' => 'page-2', 'item_path' => null,
                    'item_action' => 'saved', 'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute(),
                ] );
            }
        } );

        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertTrue( $added );
        $this->assertSame( ['page-1'], array_column( AgentRun::where( 'agent_id', $agent->id )->sole()->items ?? [], 'id' ) );
        $this->assertSame( ['page-2'], $this->changes()->pluck( 'item_id' )->all() );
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

        $this->travelTo( now()->addHour()->startOfHour()->subMinutes( 2 )->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 0, AgentRun::where( 'agent_id', $agent->id )->count() );

        // the calls at the full hour and one minute later were skipped
        $this->travel( 4 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );

        // not started twice by the next call
        AgentRun::where( 'agent_id', $agent->id )->update( ['status' => AgentRun::DONE] );
        $this->travel( 1 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 1, AgentRun::where( 'agent_id', $agent->id )->count() );

        // after an outage of 90 minutes, the run due 30 minutes ago is caught up
        $this->travelTo( now()->addHour()->startOfHour()->subMinutes( 1 )->addSeconds( 5 ) );
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->travel( 90 )->minutes();
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( 2, AgentRun::where( 'agent_id', $agent->id )->count() );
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
        $this->listen( new Saved( 'page', 'page-1', 'v1', 'editor', [], tenant: 'test' ) );
        $this->travel( 1 )->seconds();

        // collected changes are passed to the next run of any trigger
        $run = Dispatcher::start( $agent, AgentRun::MANUAL );

        $this->assertSame( ['page-1'], array_column( $run->items ?? [], 'id' ) );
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

        $agent = $this->agent( ['status' => true, 'instructions' => 'Be brief'] );
        $run = $this->addRun( $agent, ['items' => [['type' => 'page', 'id' => 'page-1', 'action' => 'saved']]] );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $run->refresh();
        $agent->refresh();

        $this->assertSame( AgentRun::DONE, $run->status );
        $this->assertSame( 'Checked the pages', $run->output );
        $this->assertSame( [], $run->steps );
        $this->assertNotNull( $run->finished_at );
        $this->assertSame( AgentRun::DONE, $agent->last_status );
        $this->assertFalse( request()->attributes->has( \Aimeos\Cms\Watch::SOURCE ) );
        $this->assertFalse( request()->attributes->has( \Aimeos\Cms\Utils::EDITOR ) );
        $this->assertFalse( app()->bound( Changes::class ) );
    }


    public function testJobDisabledAgent()
    {
        $agent = $this->agent( ['status' => false] );
        $run = $this->addRun( $agent, ['trigger' => AgentRun::SCHEDULE] );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $this->assertNull( AgentRun::find( $run->id ) );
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
        // content changed by this attempt before the provider fails, also copies count
        \Illuminate\Support\Facades\Event::listen( \Aimeos\Cms\Events\Generated::class, function() {
            app( Changes::class )->ignore( fn() => app( Changes::class )->add( new Change( 'page', 'added', 'page-1', 'version-1' ) ) );
        } );

        // retries would repeat the changes, so the run fails
        ( $job = new RunAgent( $run->id, 'test' ) )->withFakeQueueInteractions()->handle();

        $job->assertFailedWith( \Aimeos\Cms\Exception::class );
        // the queue calls failed() with the error of the job
        $job->failed( $job->job->failedWith ); // @phpstan-ignore property.notFound

        $run->refresh();
        $this->assertSame( AgentRun::FAILED, $run->status );
        $this->assertStringContainsString( 'kept as drafts', (string) $run->error );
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
        config( ['cms.ai.agents.maxfailures' => 2] );

        $agent = $this->agent( ['status' => true, 'schedule' => '0 * * * *'] );
        $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()->subHour()] );
        $run = $this->addRun( $agent );

        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Invalid answer' ) );

        $run->refresh();
        $agent->refresh();

        $this->assertSame( AgentRun::FAILED, $run->status );
        $this->assertSame( 'Invalid answer', $run->error );
        $this->assertNotNull( $run->finished_at );
        $this->assertSame( AgentRun::FAILED, $agent->last_status );
        $this->assertFalse( $agent->status );
        $this->assertNull( $agent->next_run_at );

        Notification::assertSentOnDemand( AgentFailed::class, function( AgentFailed $notification, array $channels, object $notifiable ) {
            return $notifiable->routes['mail'] === 'editor@example.com' && $notification->disabled;
        } );

        // failed runs aren't recorded twice
        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Again' ) );

        $this->assertSame( 'Invalid answer', $run->refresh()->error );
        Notification::assertSentOnDemandTimes( AgentFailed::class, 1 );
    }


    public function testJobFailedAfterSave()
    {
        Notification::fake();
        config( ['cms.ai.agents.maxfailures' => 2] );

        $agent = $this->agent( ['status' => true] );
        $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()->subHour(), 'created_at' => now()->subHour()] );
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
        config( ['cms.ai.agents.maxfailures' => 2] );

        $agent = $this->agent( ['status' => true] );
        $this->travel( 1 )->hours();
        $this->addRun( $agent, ['status' => AgentRun::FAILED, 'finished_at' => now()] );
        $this->travel( 1 )->seconds();

        // saving without changes starts counting the failures again, too
        Manager::save( $agent->id, ['prompt' => $agent->prompt], $this->user );
        $run = $this->addRun( $agent );

        ( new RunAgent( $run->id, 'test' ) )->failed( new \Aimeos\Cms\Exception( 'Invalid answer' ) );

        $this->assertTrue( $agent->refresh()->status );
    }


    public function testJobLost()
    {
        Notification::fake();
        Prisma::fake( [TextResponse::fromText( 'Done' )] );

        $agent = $this->agent();
        $run = $this->addRun( $agent );

        // marked as lost by the scheduler while the agent runs
        View::composer( 'cms::prompts.agent', fn() => Dispatcher::failed( $run, 'The agent run was lost' ) );

        ( new RunAgent( $run->id, 'test' ) )->handle();

        $run->refresh();

        $this->assertSame( AgentRun::FAILED, $run->status );
        $this->assertSame( 'The agent run was lost', $run->error );
        $this->assertNull( $run->output );
        $this->assertSame( AgentRun::FAILED, $agent->refresh()->last_status );
    }


    public function testJobFailOnTimeout()
    {
        $this->assertTrue( ( new RunAgent( 'run', 'agent', 'test' ) )->failOnTimeout );
    }


    public function testCommandLost()
    {
        Notification::fake();
        Queue::fake();

        $this->travelTo( now()->startOfHour()->addMinutes( 30 ) );

        $agent = $this->agent();
        $lost = $this->addRun( $agent, ['created_at' => now()->subDay()->subMinute()] );
        $running = $this->addRun( $agent, ['created_at' => now()->subHours( 5 )] );

        // lost runs are only checked once an hour
        $this->artisan( 'cms:agents' )->assertSuccessful();
        $this->assertSame( AgentRun::RUNNING, $lost->refresh()->status );

        $this->travelTo( now()->addHour()->startOfHour() );
        $this->artisan( 'cms:agents' )->assertSuccessful();

        $this->assertSame( AgentRun::FAILED, $lost->refresh()->status );
        $this->assertSame( 'The agent run was lost', $lost->error );
        $this->assertSame( AgentRun::RUNNING, $running->refresh()->status );
        Notification::assertSentOnDemandTimes( AgentFailed::class, 1 );
    }


    public function testPublishedDraft()
    {
        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Agent', 'title' => 'Agent', 'path' => 'agent-page',
        ], $this->user, parent: PageView::where( 'tag', 'root' )->firstOrFail()->id );
        Pages::publish( $page->id, $this->user );

        $tool = Published::tools( [PublishPage::class] )[0];
        Auth::setUser( $this->user );

        app()->instance( Changes::class, $changes = new Changes() );

        try
        {
            // the agent saves on top of a draft of another editor
            $this->travel( 1 )->minutes();
            Pages::save( $page->id, ['title' => 'Draft'], $this->user );
            $this->travel( 1 )->minutes();
            $version = Pages::save( $page->id, ['name' => 'Agent changed'], $this->user );
            $changes->add( new Change( 'page', 'saved', $page->id, (string) $version->latest_id ) );

            $result = $tool( ['id' => [$page->id]] );
            $this->assertStringContainsString( 'unpublished draft of someone else', (string) json_decode( $result, true )['error'] );

            // a second save by the agent is based on its own version
            $this->travel( 1 )->minutes();
            $version = Pages::save( $page->id, ['name' => 'Agent changed again'], $this->user );
            $changes->add( new Change( 'page', 'saved', $page->id, (string) $version->latest_id ) );

            $result = $tool( ['id' => [$page->id]] );
            $this->assertStringContainsString( 'unpublished draft of someone else', (string) json_decode( $result, true )['error'] );
        }
        finally
        {
            app()->forgetInstance( Changes::class );
            Auth::forgetUser();
        }

        // based on the published version
        app()->instance( Changes::class, $changes = new Changes() );
        Pages::publish( $page->id, $this->user );
        Auth::setUser( $this->user );

        try
        {
            $this->travel( 1 )->minutes();
            $version = Pages::save( $page->id, ['name' => 'Agent final'], $this->user );
            $changes->add( new Change( 'page', 'saved', $page->id, (string) $version->latest_id ) );

            $this->assertStringNotContainsStringIgnoringCase( 'error', $tool( ['id' => [$page->id]] ) );
        }
        finally
        {
            app()->forgetInstance( Changes::class );
            Auth::forgetUser();
        }
    }


    public function testPublishedCopy()
    {
        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Source', 'title' => 'Source', 'path' => 'source-page',
        ], $this->user, parent: PageView::where( 'tag', 'root' )->firstOrFail()->id );

        $tools = \Aimeos\Cms\Agents\Copied::wrap( \Aimeos\Cms\Chat\Drafts::tools( [\Aimeos\Cms\Tools\CopyPage::class] ) );
        $publish = Published::tools( [PublishPage::class] )[0];
        Auth::setUser( $this->user );

        app()->instance( Changes::class, $changes = new Changes() );
        request()->attributes->set( \Aimeos\Cms\Watch::SOURCE, Runner::SOURCE );

        try
        {
            // the copy contains the unpublished draft of the source page
            $copy = json_decode( $tools[0]( ['id' => $page->id] ), true );

            $this->assertNotEmpty( $copy['id'] ?? null );
            $this->assertCount( 0, $changes );
            $this->assertStringContainsString( 'wasn\'t saved by you', $publish( ['id' => [$copy['id']]] ) );
        }
        finally
        {
            request()->attributes->remove( \Aimeos\Cms\Watch::SOURCE );
            app()->forgetInstance( Changes::class );
            Auth::forgetUser();
        }
    }


    public function testPublished()
    {
        $page = Pages::add( [
            'lang' => 'en', 'name' => 'Agent', 'title' => 'Agent', 'path' => 'agent-page',
        ], $this->user, parent: PageView::where( 'tag', 'root' )->firstOrFail()->id );
        $other = Pages::add( [
            'lang' => 'en', 'name' => 'Other', 'title' => 'Other', 'path' => 'other-page',
        ], $this->user, parent: PageView::where( 'tag', 'root' )->firstOrFail()->id );

        $tool = Published::tools( [PublishPage::class] )[0];
        Auth::setUser( $this->user );

        app()->instance( Changes::class, $changes = new Changes() );

        try
        {
            $result = $tool( ['id' => [$page->id]] );
            $this->assertStringContainsString( 'wasn\'t saved by you in this run', $result );

            // references would be published as they are at the scheduled time
            $result = $tool( ['id' => [$page->id], 'at' => now()->addDay()->toIso8601String()] );
            $this->assertStringContainsString( 'only publish immediately', $result );

            $versionId = (string) PageView::whereKey( $page->id )->value( 'latest_id' );
            $changes->add( new Change( 'page', 'saved', $page->id, $versionId ) );

            // all items must be saved by the run
            $result = $tool( ['id' => [$page->id, $other->id]] );
            $this->assertStringContainsString( 'Item "' . $other->id . '"', (string) json_decode( $result, true )['error'] );

            // publishing the page would publish the draft of the referenced element of another editor
            $element = Elements::add( ['type' => 'text', 'name' => 'Shared', 'data' => ['text' => 'Shared']], $this->user );
            DB::connection()->table( 'cms_version_element' )->insert( ['version_id' => $versionId, 'element_id' => $element->id] );

            $result = $tool( ['id' => [$page->id]] );
            $this->assertStringContainsString( 'item "' . $element->id . '"', (string) json_decode( $result, true )['error'] );

            $changes->add( new Change( 'element', 'saved', $element->id, (string) Element::whereKey( $element->id )->value( 'latest_id' ) ) );

            $result = $tool( ['id' => [$page->id]] );
            $this->assertStringNotContainsStringIgnoringCase( 'error', $result );
            $this->assertTrue( (bool) \Aimeos\Cms\Models\Version::whereKey( PageView::whereKey( $page->id )->value( 'latest_id' ) )->value( 'published' ) );
        }
        finally
        {
            app()->forgetInstance( Changes::class );
            Auth::forgetUser();
        }
    }


    public function testManagerRunsVisible()
    {
        $agent = $this->agent();
        $this->addRun( $agent, ['status' => AgentRun::DONE, 'user_id' => (string) $this->user->id, 'output' => 'Mine'] );
        $this->addRun( $agent, ['status' => AgentRun::DONE, 'user_id' => 'other', 'output' => 'Secret'] );

        $outputs = Manager::runs( $agent->id, $this->user )->pluck( 'output' )->all();

        $this->assertCount( 2, $outputs );
        $this->assertContains( 'Mine', $outputs );
        $this->assertContains( null, $outputs );
        $this->assertNotContains( 'Secret', $outputs );
    }


    public function testManagerSave()
    {
        $agent = $this->agent( ['status' => false] );

        $agent = Manager::save( $agent->id, ['status' => true, 'schedule' => '', 'parent_id' => '', 'events' => ['page.saved', 'page.saved']], $this->user );

        $this->assertTrue( $agent->status );
        $this->assertNull( $agent->schedule );
        $this->assertNull( $agent->parent_id );
        $this->assertSame( ['page.saved'], $agent->events );
    }


    public function testManagerSaveNull()
    {
        $agent = $this->agent( ['status' => true, 'publish' => true] );

        $agent = Manager::save( $agent->id, ['status' => null, 'publish' => null], $this->user );

        $this->assertTrue( $agent->refresh()->status );
        $this->assertTrue( $agent->publish );
    }


    public function testScheduleIntervalRaised()
    {
        $agent = $this->agent( ['status' => true, 'schedule' => '*/15 * * * *'] );
        config( ['cms.ai.agents.mininterval' => 60] );

        try {
            // agents running too often can still be switched off
            $agent = Manager::save( $agent->id, ['status' => false], $this->user );
            $this->assertFalse( $agent->refresh()->status );

            $this->expectException( \Aimeos\Cms\Exception::class );
            Manager::save( $agent->id, ['status' => true], $this->user );
        } finally {
            config( ['cms.ai.agents.mininterval' => 15] );
        }
    }


    public function testManagerInvalidId()
    {
        $agent = $this->agent();
        $queried = false;

        // other IDs fail in databases with UUID columns like PostgreSQL
        \Aimeos\Cms\DB::connection()->listen( function( $query ) use ( &$queried ) {
            $queried = $queried || in_array( 'abc', $query->bindings, true );
        } );

        $this->assertNull( Manager::get( 'abc' ) );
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
        ', ['id' => $id] )->assertJsonPath( 'data.runAgent.status', AgentRun::RUNNING );

        $this->actingAs( $this->user )->graphQL( '
            query { cmsAgents { id name busy } cmsAgentServer { enabled limited publish actions events } }
        ' )->assertJsonPath( 'data.cmsAgents.0.id', $id )
            ->assertJsonPath( 'data.cmsAgentServer.actions', ['save', 'run', 'drop'] )
            ->assertJsonPath( 'data.cmsAgents.0.busy', true )
            ->assertJsonPath( 'data.cmsAgentServer.enabled', true );

        $this->actingAs( $this->user )->graphQL( '
            query($id: ID!) { cmsAgentRuns(agent: $id) { id trigger status } }
        ', ['id' => $id] )->assertJsonPath( 'data.cmsAgentRuns.0.trigger', AgentRun::MANUAL );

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

        $response = CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\SaveAgent::class, [
            'name' => 'Links',
            'prompt' => 'Find broken links',
            'schedule' => '0 6 * * 1',
            'status' => true,
        ] );

        $response->assertOk()->assertSee( 'Find broken links' );
        $agent = Agent::sole();

        $this->assertSame( (string) $this->user->id, $agent->user_id );
        $this->assertNotNull( $agent->next_run_at );

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\SearchAgents::class, [] )
            ->assertOk()->assertSee( 'Links' );

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\GetAgent::class, ['id' => $agent->id] )
            ->assertOk()->assertSee( 'Find broken links' );

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\RunAgent::class, ['id' => $agent->id] )
            ->assertOk()->assertSee( AgentRun::MANUAL );

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\GetAgent::class, ['id' => $agent->id, 'runs' => 10] )
            ->assertOk()->assertSee( AgentRun::RUNNING )->assertDontSee( 'latest_run' );

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\DropAgent::class, ['id' => [$agent->id]] )
            ->assertOk();

        $this->assertSame( 0, Agent::count() );
        $this->assertSame( 0, AgentRun::count() );

        CmsServer::actingAs( $this->user )->tool( \Aimeos\Cms\Tools\GetAgent::class, ['id' => $agent->id] )
            ->assertOk()->assertSee( 'Agent not found.' );
    }


    public function testMcpPermission()
    {
        $user = $this->user( 'viewer@testbench', ['agent:view'] );

        CmsServer::actingAs( $user )->tool( \Aimeos\Cms\Tools\SaveAgent::class, ['name' => 'Links', 'prompt' => 'Find broken links'] )
            ->assertHasErrors();

        $this->assertSame( 0, Agent::count() );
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
