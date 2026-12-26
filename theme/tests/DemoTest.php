<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Commands\Demo as DemoCommand;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\PageCache;
use Aimeos\Cms\Schema;
use Aimeos\Cms\Tenancy;
use Database\Seeders\DefaultDemo;
use Illuminate\Http\Response;
use Laravel\Prompts\Prompt;


class DemoTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use \Illuminate\Foundation\Testing\RefreshDatabase;


    public function testResolvesByConvention(): void
    {
        require_once __DIR__ . '/ConventionDemo.php';

        $this->assertInstanceOf( \Database\Seeders\ConventionDemo::class, DemoCommand::make( 'convention', 'x' ) );
        $this->assertInstanceOf( DefaultDemo::class, DemoCommand::make( '', 'x' ) );
        $this->assertInstanceOf( DefaultDemo::class, DemoCommand::make( 'missing', 'x' ) );
    }


    public function testSeedDefault(): void
    {
        config( ['cache.default' => 'array', 'cms.theme.cache' => 'file'] );
        Tenancy::valueUsing( fn() => 'demo' );
        PageCache::remember( fn() => ( new Response( 'cached page without logo' ) )
            ->header( 'Cache-Control', 'public' )
            ->setExpires( now()->addMinutes( 5 ) ),
            '',
        );

        ( new DefaultDemo( '', 'demo' ) )->seed();

        Tenancy::valueUsing( fn() => 'demo' );

        $home = PageView::where( 'tag', 'root' )->firstOrFail();

        $this->assertSame( '', $home->theme );
        $this->assertSame( 'demo', $home->tenant_id );
        $this->assertNotNull( $home->latest_id );
        $this->assertSame( 'Meridian Works', $home->config->website->data->title );
        $this->assertTrue( collect( (array) $home->content )->contains( fn( $item ) => ( $item->type ?? null ) === 'testimonial' ) );
        $logoId = $home->config->logo->data->file->id ?? null;
        $this->assertIsString( $logoId );
        $this->assertTrue( $home->files->has( $logoId ) );
        $this->assertSame( [$logoId], $home->config->logo->files );
        $this->assertSame( [$logoId], $home->latest->aux->config->logo->files );
        $this->assertNull( PageCache::response( '' ) );
        $response = $this->get( '/' );
        $response->assertSee( 'meridian-works-logo.svg', false );
        $response->assertSee( '"name": "Meridian Works"', false );
        $response->assertSee( 'class="login"', false );
        $response->assertSee( 'href="' . route( 'login' ) . '"', false );
        $this->assertGreaterThan( 0, PageView::where( 'path', 'blog' )->count() );
        $this->assertGreaterThan( 0, PageView::where( 'type', 'docs' )->count() );
        $pricing = collect( (array) $home->content )->first( fn( $item ) => ( $item->type ?? null ) === 'pricing' );
        $this->assertIsObject( $pricing );
        $this->assertSame(
            ['2–3 weeks', '6–10 weeks', 'Retained'],
            array_map( fn( $item ) => $item->prices[0]->label ?? null, (array) $pricing->data->items ),
        );

        foreach( (array) $pricing->data->items as $item )
        {
            foreach( (array) ( $item->prices ?? [] ) as $price ) {
                $this->assertFalse( isset( $price->amount ) && !is_int( $price->amount ) && !is_float( $price->amount ) );
            }
        }

        foreach( PageView::get() as $page )
        {
            $meta = (array) $page->meta;

            $this->assertArrayHasKey( 'meta-tags', $meta );
            $this->assertArrayHasKey( 'social-media', $meta );

            $description = $meta['meta-tags']->data->description ?? '';

            $this->assertNotSame( '', $description );
            $this->assertStringContainsString( $description, (string) $page );
            $this->assertStringContainsString( $description, (string) $page->latest );
        }
    }


    public function testPhotos(): void
    {
        $demo = new class( '', 'demo' ) extends DefaultDemo {
            protected const PHOTOS = [
                'one' => ['photo-1', 'One', 'First photo', 'height' => 1000],
                'two' => ['photo-1', 'Two', ['en' => 'Second photo', 'de' => 'Zweites Foto'], 'height' => 1000],
            ];

            /** @return array<int, string> */
            public function photos(): array
            {
                return [$this->img( 'one' ), $this->img( 'two' ), $this->cropped( 'one', 800, 600 )];
            }
        };

        [$one, $two, $cropped] = array_map( fn( $id ) => File::findOrFail( $id ), $demo->photos() );

        $this->assertSame( [1500, 1000], $one->meta->size ?? null );
        $this->assertSame( [1500, 1000], $one->latest->data->meta->size ?? null );
        $this->assertTrue( $one->latest->published );
        $this->assertSame( ['en' => 'First photo'], (array) $one->description );
        $this->assertEquals( ['en' => 'Second photo', 'de' => 'Zweites Foto'], (array) $two->description ); // MySQL sorts the keys
        $this->assertSame( [800, 600], $cropped->meta->size ?? null );
    }


    public function testSeedAgain(): void
    {
        Tenancy::valueUsing( fn() => 'other' );

        $demo = new DefaultDemo( '', 'demo' );
        $demo->seed();
        $demo->seed();

        $this->assertSame( 'other', Tenancy::value() );

        Tenancy::valueUsing( fn() => 'demo' );
        $home = PageView::where( 'tag', 'root' )->sole();

        $this->assertCount( 1, $home->elements );
        $this->assertNotEmpty( $home->files );
    }


    public function testSeedTheme(): void
    {
        ( new DefaultDemo( 'luxury', 'luxury' ) )->seed();

        Tenancy::valueUsing( fn() => 'luxury' );

        $home = PageView::where( 'tag', 'root' )->firstOrFail();

        $this->assertSame( 'luxury', $home->theme );
        $this->assertSame( 'luxury', $home->tenant_id );
    }


    public function testThemeDemosConfigureWebsiteTitle(): void
    {
        $paths = glob( dirname( __DIR__, 2 ) . '/themes/*/database/seeders/*Demo.php' ) ?: [];
        $paths[] = dirname( __DIR__ ) . '/database/seeders/DefaultDemo.php';

        foreach( $paths as $path ) {
            $this->assertStringContainsString(
                "'website' => Validation::entry( 'website', ['title' => ",
                (string) file_get_contents( $path ),
                $path,
            );
        }
    }


    public function testCommand(): void
    {
        $this->artisan( 'cms:demo', ['--theme' => 'luxury', '--tenant' => 'showcase'] )->assertExitCode( 0 );

        Tenancy::valueUsing( fn() => 'showcase' );

        $this->assertSame( 'luxury', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
    }


    public function testCommandAll(): void
    {
        Schema::register( dirname( __DIR__, 2 ) . '/themes/luxury', 'luxury' );

        $this->artisan( 'cms:demo', ['--all' => true] )->assertExitCode( 0 );

        Tenancy::valueUsing( fn() => 'luxury' );

        $this->assertSame( 'luxury', PageView::where( 'tag', 'root' )->firstOrFail()->theme );
    }


    public function testCommandProduction(): void
    {
        ( new DefaultDemo( '', 'demo' ) )->seed();
        app()->detectEnvironment( fn() => 'production' );
        Prompt::fallbackWhen( true ); // otherwise, production waits for input from the real console

        Tenancy::valueUsing( fn() => 'demo' );
        $id = PageView::where( 'tag', 'root' )->sole()->id;

        $this->artisan( 'cms:demo', ['--tenant' => 'demo'] )
            ->expectsConfirmation( 'Are you sure you want to run this command?', 'no' )
            ->assertExitCode( 1 );
        $this->assertSame( $id, PageView::where( 'tag', 'root' )->sole()->id );

        $this->artisan( 'cms:demo', ['--tenant' => 'demo', '--force' => true] )->assertExitCode( 0 );
        $this->assertNotSame( $id, PageView::where( 'tag', 'root' )->sole()->id );
    }


    /**
     * @param class-string<\Illuminate\Support\ServiceProvider> $provider
     * @param class-string<\Database\Seeders\AbstractDemo> $seeder
     */
    private function assertThemeImages( string $theme, string $provider, string $seeder, int $heroFiles,
        string $image, ?int $slides = null
    ) : void {
        app()->register( $provider );

        ( new $seeder( $theme, $theme ) )->seed();

        Tenancy::valueUsing( fn() => $theme );

        $home = PageView::where( 'tag', 'root' )->firstOrFail();
        $hero = collect( (array) $home->content )
            ->first( fn( $item ) => ( $item->type ?? null ) === 'hero' );

        $this->assertIsObject( $hero );
        $this->assertCount( $heroFiles, (array) ( $hero->data->files ?? [] ) );

        PageView::with( ['files', 'latest.files'] )->get()->each( function( PageView $page ) {
            $this->assertEqualsCanonicalizing( $page->latest->files->keys()->all(), $page->files->keys()->all(), $page->path );
        } );

        $response = $this->get( '/' );

        $response->assertOk();
        $response->assertSee( $image, false );

        if( $slides !== null ) {
            $this->assertSame( $slides, substr_count( (string) $response->getContent(), 'class="hero-slide"' ) );
        }
    }
}
