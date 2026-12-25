<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class FlowDemoTest extends ThemeTestAbstract
{
    use SeedsDemo;


    protected string $theme = 'flow';


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-flow', false );
        $response->assertSee( '"@type": "Plumber"', false );
        $response->assertSee( '"name": "Kirchzarten"', false );
        $response->assertSee( '"contactType": "emergency"', false );
        $response->assertSee( '"dayOfWeek": "https://schema.org/Friday"', false );
        $response->assertSee( 'class="emergency"', false );
        $response->assertSee( '24/7 emergency service' );
        $response->assertSee( 'href="tel:+497614587299"', false );
        $response->assertSee( 'class="call-button" href="tel:+497614587210"', false );
        $response->assertSee( 'Herdern heat pump' );
        $response->assertSee( 'Most booked' );
    }


    public function testProject() : void
    {
        $response = $this->get( '/herdern-heat-pump' );

        $response->assertOk();
        $response->assertSee( 'type-blog', false );
        $response->assertSee( 'Before and after' );
        $response->assertSee( 'Step by step' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\FlowServiceProvider',
        ] );
    }
}
