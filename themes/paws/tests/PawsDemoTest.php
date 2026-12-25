<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class PawsDemoTest extends ThemeTestAbstract
{
    use SeedsDemo;


    protected string $theme = 'paws';


    public function testGuide() : void
    {
        $response = $this->get( '/puppy-guide' );

        $response->assertOk();
        $response->assertSee( 'type-blog', false );
        $response->assertSee( 'Step by step' );
        $response->assertSee( 'Questions from pet owners' );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-paws', false );
        $response->assertSee( '"@type": "VeterinaryCare"', false );
        $response->assertSee( '"@type": "ReserveAction"', false );
        $response->assertSee( '"contactType": "emergency"', false );
        $response->assertSee( '"isAcceptingNewPatients": true', false );
        $response->assertSee( '"knowsAbout": ["Dogs","Cats","Rabbits","Guinea pigs","Ferrets"]', false );
        $response->assertSee( '"dayOfWeek": "https://schema.org/Saturday"', false );
        $response->assertSee( 'class="action-bar"', false );
        $response->assertSee( 'class="call" href="tel:+494055501230"', false );
        $response->assertSee( 'Health plans' );
        $response->assertSee( 'Most chosen' );
        $response->assertSee( '<li class="booking">', false );
        $response->assertSee( 'href="tel:+494055501299"', false );
    }


    public function testPages() : void
    {
        foreach( ['/new-clients', '/careers', '/privacy', '/imprint', '/emergencies', '/appointment'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/small-pets' )->assertSee( 'Questions from pet owners' );
    }


    public function testTeam() : void
    {
        $response = $this->get( '/team' );

        $response->assertOk();
        $response->assertSee( 'Dr. Lena Brandt' );
        $response->assertSee( 'Our clinic' );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\PawsServiceProvider',
        ] );
    }
}
