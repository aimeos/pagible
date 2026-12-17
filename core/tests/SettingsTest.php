<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Events\SettingsSaved;
use Aimeos\Cms\Exceptions\InvalidInputException;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Jobs\IndexModels;
use Aimeos\Cms\Jobs\IndexPages;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Setting;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Settings;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Utils;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;


class SettingsTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'app.key', 'base64:' . base64_encode( random_bytes( 32 ) ) );
    }


    protected function setUp() : void
    {
        parent::setUp();

        // the editors of the test tenants are allowed to save their settings
        Tenancy::allowsUsing( fn() => true );

        config( ['cms.test.service' => ['provider' => 'openai', 'model' => 'gpt', 'api_key' => 'global-key', 'size' => 10]] );
        config( ['cms.test.token' => null] );

        Settings::register( 'test', [
            'cms.test.service' => [
                'type' => 'composite',
                'fields' => [
                    'provider' => ['type' => 'select', 'options' => [['value' => 'openai', 'label' => 'OpenAI'], ['value' => 'gemini', 'label' => 'Gemini']]],
                    'model' => ['type' => 'string', 'max' => 20, 'pattern' => '^[a-z0-9-]+$'],
                    'api_key' => ['type' => 'string', 'secret' => true],
                ],
            ],
            'cms.test.token' => ['type' => 'string', 'secret' => true],
        ] );
    }


    protected function tearDown() : void
    {
        Tenancy::valueUsing( fn() => 'test' );
        Tenancy::allowsUsing( null );
        parent::tearDown();
    }


    public function testCoreRegistered()
    {
        $core = array_filter( Settings::describe(), fn( $item ) => $item['group'] === 'core' );

        $this->assertEquals( ['cms.navdepth', 'cms.locales', 'cms.locales-mode', 'cms.image.quality'], array_values( array_column( $core, 'key' ) ) );
        $this->assertEquals( 'number', Settings::field( 'cms.navdepth' )['type'] );
        $this->assertNull( Settings::field( 'cms.db' ) );
    }


    public function testRegisterInvalid()
    {
        $invalid = [
            ['Invalid group', ['cms.test.a' => ['type' => 'string']]],
            ['test', ['app.key' => ['type' => 'string']]],
            ['test', ['cms.test.a' => ['type' => 'html']]],
            ['test', ['cms.test.a' => ['type' => 'number']]],
            ['test', ['cms.test.a' => ['type' => 'number', 'min' => 10, 'max' => 1]]],
            ['test', ['cms.test.a' => ['type' => 'number', 'min' => 1, 'max' => 2, 'step' => 0]]],
            ['test', ['cms.test.a' => ['type' => 'select', 'options' => 'none']]],
            ['test', ['cms.test.a' => ['type' => 'number', 'min' => 1, 'max' => 2, 'secret' => true]]],
            ['test', ['cms.test.a' => ['type' => 'composite']]],
            ['test', ['cms.test.a' => ['type' => 'composite', 'fields' => ['b' => ['type' => 'composite', 'fields' => []]]]]],
            ['test', ['cms.test.a' => ['type' => 'items', 'item' => ['b' => ['type' => 'string', 'secret' => true]]]]],
            ['test', ['cms.test.a' => ['type' => 'composite', 'fields' => ['b c' => ['type' => 'string']]]]],
        ];

        foreach( $invalid as [$group, $fields] )
        {
            try {
                Settings::register( $group, $fields );
                $this->fail( 'Registered invalid setting: ' . json_encode( $fields ) );
            } catch( \InvalidArgumentException ) {
                $this->assertNull( Settings::field( 'cms.test.a' ) );
            }
        }
    }


    public function testRegisterDuplicate()
    {
        $this->expectException( \LogicException::class );
        Settings::register( 'other', ['cms.navdepth' => ['type' => 'number', 'min' => 1, 'max' => 2]] );
    }


    public function testGetConfig()
    {
        config( ['cms.navdepth' => 3, 'cms.db' => 'testing'] );

        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );
        $this->assertSame( 'testing', Settings::get( 'cms.db' ) );
        $this->assertSame( 'none', Settings::get( 'cms.missing', 'none' ) );
        $this->assertFalse( Settings::overridden( 'cms.navdepth' ) );
    }


    public function testSaveGetReset()
    {
        Event::fake( [SettingsSaved::class] );
        config( ['cms.navdepth' => 3, 'cms.watch.channel' => 'cms'] );

        Settings::save( ['cms.navdepth' => '4', 'cms.locales-mode' => 'source'], $this->actor() );

        $this->assertSame( 4, Settings::get( 'cms.navdepth' ) );
        $this->assertSame( 'source', Settings::get( 'cms.locales-mode' ) );
        $this->assertTrue( Settings::overridden( 'cms.navdepth' ) );
        $this->assertEquals( 'editor@testbench', Setting::where( 'key', 'cms.navdepth' )->value( 'editor' ) );

        Settings::save( ['cms.navdepth' => null], $this->actor() );

        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );
        $this->assertFalse( Settings::overridden( 'cms.navdepth' ) );
        $this->assertSame( 'source', Settings::get( 'cms.locales-mode' ) );

        Event::assertDispatched( SettingsSaved::class, fn( SettingsSaved $e ) => $e->reset === ['cms.navdepth'] && $e->tenant === 'test' );
        // the saving user is the actor, not the authenticated one
        Event::assertDispatched( SettingsSaved::class, fn( SettingsSaved $e ) => $e->actorEmail === $this->actor()->email );
    }


    public function testSaveUpdates()
    {
        Settings::save( ['cms.navdepth' => 4], $this->actor() );
        Settings::save( ['cms.navdepth' => 2], $this->actor() );

        $this->assertSame( 2, Settings::get( 'cms.navdepth' ) );
        $this->assertSame( 1, Setting::count() );
    }


    public function testSaveInvalid()
    {
        $invalid = [
            ['cms.unknown' => 1],
            ['cms.db' => 'other'],
            ['cms.navdepth' => 0],
            ['cms.navdepth' => 5],
            ['cms.navdepth' => 'abc'],
            ['cms.navdepth' => INF],
            ['cms.navdepth' => 2.5],
            ['cms.navdepth' => '2.5'],
            ['cms.locales-mode' => 'other'],
            ['cms.image.quality' => 5],
            ['cms.test.service' => 'string'],
            ['cms.test.service' => ['provider' => 'unknown']],
            ['cms.test.service' => ['other' => 'value']],
            ['cms.test.service' => ['model' => 'Invalid Model']],
            ['cms.test.service' => ['model' => str_repeat( 'a', 21 )]],
            ['cms.test.token' => str_repeat( 'a', Settings::MAX_SECRET + 1 )],
            ['cms.test.token' => ['array']],
        ];

        foreach( $invalid as $values )
        {
            try {
                Settings::save( $values, $this->actor() );
                $this->fail( 'Saved invalid setting: ' . json_encode( $values ) );
            } catch( InvalidInputException $e ) {
                $this->assertSame( 0, Setting::count() );
            }
        }
    }


    public function testSaveStep()
    {
        Settings::register( 'other', ['cms.test.ratio' => ['type' => 'number', 'min' => 0, 'max' => 1, 'step' => 0.1]] );

        Settings::save( ['cms.test.ratio' => 0.3, 'cms.navdepth' => '3'], $this->actor() );

        $this->assertSame( 0.3, Settings::get( 'cms.test.ratio' ) );
        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );

        $this->expectException( InvalidInputException::class );
        Settings::save( ['cms.test.ratio' => 0.35], $this->actor() );
    }


    public function testSaveErrorWithoutValue()
    {
        try {
            Settings::save( ['cms.test.service' => ['model' => 'Secret Value!']], $this->actor() );
            $this->fail( 'Saved invalid setting' );
        } catch( InvalidInputException $e ) {
            $this->assertStringNotContainsString( 'Secret Value', $e->getMessage() );
        }
    }


    public function testSavePermission()
    {
        $this->expectException( PermissionException::class );
        Settings::save( ['cms.navdepth' => 4], $this->actor( null, ['setting:view'] ) );
    }


    public function testSaveRestricted()
    {
        $this->expectException( PermissionException::class );
        Settings::save( ['cms.navdepth' => 4], $this->actor( ['en'] ) );
    }


    public function testTenantIsolation()
    {
        config( ['cms.navdepth' => 3] );

        Settings::save( ['cms.navdepth' => 4], $this->actor() );

        // single tenant setup using the default tenant
        Tenancy::valueUsing( null );
        $this->assertSame( '', Tenancy::value() );
        $this->assertSame( 3, Settings::get( 'cms.navdepth' ) );

        Settings::save( ['cms.navdepth' => 1], $this->actor() );
        $this->assertSame( 1, Settings::get( 'cms.navdepth' ) );

        Tenancy::valueUsing( fn() => 'test' );
        $this->assertSame( 4, Settings::get( 'cms.navdepth' ) );

        $this->assertSame( 2, DB::connection( 'testing' )->table( 'cms_settings' )->count() );
    }


    public function testSecrets()
    {
        Settings::save( ['cms.test.service' => ['provider' => 'gemini', 'model' => 'flash', 'api_key' => 'tenant-key']], $this->actor() );

        $raw = DB::connection( 'testing' )->table( 'cms_settings' )->value( 'value' );
        $this->assertStringNotContainsString( 'tenant-key', $raw );

        // tenant value replaces the configuration array completely
        $this->assertEquals( ['provider' => 'gemini', 'model' => 'flash', 'api_key' => 'tenant-key'], Settings::get( 'cms.test.service' ) );

        $item = collect( Settings::describe() )->firstWhere( 'key', 'cms.test.service' );
        $this->assertEquals( ['provider' => 'gemini', 'model' => 'flash', 'api_key' => true], $item['value'] );
        $this->assertEquals( ['provider' => 'openai', 'model' => 'gpt', 'api_key' => false], $item['default'] );

        // TRUE keeps the stored secret
        Settings::save( ['cms.test.service' => ['provider' => 'gemini', 'model' => 'pro', 'api_key' => true]], $this->actor() );
        $this->assertEquals( 'tenant-key', Settings::get( 'cms.test.service' )['api_key'] );
        $this->assertEquals( 'pro', Settings::get( 'cms.test.service' )['model'] );

        // omitted secrets are kept too
        Settings::save( ['cms.test.service' => ['provider' => 'openai', 'model' => 'gpt']], $this->actor() );
        $this->assertEquals( ['provider' => 'openai', 'model' => 'gpt', 'api_key' => 'tenant-key'], Settings::get( 'cms.test.service' ) );

        // FALSE removes it
        Settings::save( ['cms.test.service' => ['provider' => 'gemini', 'api_key' => false]], $this->actor() );
        $this->assertEquals( ['provider' => 'gemini'], Settings::get( 'cms.test.service' ) );

        // empty strings remove it too
        Settings::save( ['cms.test.service' => ['provider' => 'gemini', 'api_key' => 'other-key']], $this->actor() );
        Settings::save( ['cms.test.service' => ['provider' => 'gemini', 'api_key' => '']], $this->actor() );
        $this->assertEquals( ['provider' => 'gemini'], Settings::get( 'cms.test.service' ) );
    }


    public function testSecretReset()
    {
        Settings::save( ['cms.test.token' => 'top-secret'], $this->actor() );
        Settings::save( ['cms.test.token' => null], $this->actor() );

        $this->assertFalse( Settings::overridden( 'cms.test.token' ) );
        $this->assertSame( 0, Setting::count() );
    }


    public function testSecretInherited()
    {
        config( ['cms.test.token' => 'global-token'] );

        // secrets of the configuration are no secrets stored by the tenant
        $items = collect( Settings::describe() )->keyBy( 'key' );
        $this->assertEquals( ['provider' => 'openai', 'model' => 'gpt', 'api_key' => false], $items['cms.test.service']['value'] );
        $this->assertEquals( ['provider' => 'openai', 'model' => 'gpt', 'api_key' => false], $items['cms.test.service']['default'] );
        $this->assertFalse( $items['cms.test.token']['value'] );
        $this->assertFalse( $items['cms.test.token']['default'] );

        // TRUE without stored secret doesn't copy the configuration secret
        Settings::save( ['cms.test.service' => ['provider' => 'gemini', 'api_key' => true]], $this->actor() );
        $this->assertEquals( ['provider' => 'gemini'], Settings::get( 'cms.test.service' ) );

        // and resets a string setting instead of storing an empty value
        Settings::save( ['cms.test.token' => true], $this->actor() );
        $this->assertFalse( Settings::overridden( 'cms.test.token' ) );
        $this->assertSame( 'global-token', Settings::get( 'cms.test.token' ) );

        config( ['cms.test.token' => null] );
    }


    public function testSecretDescribe()
    {
        Settings::save( ['cms.test.token' => 'top-secret'], $this->actor() );

        $json = json_encode( Settings::describe() );

        $this->assertStringNotContainsString( 'top-secret', $json );
        $this->assertStringNotContainsString( 'global-key', $json );
        $this->assertSame( 'top-secret', Settings::get( 'cms.test.token' ) );
    }


    public function testSecretMax()
    {
        $this->assertSame( Settings::MAX_SECRET, Settings::field( 'cms.test.token' )['max'] ?? null );
        $this->assertSame( Settings::MAX_SECRET, Settings::field( 'cms.test.service' )['fields']['api_key']['max'] ?? null );
    }


    public function testSecretPreviousKeys()
    {
        Settings::save( ['cms.test.token' => 'top-secret'], $this->actor() );

        $old = config( 'app.key' );
        $this->rekey( 'base64:' . base64_encode( random_bytes( 32 ) ), [$old] );

        $this->assertSame( 'top-secret', Settings::get( 'cms.test.token' ) );
    }


    public function testSecretDecryptFails()
    {
        Settings::save( ['cms.test.token' => 'top-secret'], $this->actor() );

        $this->rekey( 'base64:' . base64_encode( random_bytes( 32 ) ) );

        $this->expectException( DecryptException::class );
        Settings::get( 'cms.test.token' );
    }


    public function testMasked()
    {
        Settings::save( ['cms.test.service' => ['provider' => 'openai', 'api_key' => 'top-secret']], $this->actor() );

        $this->rekey( 'base64:' . base64_encode( random_bytes( 32 ) ) );

        $this->assertEquals( ['provider' => 'openai', 'api_key' => true], Settings::masked( 'cms.test.service' ) );
        $this->assertFalse( Settings::masked( 'cms.test.token' ) );
        $this->assertSame( 'global', Settings::masked( 'cms.unregistered', 'global' ) );
    }


    public function testCache()
    {
        Settings::save( ['cms.navdepth' => 4], $this->actor() );
        $this->assertSame( 4, Settings::get( 'cms.navdepth' ) );

        DB::connection( 'testing' )->table( 'cms_settings' )->delete();
        $this->assertSame( 4, Settings::get( 'cms.navdepth' ) );

        Cache::memo()->flush();
        $this->assertSame( config( 'cms.navdepth' ), Settings::get( 'cms.navdepth' ) );
    }


    public function testCacheLockReleased()
    {
        Settings::save( ['cms.navdepth' => 4], $this->actor() );
        Cache::memo()->flush();

        $this->assertSame( 4, Settings::get( 'cms.navdepth' ) );

        // refills and removals share the lock, so it must be free again afterwards
        $lock = Cache::lock( \Aimeos\Cms\Tenancy::key( 'cms-settings' ) . ':lock', 10 );
        $this->assertTrue( $lock->get() );
        $lock->release();
    }


    public function testLocales()
    {
        Settings::save( ['cms.locales' => 'fr,lb:fr|de,de,de-CH,it'], $this->actor() );

        $this->assertSame( 'fr,lb:fr|de,de,de-CH,it', Settings::get( 'cms.locales' ) );
        $this->assertEquals( ['fr', 'lb', 'de', 'de-CH', 'it'], Utils::locales() );
        $this->assertSame( 'fr', Utils::defaultLocale() );
        $this->assertEquals( ['lb', 'fr', 'de'], Utils::chain( 'lb' ) );
        $this->assertEquals( ['de-CH', 'de'], Utils::chain( 'de-CH' ) );
        $this->assertTrue( Utils::isLocale( 'lb' ) );
        $this->assertFalse( Utils::isLocale( 'en' ) );
    }


    public function testLocalesTenant()
    {
        Settings::save( ['cms.locales' => 'fr,de'], $this->actor() );

        // the tenant languages don't leak into other tenants
        Tenancy::valueUsing( fn() => 'other' );
        $this->assertEquals( ['en', 'de', 'fr'], Utils::locales() );
    }


    public function testLocalesIgnored()
    {
        // duplicate languages, the language itself and unlisted fallback languages are skipped
        Settings::save( ['cms.locales' => 'fr,lb:lb|it|de,de,fr'], $this->actor() );

        $this->assertEquals( ['fr', 'lb', 'de'], Utils::locales() );
        $this->assertEquals( ['lb', 'de'], Utils::chain( 'lb' ) );
    }


    public function testLocalesInvalid()
    {
        $invalid = [
            '',
            ['en'],
            'EN',
            'en,',
            'en, de',
            'en,de:',
            'en:de|fr|it|es,de,fr,it,es',
            str_repeat( 'a', 11 ),
            str_repeat( 'en,', 50 ) . 'en',
            'zh-Hant-TWX,de',
            'en,lb:zh-Hant-TWX',
        ];

        foreach( $invalid as $value )
        {
            try {
                Settings::save( ['cms.locales' => $value], $this->actor() );
                $this->fail( 'Saved invalid languages: ' . json_encode( $value ) );
            } catch( InvalidInputException $e ) {
                $this->assertSame( 0, Setting::count() );
            }
        }
    }


    public function testLocalesReindex()
    {
        $page = Permission::system( fn() => \Aimeos\Cms\Facades\Pages::add( ['lang' => 'en', 'name' => 'Home', 'path' => ''] ) );
        $scout = config( 'scout' );
        config( ['scout.driver' => 'meilisearch', 'scout.queue' => ['connection' => 'database', 'queue' => 'scout']] );
        Queue::fake();

        try {
            Settings::save( ['cms.navdepth' => 2], $this->actor() );
            Queue::assertNothingPushed();

            // the pages are reindexed by a queued job instead of the request saving the settings
            Settings::save( ['cms.locales' => 'en,de'], $this->actor() );
            Queue::assertNotPushed( IndexModels::class );

            // only one job per tenant waits in the queue
            Settings::save( ['cms.locales' => 'en,fr'], $this->actor() );

            $jobs = Queue::pushed( IndexPages::class );
            $this->assertCount( 1, $jobs );
            $this->assertSame( 'database', $jobs->first()->connection );
            $this->assertSame( 'scout', $jobs->first()->queue );

            unserialize( serialize( $jobs->first() ) )->handle();
            Queue::assertPushed( IndexModels::class, fn( IndexModels $job ) => $job->model === PageView::class && in_array( (string) $page->id, $job->ids, true ) );
        } finally {
            config( ['scout' => $scout] );
        }
    }


    public function testInternalValues()
    {
        $this->assertSame( 0, Settings::internal( 'cms.links.revoked', 0 ) );

        Settings::persist( 'cms.links.revoked', 123, $this->actor() );
        Settings::persist( 'cms.links.revoked', 456, $this->actor() );

        $this->assertSame( 456, Settings::internal( 'cms.links.revoked', 0 ) );
        $this->assertSame( 1, Setting::where( 'key', 'cms.links.revoked' )->count() );

        // internal values are neither settings nor shown in the settings panel
        $this->assertFalse( Settings::overridden( 'cms.links.revoked' ) );
        $this->assertNotContains( 'cms.links.revoked', array_column( Settings::describe(), 'key' ) );

        Tenancy::valueUsing( fn() => 'other' );
        $this->assertSame( 0, Settings::internal( 'cms.links.revoked', 0 ) );
    }


    public function testInternalValuesCantOverwriteSettings()
    {
        Settings::save( ['cms.navdepth' => 4], $this->actor() );

        $this->assertNull( Settings::internal( 'cms.navdepth' ) );

        $this->expectException( \LogicException::class );
        Settings::persist( 'cms.navdepth', 1 );
    }


    public function testSaveRejectsInternalValues()
    {
        $this->expectException( InvalidInputException::class );
        Settings::save( ['cms.links.revoked' => 0], $this->actor() );
    }


    protected function actor( ?array $langs = null, ?array $perms = null ) : \App\Models\User
    {
        return ( new \App\Models\User( [
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => $perms ?? Permission::all(),
        ] ) )->forceFill( ['cmslangs' => $langs === null ? null : json_encode( $langs )] );
    }


    protected function rekey( string $key, array $previous = [] ) : void
    {
        config( ['app.key' => $key, 'app.previous_keys' => $previous] );

        $this->app->forgetInstance( 'encrypter' );
        Crypt::clearResolvedInstance( 'encrypter' );
    }
}
