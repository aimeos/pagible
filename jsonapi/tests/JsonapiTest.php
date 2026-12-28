<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Permission;
use Aimeos\Cms\Access;
use Aimeos\Cms\Concerns\ResolvesFiles;
use Aimeos\Cms\Http\Middleware\ScopeJsonapi;
use Aimeos\Cms\Links;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Schema;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use LaravelJsonApi\Testing\MakesJsonApiRequests;


class JsonapiTest extends JsonapiTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;
    use MakesJsonApiRequests;

    protected $seeder = TestSeeder::class;


    protected function setUp(): void
    {
        parent::setUp();
        Access::using( fn() => ['denied', 'member'] );
    }


    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'cms.jsonapi.maxdepth', 2 );
    }


    protected function getPackageProviders( $app )
    {
        return array_merge( parent::getPackageProviders( $app ), [
            'LaravelJsonApi\Laravel\ServiceProvider'
        ] );
    }


    public function testJsonapiRateLimiter()
    {
        $this->assertNotNull( RateLimiter::limiter( 'cms-jsonapi' ) );
    }


    public function testSchema()
    {
        $response = $this->get( '/cms/schema' );

        $response->assertOk()
            ->assertHeader( 'Content-Type', 'application/schema+json' )
            ->assertJsonStructure( [
                '$schema',
                'type',
                'properties' => ['content', 'meta', 'config'],
                'additionalProperties',
            ] );
    }


    public function testPages()
    {

        $pages = \Aimeos\Cms\Models\PageView::where('tag', 'root')->get();

        $this->expectsDatabaseQueryCount( 6 ); // pages + page count + files + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->get( 'cms/pages' );

        $response->assertFetchedMany( $pages );
        $this->assertGreaterThanOrEqual( 1, count( $pages ) );
    }


    public function testPagesFilter()
    {

        $pages = \Aimeos\Cms\Models\PageView::where('tag', 'root')->get();

        $this->expectsDatabaseQueryCount( 6 ); // pages + page count + files + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )
            ->filter( ['domain' => 'mydomain.tld', 'path' => '', 'tag' => 'root'] )
            ->get( "cms/pages" );

        $response->assertFetchedMany( $pages );
    }


    public function testPage()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();

        $this->expectsDatabaseQueryCount( 4 ); // page + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page );
        $response->assertJsonPath( 'meta.baseurl', '/storage/' );
    }


    public function testPrivateFileUsesCoreAssetRoute()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $file = $this->privateFile( ['previews' => [500 => 'cms/test/private-500.svg']] );
        $items = [(object) ['files' => [$file->id]]];
        $this->actingAs( $this->viewer() );
        $result = $this->resolveFiles( $page, $items, collect( [$file->id => $file] ) );
        $asset = $result[0]->files[$file->id];

        $this->assertStringEndsWith( "/cmsasset/{$page->id}/{$file->id}", $asset->path );
        $this->assertStringEndsWith(
            "/cmsasset/{$page->id}/{$file->id}/500",
            ( (array) $asset->previews )[500],
        );
    }


    public function testPrivateFileOfRestrictedPageIsShownToAccessLinks()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $file = $this->privateFile();
        $link = Links::grant( $page->id, false, now()->getTimestamp() + 300, now()->getTimestampMs() );
        request()->cookies->set( Links::COOKIE, (string) $link->getValue() );

        try {
            $page = ( new ScopeJsonapi )->handle( request(), fn() => PageView::findOrFail( $page->id ) );
        } finally {
            request()->cookies->remove( Links::COOKIE );
        }

        $items = [(object) ['files' => [$file->id]]];
        $result = $this->resolveFiles( $page, $items, collect( [$file->id => $file] ) );

        $this->assertArrayHasKey( $file->id, (array) ( $result[0]->files ?? [] ) );
    }


    public function testPrivateFileOfPublicPageIsHiddenFromGuests()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $file = $this->privateFile();
        $items = [(object) ['files' => [$file->id]]];
        $result = $this->resolveFiles( $page, $items, collect( [$file->id => $file] ) );

        $this->assertObjectNotHasProperty( 'files', $result[0] );
    }


    public function testFileMetaIsHidden()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $file = File::firstOrFail();
        $file->forceFill( ['meta' => ['size' => [640, 480], 'test::lat' => 38.714]] );

        Schema::source( fn() => ['test' => ['content' => ['action' => ['fields' => [
            'action' => ['type' => 'hidden', 'value' => fn() => [(object) ['file' => $file]]],
        ]]]]] );

        $items = [(object) ['type' => 'test::action', 'files' => [$file->id], 'data' => new \stdClass()]];
        $json = (string) json_encode( $this->resolveFiles( $page, $items, collect( [$file->id => $file] ) ) );

        // neither in the files of the elements nor in the results of their actions
        $this->assertSame( 2, substr_count( $json, '"mime"' ) );
        $this->assertStringNotContainsString( '"meta"', $json );
        $this->assertStringNotContainsString( '38.714', $json );

        // still part of new versions
        $this->assertEquals( (object) ['size' => [640, 480], 'test::lat' => 38.714], (object) File::snapshot( $file->toArray() )['data']['meta'] );
    }


    public function testSchemaActionOverridesStoredCallable()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $stored = false;
        $trusted = null;
        $action = function( PageView $page ) use ( &$trusted ) {
            $trusted = $page->id;
            return 'trusted';
        };

        Schema::source( fn() => ['test' => ['content' => ['action' => ['fields' => [
            'action' => [
                'type' => 'hidden',
                'value' => $action,
            ],
        ]]]]] );

        $items = [(object) [
            'type' => 'test::action',
            'data' => (object) ['action' => function() use ( &$stored ) {
                $stored = true;
                return 'stored';
            }],
        ]];
        $result = $this->resolveFiles( $page, $items );

        $this->assertFalse( $stored );
        $this->assertSame( $page->id, $trusted );
        $this->assertSame( 'trusted', $result[0]->data->action );
    }


    public function testStoredCallableWithoutSchemaActionIsIgnored()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $stored = false;
        $items = [(object) [
            'type' => 'unknown',
            'data' => (object) ['action' => function() use ( &$stored ) {
                $stored = true;
                return 'stored';
            }],
        ]];
        $result = $this->resolveFiles( $page, $items );

        $this->assertFalse( $stored );
        $this->assertObjectNotHasProperty( 'action', $result[0]->data );
    }


    public function testPageIncludeAncestors()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'article')->firstOrFail();
        $expected = [];

        foreach( $page->ancestors as $item ){
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 5 ); // page + ancestors + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'ancestors' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertIncluded( $expected );
        $this->assertEquals( 2, count( $expected ) );
    }


    public function testPageIncludeChildren()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();
        $expected = [];

        foreach( $page->children->filter( fn($item) => $item->status > 0 ) as $item ) {
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 5 ); // page + child pages + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'children' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertIncluded( $expected );
        $this->assertGreaterThanOrEqual( 3, count( $expected ) );
    }


    public function testPageIncludeChildrenChildren()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();
        $expected = [];

        foreach( $page->children->filter( fn($item) => $item->status > 0 ) as $item ) {
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 6 ); // page + children + children.children + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'children.children' )->get( "cms/pages/{$page->id}" );

        $response->assertStatus( 200 );
    }


    public function testPageIncludeMenu()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();
        $expected = [];

        foreach( $page->menu as $item ) {
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 6 ); // page + ancestors + menu + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'menu' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertIncluded( $expected );
        $this->assertEquals( 4, count( $expected ) );
    }


    public function testPageIncludeMenuChildren()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();
        $expected = [];

        foreach( $page->menu as $item ) {
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 7 ); // page + ancestors + menu + children + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'menu,menu.children' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertIncluded( $expected );
        $this->assertEquals( 4, count( $expected ) );
    }


    public function testPageFilterSubtree()
    {

        $pages = \Aimeos\Cms\Models\PageView::where('tag', 'root')->get();
        $expected = [];

        foreach( $pages->first()->subtree as $item ) {
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 7 ); // page + count + files + elements + elements.files + page subtree + variants
        $response = $this->jsonApi()->expects( 'pages' )
            ->filter( ['domain' => 'mydomain.tld', 'path' => '', 'tag' => 'root'] )
            ->includePaths( 'subtree' )->get( "cms/pages" );

        $response->assertFetchedMany( $pages )->assertIncluded( $expected );
        $this->assertEquals( 4, count( $expected ) );
    }


    public function testPageIncludeSubtree()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();
        $expected = [];

        foreach( $page->subtree as $item ) {
            $expected[] = ['type' => 'navs', 'id' => $item->id];
        }

        $this->expectsDatabaseQueryCount( 5 ); // page + page subtree + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'subtree' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertIncluded( $expected );
        $this->assertEquals( 4, count( $expected ) );
    }


    public function testPageIncludeSubtreeAsEditor()
    {
        $page = \Aimeos\Cms\Models\PageView::where('tag', 'root')->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $user->id = 42;
        $user->tenant_id = \Aimeos\Cms\Tenancy::value();
        $this->actingAs( $user );

        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'subtree' )->get( "cms/pages/{$page->id}" );
        $response->assertFetchedOne( $page );
        $this->assertCount( 4, $response->json( 'included' ) );
    }


    public function testEditorsGetDrafts()
    {
        $root = PageView::where( 'tag', 'root' )->firstOrFail();
        $child = $root->children->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $user->id = 42;
        $user->tenant_id = \Aimeos\Cms\Tenancy::value();

        Permission::system( fn() => \Aimeos\Cms\Facades\Pages::save( $root->id, [
            'title' => 'Draft root',
            'meta' => ['meta-tags' => ['type' => 'meta-tags', 'data' => ['description' => 'Draft meta'], 'files' => []]],
        ] ) );
        Permission::system( fn() => \Aimeos\Cms\Facades\Pages::save( $child->id, ['name' => 'Draft child'] ) );

        $read = fn() => $this->jsonApi()->expects( 'pages' )->includePaths( 'children' )->get( "cms/pages/{$root->id}" );
        $list = fn() => $this->jsonApi()->expects( 'pages' )->get( 'cms/pages' );

        $response = $read();
        $this->assertSame( $root->title, $response->json( 'data.attributes.title' ) );
        $this->assertNotContains( 'Draft child', array_column( array_column( $response->json( 'included' ), 'attributes' ), 'name' ) );
        $this->assertNotSame( 'Draft root', $list()->json( 'data.0.attributes.title' ) );

        $this->actingAs( $user );

        $response = $read();
        $this->assertSame( 'Draft root', $response->json( 'data.attributes.title' ) );
        $this->assertSame( 'Draft meta', $response->json( 'data.attributes.meta.meta-tags.data.description' ) );
        $this->assertContains( 'Draft child', array_column( array_column( $response->json( 'included' ), 'attributes' ), 'name' ) );

        $response = $list();
        $this->assertSame( 'Draft root', $response->json( 'data.0.attributes.title' ) );
        $this->assertSame( 'Draft meta', $response->json( 'data.0.attributes.meta.meta-tags.data.description' ) );
    }


    public function testPageIncludeParent()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'article')->firstOrFail();
        $expected = $page->parent;

        $this->expectsDatabaseQueryCount( 5 ); // page + parent page + elements + elements.files + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'parent' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertIsIncluded( 'navs', $expected );
    }


    public function testPageDisabled()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'disabled')->firstOrFail();

        $this->expectsDatabaseQueryCount( 1 );
        $response = $this->jsonApi()->expects( 'pages' )->get( "cms/pages/{$page->id}" );

        $response->assertNotFound();
    }


    public function testPageDisabledParent()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'disabled-child')->firstOrFail();

        $this->expectsDatabaseQueryCount( 3 ); // page + parent + variants
        $response = $this->jsonApi()->expects( 'pages' )->includePaths( 'parent' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page )->assertDoesntHaveIncluded();
    }


    public function testPageHidden()
    {

        $page = \Aimeos\Cms\Models\PageView::where('tag', 'hidden')->firstOrFail();

        $this->expectsDatabaseQueryCount( 2 ); // page + variants
        $response = $this->jsonApi()->expects( 'pages' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page );
    }


    public function testRestrictedPageIsHiddenFromGuests()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );

        $response = $this->jsonApi()->expects( 'pages' )->get( "cms/pages/{$page->id}" );

        $response->assertNotFound();
    }


    public function testEditorFromAnotherTenantCannotReadUnpublishedPage()
    {
        $page = PageView::where( 'status', 0 )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );
        $user->id = 42;
        $user->tenant_id = 'other';
        $this->actingAs( $user );

        $this->jsonApi()->expects( 'pages' )
            ->get( "cms/pages/{$page->id}" )
            ->assertNotFound();
    }


    public function testAuthenticationOnlyPageIsVisibleToAuthenticatedUsers()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], [] ) );
        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'test';
        $this->actingAs( $user );

        $response = $this->jsonApi()->expects( 'pages' )->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page );
    }


    public function testAnyGrantedPermissionMakesPageVisible()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], ['denied', 'member'] ) );
        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'test';
        $this->actingAs( $user );
        Gate::define( 'denied', fn() => false );
        Gate::define( 'member', fn( $actualUser ) => $actualUser === $user );

        $response = $this->jsonApi()->expects( 'pages' )->get( "cms/pages/{$page->id}" );
        $response->assertFetchedOne( $page );
    }


    public function testDeniedPageIsHiddenFromAuthenticatedCollections()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], ['denied'] ) );
        $user = new \App\Models\User();
        $user->id = 42;
        $user->tenant_id = 'test';
        $this->actingAs( $user );
        Gate::define( 'denied', fn() => false );

        $response = $this->jsonApi()->expects( 'pages' )
            ->filter( ['tag' => 'root'] )
            ->get( 'cms/pages' );

        $response->assertSuccessful();
        $this->assertNotContains( $page->id, collect( $response->json( 'data', [] ) )->pluck( 'id' ) );
    }


    public function testAccessScopeIsLimitedToTheJsonapiRequest()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$page->id], ['member'] ) );
        $allowed = new \App\Models\User();
        $allowed->id = 42;
        $allowed->tenant_id = 'test';
        $denied = new \App\Models\User();
        $denied->id = 43;
        $denied->tenant_id = 'test';
        $this->actingAs( $allowed );
        Gate::define( 'member', fn( $user ) => $user === $allowed );

        $this->jsonApi()->expects( 'pages' )
            ->get( "cms/pages/{$page->id}" )
            ->assertFetchedOne( $page );

        $this->actingAs( $denied );
        $this->assertNotNull( PageView::find( $page->id ) );

        $this->jsonApi()->expects( 'pages' )
            ->get( "cms/pages/{$page->id}" )
            ->assertNotFound();
    }


    public function testRestrictedRelationshipsAreHiddenFromGuests()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $child = $page->children()->where( 'status', '>', 0 )->firstOrFail();
        Permission::system( fn() => PageAccess::set( [$child->id], [] ) );

        $response = $this->jsonApi()->expects( 'pages' )
            ->includePaths( 'children' )
            ->get( "cms/pages/{$page->id}" );

        $response->assertFetchedOne( $page );
        $this->assertNotContains( $child->id, collect( $response->json( 'included', [] ) )->pluck( 'id' ) );
    }


    /**
     * Creates a file stored on the private disk.
     *
     * @param array<string, mixed> $attributes Additional file attributes
     */
    private function privateFile( array $attributes = [] ): File
    {
        return File::forceCreate( [
            'disk' => 'private',
            'mime' => 'image/svg+xml',
            'name' => 'private.svg',
            'path' => 'cms/test/private.svg',
            'editor' => 'test',
        ] + $attributes );
    }


    /**
     * @param array<int|string, object> $items
     * @return array<int|string, object>
     */
    private function resolveFiles( PageView $page, array $items, ?\Illuminate\Support\Collection $files = null ): array
    {
        $resolver = new class {
            use ResolvesFiles;

            public function resolve( PageView $page, array $items, ?\Illuminate\Support\Collection $files ): array
            {
                return (array) $this->resolveFiles( $page, $items, $files );
            }
        };

        return $resolver->resolve( $page, $items, $files );
    }
}
