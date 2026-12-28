<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Aimeos\Cms\Access;
use Aimeos\Cms\Mcp\CmsServer;
use Illuminate\Support\Facades\RateLimiter;


class ToolsTest extends McpTestAbstract
{
    // settings are read from the database
    use CmsWithMigrations;
    use RefreshDatabase;

    public function testMcpRateLimiter()
    {
        $this->assertNotNull( RateLimiter::limiter( 'cms-mcp' ) );
    }

    protected function setUp(): void
    {
        parent::setUp();

        Access::using( fn() => ['member', 'staff'] );

        $this->user = new \App\Models\User([
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => \Aimeos\Cms\Permission::all()
        ]);
    }


    // ── Discovery & Configuration ──────────────────────────────────────

    public function testGetAccess()
    {
        $response = CmsServer::actingAs($this->user)->tool( \Aimeos\Cms\Tools\GetAccess::class );

        $response->assertOk()->assertStructuredContent( ['access' => ['member', 'staff']] );
    }


    public function testGetAccessRequiresViewPermission()
    {
        $this->user->cmsperms = ['page:view'];

        $response = CmsServer::actingAs($this->user)->tool( \Aimeos\Cms\Tools\GetAccess::class );

        $response->assertHasErrors( ['Tool [get-access] not found.'] );
    }


    public function testGetLocales()
    {
        $response = CmsServer::actingAs($this->user)->tool( \Aimeos\Cms\Tools\GetLocales::class );

        $response->assertOk()->assertStructuredContent( ['locales' => ['en', 'de']] );
    }


    public function testGetSchemas()
    {
        $response = CmsServer::actingAs($this->user)->tool( \Aimeos\Cms\Tools\GetSchemas::class );

        $response->assertOk()
            ->assertSee( ['heading'] )
            ->assertSee( ['contents'] )
            ->assertSee( ['anyOf'] );
    }


    public function testGetSchemasFile()
    {
        CmsServer::actingAs($this->user)->tool( \Aimeos\Cms\Tools\GetSchemas::class )
            ->assertOk()->assertSee( ['"file":{"type":"object","properties":{}}'] );

        \Aimeos\Cms\Schema::source( fn() => ['photos' => ['file' => ['day' => ['type' => 'date'], 'camera' => ['type' => 'string']]]] );

        try
        {
            CmsServer::actingAs($this->user)->tool( \Aimeos\Cms\Tools\GetSchemas::class )
                ->assertOk()->assertSee( ['"photos::day":{"type":"string","format":"date"', '"photos::camera":{"type":"string","maxLength":255}'] );
        }
        finally
        {
            \Aimeos\Cms\Schema::source( null );
        }
    }
}
