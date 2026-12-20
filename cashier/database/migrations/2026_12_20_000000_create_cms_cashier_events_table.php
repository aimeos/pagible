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
        Schema::dropIfExists( 'cms_cashier_events' );
    }


    /**
     * Returns the connection of the users table, so entries are written in the same
     * transaction as the access projection of the user.
     */
    public function getConnection() : ?string
    {
        $class = config( 'auth.providers.users.model', 'App\\Models\\User' );
        return ( new $class() )->getConnectionName();
    }


    /**
     * Creates the purchase history next to the users table.
     */
    public function up() : void
    {
        Schema::create( 'cms_cashier_events', function( Blueprint $table ) {
            $table->id();
            $table->string( 'tenant_id', 250 );
            $table->string( 'user_id', 64 );
            $table->string( 'action', 10 );
            $table->string( 'provider', 32 );
            $table->string( 'source_id', 255 );
            $table->string( 'role', 100 );
            $table->unsignedSmallInteger( 'quantity' )->default( 1 );
            $table->string( 'reason', 10 )->default( '' );
            $table->timestamp( 'ends_at' )->nullable();
            $table->timestamp( 'occurred_at' );

            $table->index( ['tenant_id', 'occurred_at'], 'idx_cms_cashier_events_tenant_occurred' );
            $table->index( ['tenant_id', 'action', 'occurred_at'], 'idx_cms_cashier_events_tenant_action' );
            // searches by payment source ID or role
            $table->index( ['tenant_id', 'source_id'], 'idx_cms_cashier_events_tenant_source' );
            $table->index( ['tenant_id', 'role'], 'idx_cms_cashier_events_tenant_role' );
            $table->index( 'user_id', 'idx_cms_cashier_events_user' );
        } );
    }
};
