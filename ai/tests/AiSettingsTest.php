<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\AiClient;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;


class AiSettingsTest extends AiTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    public function testRegistered()
    {
        $field = Settings::field( 'cms.ai.write' );

        $this->assertEquals( 'composite', $field['type'] );
        $this->assertEquals( ['provider', 'model', 'api_key'], array_keys( $field['fields'] ) );
        $this->assertTrue( $field['fields']['api_key']['secret'] );
        $this->assertContains( 'gemini', array_column( $field['fields']['provider']['options'], 'value' ) );
    }


    public function testProvidersOfOperation()
    {
        $providers = fn( string $op ) => array_column( Settings::field( 'cms.ai.' . $op )['fields']['provider']['options'], 'value' );

        $this->assertContains( 'deepl', $providers( 'translate' ) );
        $this->assertNotContains( 'elevenlabs', $providers( 'write' ) );
        $this->assertContains( 'removebg', $providers( 'isolate' ) );
        $this->assertNotContains( 'deepl', $providers( 'isolate' ) );
        $this->assertContains( 'gemini', $providers( 'describe' ) );
        $this->assertNotContains( 'deepgram', $providers( 'describe' ) );
        $this->assertNotContains( 'kling', $providers( 'describe' ) );
        $this->assertNotContains( 'removebg', $providers( 'describe' ) );
    }


    public function testTenantProviderOtherType()
    {
        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        Settings::save( ['cms.ai.write' => ['provider' => 'elevenlabs']], $this->actor() );
    }


    public function testGlobalProviderLowercase()
    {
        config( ['cms.ai.write.provider' => 'OpenAI'] );

        // registers the AI settings again
        $hooks = \Aimeos\Cms\Hooks::get();
        $hooks->settings = array_filter( $hooks->settings, fn( $field ) => $field['group'] !== 'ai' );
        ( fn() => $this->settings() )->call( $this->app->getProvider( \Aimeos\Cms\AiServiceProvider::class ) );

        $this->assertSame( 'openai', config( 'cms.ai.write.provider' ) );
    }


    public function testTenantProvider()
    {
        config( ['cms.ai.write' => ['provider' => 'gemini', 'model' => 'test', 'api_key' => 'test', 'temperature' => 0.5]] );

        Settings::save( ['cms.ai.write' => ['provider' => 'openai', 'model' => 'gpt-5', 'api_key' => 'tenant']], $this->actor() );

        $this->assertSame( 'openai', AiClient::name( 'write' ) );
        $this->assertTrue( AiClient::available( 'write' ) );
        // request options are always the global ones
        $this->assertEquals( ['temperature' => 0.5], AiClient::options( 'write' ) );
    }


    public function testTenantKeyNotDecryptable()
    {
        Settings::save( ['cms.ai.write' => ['provider' => 'openai', 'model' => 'gpt-5', 'api_key' => 'tenant']], $this->actor() );

        // e.g. a backup restored with a different APP_KEY
        config( ['app.key' => 'base64:' . base64_encode( random_bytes( 32 ) ), 'app.previous_keys' => []] );
        $this->app->forgetInstance( 'encrypter' );
        \Illuminate\Support\Facades\Crypt::clearResolvedInstance( 'encrypter' );

        $this->assertSame( 'openai', AiClient::name( 'write' ) );
        $this->assertTrue( AiClient::available( 'write' ) );
    }


    public function testTenantDisabled()
    {
        Settings::save( ['cms.ai.write' => ['model' => 'gpt-5']], $this->actor() );

        // the tenant value replaces the configuration, the global provider isn't used
        $this->assertFalse( AiClient::available( 'write' ) );
    }


    public function testTenantProviderInvalid()
    {
        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        Settings::save( ['cms.ai.write' => ['provider' => 'unknown']], $this->actor() );
    }


    protected function actor() : \App\Models\User
    {
        return ( new \App\Models\User( [
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => Permission::all(),
        ] ) )->forceFill( ['cmslangs' => null] );
    }
}
