<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Tenancy;
use Database\Seeders\AxisDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;


class AxisDemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp() : void
    {
        parent::setUp();

        ( new AxisDemo( 'axis', 'axis' ) )->seed();
        Tenancy::valueUsing( fn() => 'axis' );
    }


    public function testDemo() : void
    {
        $this->assertSame( 'axis', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
        $this->assertCount( 15, PageView::all() );
        $this->assertCount( 10, PageView::where( 'type', 'project' )->where( 'status', 2 )->get() );
    }


    public function testHome() : void
    {
        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( 'theme-axis', false );
        $response->assertSee( '"@type":"ProfessionalService"', false );
        $response->assertSee( '"foundingDate":"2006"', false );
        $response->assertSee( '"dayOfWeek":"https://schema.org/Friday","opens":"09:00","closes":"16:00"', false );
        $response->assertSeeInOrder( ['<li class="enquiry">', '<a href="/contact#enquiry">Start a project</a>'], false );
        $response->assertSee( 'class="project-list layout-feature slider-container"', false );
        $response->assertSee( 'class="project-slider swiffy-slider', false );
        $response->assertSeeInOrder( ['Haus am Elbhang', 'Mediathek Altona', 'Elbkontor', 'Feuerwache Nord', 'slider-nav-next'], false );
        $response->assertDontSee( 'class="pagination"', false );
        $response->assertSee( 'German Architecture Prize 2023' );
        $response->assertDontSee( 'Villa Sa Punta' );
        $response->assertDontSee( 'class="project-filters"', false );
        $response->assertSee( 'Sandtorkai 41' );
        $response->assertSee( '&copy; 2006–', false );
    }


    public function testProject() : void
    {
        $response = $this->get( '/projects/mediathek-altona' );

        $response->assertOk();
        $response->assertSee( 'type-project', false );
        $response->assertSee( 'Mediathek Altona</h1>', false );
        $response->assertSeeInOrder( ['class="kicker"', 'Culture &amp; education', '2026'], false );
        $response->assertSeeInOrder( ['Location', 'Hamburg-Altona', 'Floor area', '4,850 m²', 'Client', 'Bücherhallen Hamburg', 'Status', 'Under construction', 'Competition', '1st prize, 2021'] );
        $response->assertSee( 'class="project-images"', false );
        $response->assertSee( 'Jonas Halvorsen, Paula Wendt, Ilias Demir' );
        $response->assertSee( '<a class="btn" href="/contact#enquiry">Start a project</a>', false );
        $response->assertSee( '"@type":"CreativeWork"', false );
        $response->assertSee( '"creativeWorkStatus":"Under construction"', false );
        $response->assertSee( '"contributor":[{"@type":"Person","name":"Jonas Halvorsen"}', false );
    }


    public function testProjects() : void
    {
        $response = $this->get( '/projects' );

        $response->assertOk();
        $response->assertSee( 'class="project-filters"', false );
        $response->assertSee( 'All projects <span class="count">10</span>', false );
        $response->assertSee( 'href="http://localhost/projects?typology=interior#work"', false );
        $response->assertDontSee( '?typology=landscape', false );
        $response->assertSee( 'class="project-index-head"', false );
        $response->assertSee( 'class="project-list layout-index"', false );
        $response->assertSeeInOrder( ['Speicher Umbau', 'Mediathek Altona', 'Grundschule am Park', 'Elbkontor'] );
        $response->assertSee( '"@type":"ItemList"', false );
        $response->assertSee( 'p=2', false );
        $response->assertDontSee( 'Feuerwache Nord' );

        $this->get( '/projects?p=2' )->assertSee( 'Feuerwache Nord' )->assertDontSee( 'Speicher Umbau' );
    }


    public function testProjectsFilter() : void
    {
        $response = $this->get( '/projects?typology=residential' );

        $response->assertOk();
        $response->assertSeeInOrder( ['href="http://localhost/projects?typology=residential#work"', 'aria-current="true"', 'Culture &amp; education'], false );
        $response->assertSeeInOrder( ['Speicher Umbau', 'Haus am Elbhang', 'Villa Sa Punta', 'Wohnhof Winterhude', 'Haus in den Kiefern'] );
        $response->assertDontSee( 'Mediathek Altona' );
        $response->assertDontSee( 'p=2', false );

        $this->get( '/projects?typology=unknown' )
            ->assertOk()
            ->assertSee( 'Speicher Umbau' )
            ->assertSee( 'Mediathek Altona' );
    }


    public function testProjectsInvalid() : void
    {
        foreach( ['elbkontor' => ['name', ' '], 'feuerwache-nord' => ['year', 'none'], 'villa-sa-punta' => ['typology', 'bogus']] as $path => [$key, $value] )
        {
            $page = PageView::where( 'path', 'projects/' . $path )->firstOrFail();
            $content = $page->content;
            $content[0]->data->{$key} = $value;
            $page->variant->update( ['content' => $content] );
        }

        $response = $this->get( '/projects' );

        $response->assertOk();
        $response->assertSee( 'All projects <span class="count">9</span>', false );
        $response->assertDontSee( 'Elbkontor' );
        $response->assertSee( 'Villa Sa Punta' );

        $this->get( '/projects?p=2' )->assertSee( 'Feuerwache Nord' );
        $this->get( '/projects/feuerwache-nord' )->assertOk()->assertDontSee( '"dateCreated"', false );
    }


    public function testPages() : void
    {
        foreach( ['/projects', '/studio', '/services', '/contact'] as $path ) {
            $this->get( $path )->assertOk();
        }

        $this->get( '/services' )->assertSee( '12–16%' );
        $this->get( '/contact' )->assertSee( 'Location of the site' )->assertSee( 'id="enquiry"', false );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'Aimeos\Cms\AxisServiceProvider',
        ] );
    }
}
