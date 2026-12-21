<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


abstract class AiTestAbstract extends CmsTestAbstract
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    protected function assertExecutionLimitRestored( callable $callback ): mixed
    {
        $limit = (int) ini_get( 'max_execution_time' );

        set_time_limit( 0 );

        try {
            $result = $callback();
            $this->assertSame( 0, (int) ini_get( 'max_execution_time' ) );

            return $result;
        } finally {
            set_time_limit( $limit );
        }
    }


	protected function defineEnvironment( $app )
	{
		parent::defineEnvironment( $app );

		$app['config']->set('cms.locales', 'en,de' );
		$app['config']->set('cms.ai.write', ['provider' => 'gemini', 'model' => 'test', 'api_key' => 'test']);
		$app['config']->set('cms.ai.agent', ['provider' => 'openai', 'model' => 'test', 'api_key' => 'test']);
		$app['config']->set('cms.ai.refine', ['provider' => 'gemini', 'model' => 'test', 'api_key' => 'test']);
		$app['config']->set('cms.ai.describe', ['provider' => 'gemini', 'api_key' => 'test']);
		$app['config']->set('cms.ai.erase', ['provider' => 'clipdrop', 'api_key' => 'test']);
		$app['config']->set('cms.ai.imagine', ['provider' => 'clipdrop', 'api_key' => 'test']);
		$app['config']->set('cms.ai.inpaint', ['provider' => 'stabilityai', 'api_key' => 'test']);
		$app['config']->set('cms.ai.isolate', ['provider' => 'clipdrop', 'api_key' => 'test']);
		$app['config']->set('cms.ai.repaint', ['provider' => 'gemini', 'api_key' => 'test']);
		$app['config']->set('cms.ai.uncrop', ['provider' => 'clipdrop', 'api_key' => 'test']);
		$app['config']->set('cms.ai.upscale', ['provider' => 'clipdrop', 'api_key' => 'test']);
		$app['config']->set('cms.ai.transcribe', ['provider' => 'openai', 'api_key' => 'test']);
		$app['config']->set('cms.ai.translate', ['provider' => 'deepl', 'api_key' => 'test']);

		\Aimeos\Cms\Schema::register( dirname( __DIR__, 2 ) . '/theme', 'cms', prefix: false );
	}


	protected function getPackageProviders( $app )
	{
		return array_merge( parent::getPackageProviders( $app ), [
			'Aimeos\Cms\AiServiceProvider',
			'Aimeos\Cms\GraphqlServiceProvider',
			'Nuwave\Lighthouse\LighthouseServiceProvider',
		] );
	}


    /**
     * Returns the binary data of a small valid PNG image.
     */
    protected function pngBinary() : string
    {
        $image = imagecreatetruecolor( 8, 8 );
        ob_start();
        imagepng( $image );
        $data = (string) ob_get_clean();
        imagedestroy( $image );

        return $data;
    }
}
