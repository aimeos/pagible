<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Album;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Validation;


class AlbumTest extends ThemeTestAbstract
{
    public function testLeaves() : void
    {
        $data = (object) [
            'pages' => [(object) ['layout' => 'text', 'text' => 'Story']],
            'files' => [(object) ['id' => 'b'], (object) ['id' => 'c'], (object) ['id' => 'a']],
        ];

        $leaves = Album::leaves( $data );

        $this->assertSame( ['text', 'framed', 'framed', 'full'], $leaves->pluck( 'layout' )->all() );
        $this->assertSame( ['b', 'c', 'a'], $leaves->pluck( 'file.id' )->filter()->values()->all() );
    }


    public function testLeavesOrder() : void
    {
        $data = (object) ['order' => 'name', 'files' => [(object) ['id' => 'b'], (object) ['id' => 'c'], (object) ['id' => 'a']]];
        $files = collect( [
            'a' => (object) ['name' => 'IMG_10.jpg'],
            'b' => (object) ['name' => 'img_9.jpg'],
            'c' => (object) ['name' => 'IMG_100.jpg'],
        ] );

        $leaves = Album::leaves( $data, $files );

        $this->assertSame( ['b', 'a', 'c'], $leaves->pluck( 'file.id' )->all() );
        $this->assertSame( ['full', 'framed', 'full'], $leaves->pluck( 'layout' )->all() );
    }


    public function testRequest() : void
    {
        $this->assertSame( '/access', Album::request( $this->page( ['request' => '/access', 'email' => 'we@example.com'] ) ) );
        $this->assertSame( 'mailto:we@example.com', Album::request( $this->page( ['email' => 'we@example.com'] ) ) );
        $this->assertSame( '', Album::request( $this->page( [] ) ) );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\AlbumServiceProvider',
        ] );
    }


    /**
     * Returns a page with the given owner settings.
     *
     * @param array<string, string> $owner Owner settings
     */
    protected function page( array $owner ) : PageView
    {
        $page = new PageView();
        $page->config = ['album::owner' => Validation::entry( 'album::owner', $owner, 'config' )];

        return $page->setRelation( 'ancestors', collect() );
    }
}
