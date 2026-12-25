<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class SolarDemoTest extends ThemeTestAbstract
{
    use SeedsDemo;


    protected string $theme = 'solar';


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-solar', false );
        $response->assertSee( '"@type": "HomeAndConstructionBusiness"', false );
        $response->assertSee( '"name": "Kelheim"', false );
        $response->assertSee( '"dayOfWeek": "https://schema.org/Friday"', false );
        $response->assertDontSee( 'class="emergency"', false );
        $response->assertSee( 'class="call-button" href="tel:+499415893410"', false );
        $response->assertSee( 'Donaustauf solar and battery' );
        $response->assertSee( 'Most chosen' );
    }


    public function testProject() : void
    {
        $response = $this->get( '/kelheim-heat-pump' );

        $response->assertOk();
        $response->assertSee( 'type-blog', false );
        $response->assertSee( 'Before and after' );
        $response->assertSee( 'Step by step' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\SolarServiceProvider',
        ] );
    }
}
