<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class SolidDemoTest extends ThemeTestAbstract
{
    use SeedsDemo;


    protected string $theme = 'solid';


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-solid', false );
        $response->assertSee( '"@type": "GeneralContractor"', false );
        $response->assertSee( '"name": "Harrogate"', false );
        $response->assertSee( '"dayOfWeek": "https://schema.org/Saturday"', false );
        $response->assertSee( 'class="call-button" href="tel:+441134960123"', false );
        $response->assertSee( 'Roundhay extension' );
    }


    public function testProject() : void
    {
        $response = $this->get( '/roundhay-extension' );

        $response->assertOk();
        $response->assertSee( 'type-blog', false );
        $response->assertSee( 'Before and after' );
        $response->assertSee( 'Build phases' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\SolidServiceProvider',
        ] );
    }
}
