<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;


class GraphqlSettingTest extends GraphqlTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp(): void
    {
        parent::setUp();
        $this->bootRefreshesSchemaCache();

        config( ['cms.navdepth' => 3, 'cms.test.token' => 'global-secret'] );
        Settings::register( 'test', [
            'cms.test.token' => ['type' => 'string', 'secret' => true],
            'cms.test.group' => ['type' => 'composite', 'fields' => ['name' => ['type' => 'string']]],
        ] );

        $this->user = \App\Models\User::create( [
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => Permission::all(),
        ] );
    }


    public function testSettings(): void
    {
        $response = $this->actingAs( $this->user )->graphQL( '{
            cmsSettings { group key field value default overridden }
        }' );

        $items = collect( $response->json( 'data.cmsSettings' ) )->keyBy( 'key' )
            ->map( fn( $item ) => array_map( fn( $value ) => is_string( $value ) ? json_decode( $value, true ) ?? $value : $value, $item ) );

        $this->assertEquals( 'core', $items['cms.navdepth']['group'] );
        $this->assertEquals( 'number', $items['cms.navdepth']['field']['type'] );
        $this->assertSame( 3, $items['cms.navdepth']['value'] );
        $this->assertFalse( $items['cms.navdepth']['overridden'] );
        // secrets of the configuration are never available to tenants
        $this->assertFalse( $items['cms.test.token']['default'] );
        $this->assertStringNotContainsString( 'global-secret', $response->getContent() );
    }


    public function testSettingsPermission(): void
    {
        $this->user->cmsperms = ['page:view'];

        $response = $this->actingAs( $this->user )->graphQL( '{ cmsSettings { key } }' );

        $this->assertNotNull( $response->json( 'errors' ) );
        $this->assertNull( $response->json( 'data.cmsSettings' ) );
    }


    public function testSaveSettings(): void
    {
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($input: JSON!) {
                saveCmsSettings(input: $input) { key value overridden }
            }
        ', ['input' => json_encode( ['cms.navdepth' => 4, 'cms.test.token' => 'tenant-secret'] )] );

        $this->assertNull( $response->json( 'errors' ), $response->getContent() );
        $items = collect( $response->json( 'data.saveCmsSettings' ) )->keyBy( 'key' )
            ->map( fn( $item ) => array_map( fn( $value ) => is_string( $value ) ? json_decode( $value, true ) ?? $value : $value, $item ) );

        $this->assertSame( 4, $items['cms.navdepth']['value'] );
        $this->assertTrue( $items['cms.navdepth']['overridden'] );
        $this->assertTrue( $items['cms.test.token']['value'] );
        $this->assertStringNotContainsString( 'tenant-secret', $response->getContent() );
        $this->assertSame( 4, Settings::get( 'cms.navdepth' ) );
        $this->assertSame( 'tenant-secret', Settings::get( 'cms.test.token' ) );
    }


    public function testSaveSettingsNested(): void
    {
        // nested JSON objects are decoded as stdClass by the JSON scalar
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($input: JSON!) {
                saveCmsSettings(input: $input) { key }
            }
        ', ['input' => json_encode( ['cms.test.group' => ['name' => 'test']] )] );

        $this->assertNull( $response->json( 'errors' ), $response->getContent() );
        $this->assertSame( ['name' => 'test'], Settings::get( 'cms.test.group' ) );
    }


    public function testSaveSettingsInvalid(): void
    {
        foreach( ['{"cms.navdepth":50}', '{"cms.db":"other"}', '["a","b"]', '"string"', 'invalid'] as $input )
        {
            $response = $this->actingAs( $this->user )->graphQL( '
                mutation($input: JSON!) {
                    saveCmsSettings(input: $input) { key }
                }
            ', ['input' => $input] );

            $this->assertNotNull( $response->json( 'errors' ), $input );
        }

        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );
    }


    public function testSaveSettingsPermission(): void
    {
        $this->user->cmsperms = ['setting:view'];

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($input: JSON!) {
                saveCmsSettings(input: $input) { key }
            }
        ', ['input' => '{"cms.navdepth":4}'] );

        $this->assertNotNull( $response->json( 'errors' ) );
        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );
    }


    public function testSaveSettingsRestricted(): void
    {
        $this->user->forceFill( ['cmslangs' => json_encode( ['en'] )] )->save();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($input: JSON!) {
                saveCmsSettings(input: $input) { key }
            }
        ', ['input' => '{"cms.navdepth":4}'] );

        $this->assertNotNull( $response->json( 'errors' ) );
        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );
    }
}
