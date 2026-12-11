<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    public function down() : void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        $schema->dropIfExists( 'cms_agent_changes' );
        $schema->dropIfExists( 'cms_agent_runs' );
        $schema->dropIfExists( 'cms_agents' );
    }


    public function up() : void
    {
        $schema = Schema::connection( \Aimeos\Cms\DB::name() );

        $schema->create( 'cms_agents', function( Blueprint $table ) {
            $table->uuid( 'id' )->primary();
            $table->string( 'tenant_id', 250 );
            $table->smallInteger( 'status' )->default( 0 );
            $table->string( 'name', 100 );
            $table->text( 'prompt' );
            $table->string( 'schedule', 100 )->nullable();
            $table->json( 'events' );
            // next due time of the schedule, NULL if the agent is inactive or has no schedule
            $table->timestamp( 'next_run_at' )->nullable();
            // owner the agent runs as, the user who saved it last
            $table->string( 'user_id', 64 );
            $table->string( 'user_type' );
            $table->string( 'guard', 64 );
            $table->string( 'editor' );
            $table->timestamps();

            $table->index( ['tenant_id', 'name'], 'idx_cms_agents_tenant_name' );
            $table->index( ['status', 'next_run_at'], 'idx_cms_agents_status_nextrun' );
        } );

        $schema->create( 'cms_agent_runs', function( Blueprint $table ) {
            $table->uuid( 'id' )->primary();
            $table->string( 'tenant_id', 250 );
            $table->foreignUuid( 'agent_id' )->constrained( 'cms_agents' )->cascadeOnDelete();
            // user the run acts as, only this user can see the results
            $table->string( 'user_id', 64 )->nullable();
            $table->smallInteger( 'status' );
            $table->string( 'trigger', 10 );
            $table->integer( 'skipped' )->default( 0 );
            $table->json( 'items' )->nullable();
            $table->json( 'changes' )->nullable();
            $table->mediumText( 'output' )->nullable();
            $table->json( 'steps' )->nullable();
            $table->text( 'error' )->nullable();
            $table->json( 'usage' )->nullable();
            $table->timestamp( 'created_at' )->nullable();
            $table->timestamp( 'finished_at' )->nullable();

            $table->index( ['status', 'created_at'], 'idx_cms_agent_runs_status_created' );
            $table->index( ['agent_id', 'created_at'], 'idx_cms_agent_runs_agent_created' );
            $table->index( ['tenant_id', 'created_at'], 'idx_cms_agent_runs_tenant_created' );
            $table->index( ['created_at'], 'idx_cms_agent_runs_created' );
        } );

        // changed items collected until they are passed to the next run of the agent
        $schema->create( 'cms_agent_changes', function( Blueprint $table ) {
            $table->string( 'tenant_id', 250 );
            $table->foreignUuid( 'agent_id' )->constrained( 'cms_agents' )->cascadeOnDelete();
            // changed page, element or file, the type is the model class like in cms_versions
            $table->string( 'changeable_type', 50 );
            $table->uuid( 'changeable_id' );
            $table->string( 'path' )->nullable();
            $table->string( 'action', 10 );
            $table->timestamps();

            $table->primary( ['agent_id', 'changeable_type', 'changeable_id'] );
            // newest changes of an agent for Collector::take() and the times for Collector::ready()
            $table->index( ['agent_id', 'updated_at', 'created_at'], 'idx_cms_agent_changes_agent_updated_created' );
        } );
    }
};
