<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestSeeder;
use Aimeos\Cms\Models\PageView;
use Aimeos\Nestedset\NestedSet;


class GraphqlPageTest extends GraphqlTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function setUp(): void
    {
        parent::setUp();

        $this->bootRefreshesSchemaCache();

        $this->user = new \App\Models\User([
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
            'cmsperms' => \Aimeos\Cms\Permission::all()
        ]);
    }


    public function testPage()
    {
        $page = PageView::where('tag', 'root')->firstOrFail();

        // Prepare expected attributes
        $attr = collect($page->getAttributes())
            ->except(['tenant_id', 'latest_id', 'source', 'variant_id', 'hashes', 'stale', 'variant_deleted_at', NestedSet::LFT, NestedSet::RGT, NestedSet::DEPTH])
            ->all();

        $expected = [
            'id' => (string) $page->id,
            'has' => $page->has,
            'meta' => (array) $page->meta,
            'config' => (array) $page->config,
            'content' => (array) $page->content,
            'created_at' => (string) $page->created_at,
            'updated_at' => (string) $page->updated_at,
        ] + $attr;

        $this->expectsDatabaseQueryCount(1);

        $response = $this->actingAs($this->user)->graphQL("{
            page(id: \"{$page->id}\") {
                id
                parent_id
                lang
                path
                name
                title
                domain
                to
                tag
                type
                theme
                meta
                config
                content
                status
                cache
                editor
                has
                created_at
                updated_at
                deleted_at
            }
        }");

        $pageData = $response->json('data.page');
        $pageData['meta'] = (array) json_decode($pageData['meta']);
        $pageData['config'] = (array) json_decode($pageData['config']);
        $pageData['content'] = (array) json_decode($pageData['content']);

        $this->assertEquals($expected, $pageData);
    }


    public function testPages()
    {
        $expected = [];
        $page = PageView::where('tag', 'root')->firstOrFail();

        // Prepare expected attributes
        $attr = collect($page->getAttributes())
            ->except(['tenant_id', 'latest_id', 'source', 'variant_id', 'hashes', 'stale', 'variant_deleted_at', NestedSet::LFT, NestedSet::RGT, NestedSet::DEPTH])
            ->all();

        $expected[] = [
            'id' => (string) $page->id,
            'meta' => (array) $page->meta,
            'config' => (array) $page->config,
            'content' => (array) $page->content,
            'created_at' => (string) $page->created_at,
            'updated_at' => (string) $page->updated_at,
        ] + $attr;

        $response = $this->actingAs($this->user)->graphQL('{
            pages(filter: {
                id: ["' . $page->id . '"]
                parent_id: null
                lang: "en"
                tag: "root"
                domain: "mydomain.tld"
                path: ""
                to: ""
                type: ""
                theme: ""
                cache: 5
                status: 1
                editor: "seeder"
            }, first: 10, page: 1, trashed: WITH, publish: PUBLISHED) {
                data {
                    id
                    parent_id
                    lang
                    path
                    name
                    title
                    domain
                    to
                    tag
                    type
                    theme
                    meta
                    config
                    content
                    status
                    cache
                    editor
                    created_at
                    updated_at
                    deleted_at
                }
                paginatorInfo {
                    currentPage
                    lastPage
                }
            }
        }');

        $pagesData = $response->json('data.pages.data');
        $this->assertCount(1, $pagesData);

        $pagesData[0]['meta'] = (array) json_decode($pagesData[0]['meta']);
        $pagesData[0]['config'] = (array) json_decode($pagesData[0]['config']);
        $pagesData[0]['content'] = (array) json_decode($pagesData[0]['content']);

        $this->assertEquals($expected, $pagesData);

        // Assert paginator info
        $paginator = $response->json('data.pages.paginatorInfo');
        $this->assertEquals(1, $paginator['currentPage']);
        $this->assertEquals(1, $paginator['lastPage']);
    }


    public function testPageRelationsRequireTheirViewPermissions()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => ['page:view']] );

        $response = $this->actingAs( $user )->graphQL( '{
            files: page(id: "' . $page->id . '") {
                files { id }
            }
            elements: page(id: "' . $page->id . '") {
                elements { id }
            }
            versionFiles: page(id: "' . $page->id . '") {
                latest { files { id } }
            }
            versionElements: page(id: "' . $page->id . '") {
                latest { elements { id } }
            }
        }' );

        $this->assertCount( 4, $response->json( 'errors' ) );
        $response->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testPageMutationPermissionsDiscloseResultsWithoutViewPermission()
    {
        $page = PageView::where( 'tag', 'root' )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => [
            'page:move', 'page:save', 'page:drop', 'page:keep', 'page:purge', 'page:publish',
            'element:publish', 'file:publish',
        ]] );

        foreach( [
            'movePage(id: "' . $page->id . '") { id }',
            'savePage(id: "' . $page->id . '", input: {}) { id }',
            'bulkPage(id: ["' . $page->id . '"], input: {}) { ids }',
            'dropPage(id: ["' . $page->id . '"]) { id }',
            'keepPage(id: ["' . $page->id . '"]) { id }',
            'pubPage(id: ["' . $page->id . '"]) { id }',
            'purgePage(id: ["' . $page->id . '"]) { id }',
        ] as $mutation ) {
            $this->actingAs( $user )->graphQL( 'mutation {' . $mutation . '}' )
                ->assertGraphQLErrorFree();
        }
    }


    public function testPagesDraft()
    {
        $page = PageView::where('tag', 'hidden')->firstOrFail();

        $this->expectsDatabaseQueryCount( 2 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            pages(publish: DRAFT) {
                data {
                    id
                }
                paginatorInfo {
                    currentPage
                    lastPage
                }
            }
        }' )->assertJson( [
            'data' => [
                'pages' => [
                    'data' => [[
                        'id' => (string) $page->id,
                    ]],
                    'paginatorInfo' => [
                        'currentPage' => 1,
                        'lastPage' => 1,
                    ]
                ],
            ]
        ] );
    }


    public function testPagesScheduled()
    {
        $page = PageView::where('tag', 'hidden')->firstOrFail();

        $this->expectsDatabaseQueryCount( 2 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            pages(publish: SCHEDULED) {
                data {
                    id
                }
                paginatorInfo {
                    currentPage
                    lastPage
                }
            }
        }' )->assertJson( [
            'data' => [
                'pages' => [
                    'data' => [[
                        'id' => (string) $page->id,
                    ]],
                    'paginatorInfo' => [
                        'currentPage' => 1,
                        'lastPage' => 1,
                    ]
                ],
            ]
        ] );
    }


    public function testPagesSort()
    {
        $pages = PageView::orderBy('id', 'desc')->take(2)->get();

        $response = $this->actingAs($this->user)->graphQL('{
            pages(sort: [{column: ID, order: DESC}], first: 2, page: 1) {
                data {
                    id
                }
            }
        }');

        $pagesData = $response->json('data.pages.data');
        $this->assertCount(2, $pagesData);
        $this->assertEquals((string) $pages[0]->id, $pagesData[0]['id']);
        $this->assertEquals((string) $pages[1]->id, $pagesData[1]['id']);
    }


    public function testPagesSortModified()
    {
        $first = PageView::orderBy( 'latest_id' )->take( 2 )->pluck( 'id' )->map( strval(...) )->all();
        $last = PageView::orderByDesc( 'latest_id' )->take( 2 )->pluck( 'id' )->map( strval(...) )->all();

        $this->expectsDatabaseQueryCount( 4 );

        $response = $this->actingAs( $this->user )->graphQL( '{
            first: pages(sort: [{column: LATEST_ID, order: ASC}], first: 2) {
                data {
                    id
                }
            }
            last: pages(sort: [{column: LATEST_ID, order: DESC}], first: 2) {
                data {
                    id
                }
            }
        }' );

        $this->assertSame( $first, array_column( $response->json( 'data.first.data' ), 'id' ) );
        $this->assertSame( $last, array_column( $response->json( 'data.last.data' ), 'id' ) );
    }


    public function testPagesPrefix()
    {
        $response = $this->actingAs($this->user)->graphQL('{
            pages(filter: {any: "/disabled/"}, first: 10, trashed: WITH) {
                data {
                    path
                }
            }
        }');

        $paths = array_column($response->json('data.pages.data'), 'path');
        sort($paths);

        $this->assertEquals(['disabled', 'disabled-child'], $paths);
    }


    public function testPagesPrefixLiteral()
    {
        $response = $this->actingAs($this->user)->graphQL('{
            pages(filter: {any: "/dis%"}, first: 10, trashed: WITH) {
                data {
                    path
                }
            }
        }');

        $this->assertEquals([], $response->json('data.pages.data'));
    }


    public function testPagesWithParentid()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();
        $pages = PageView::where('parent_id', $root->id)->defaultOrder()->get();
        $expected = [];

        foreach ($pages as $page) {
            $expected[] = [
                'id' => (string) $page->id,
                'parent_id' => (string) $page->parent_id,
                'created_at' => (string) $page->created_at,
                'updated_at' => (string) $page->updated_at,
            ] + collect($page->getAttributes())
                ->except(['tenant_id', 'latest_id', 'source', 'variant_id', 'hashes', 'stale', 'variant_deleted_at', NestedSet::LFT, NestedSet::RGT, NestedSet::DEPTH])
                ->all();
        }

        $this->expectsDatabaseQueryCount(2);

        $response = $this->actingAs($this->user)->graphQL('{
            pages(filter: {
                parent_id: "' . $root->id . '"
            }, first: 10, page: 1) {
                data {
                    id
                    parent_id
                    lang
                    path
                    name
                    title
                    domain
                    to
                    tag
                    type
                    theme
                    meta
                    config
                    content
                    status
                    cache
                    editor
                    created_at
                    updated_at
                    deleted_at
                }
                paginatorInfo {
                    currentPage
                    lastPage
                }
            }
        }');

        $pagesData = $response->json('data.pages.data');
        $this->assertCount(count($expected), $pagesData);

        foreach ($pagesData as $i => $actual) {
            // Assert scalar fields
            foreach (['id','parent_id','lang','path','name','title','domain','to','tag','type','theme','status','cache','editor','created_at','updated_at','deleted_at'] as $key) {
                $this->assertEquals($expected[$i][$key], $actual[$key]);
            }

            // Assert JSON-like fields decoded from response
            $this->assertEquals($pages[$i]->meta, json_decode($actual['meta']));
            $this->assertEquals($pages[$i]->config, json_decode($actual['config']));
            $this->assertEquals($pages[$i]->content, json_decode($actual['content']));
        }

        // Assert paginator info
        $paginator = $response->json('data.pages.paginatorInfo');
        $this->assertEquals(1, $paginator['currentPage']);
        $this->assertEquals(1, $paginator['lastPage']);
    }


    public function testPageParent()
    {
        $page = PageView::where('tag', 'article')->firstOrFail();
        \Aimeos\Cms\Utils::locales(); // tenant settings are loaded once per request

        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( "{
            page(id: \"{$page->id}\") {
                id
                parent {
                    id
                    tag
                }
            }
        }" )->assertJson( [
            'data' => [
                'page' => [
                    'id' => (string) $page->id,
                    'parent' => [
                        'id' => (string) $page->parent->id,
                        'tag' => 'blog',
                    ]
                ],
            ]
        ] );
    }


    public function testPageChildren()
    {
        $page = PageView::where('tag', 'blog')->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 3 );

        $this->actingAs( $this->user )->graphQL( "{
            page(id: \"{$page->id}\") {
                id
                children(first: 3) {
                    data {
                        path
                    }
                    paginatorInfo {
                        currentPage
                        lastPage
                    }
                }
            }
        }" )->assertJson( [
            'data' => [
                'page' => [
                    'id' => (string) $page->id,
                    'children' => [
                        'data' => [
                            ['path' => 'welcome-to-laravelcms'],
                        ],
                        'paginatorInfo' => [
                            'currentPage' => 1,
                            'lastPage' => 1,
                        ]
                    ]
                ],
            ]
        ] );
    }


    public function testPageAncestors()
    {
        $page = PageView::where('tag', 'article')->firstOrFail();
        \Aimeos\Cms\Utils::locales(); // tenant settings are loaded once per request

        $this->expectsDatabaseQueryCount( 2 );
        $response = $this->actingAs( $this->user )->graphQL( "{
            page(id: \"{$page->id}\") {
                id
                ancestors {
                    tag
                }
            }
        }" )->assertJson( [
            'data' => [
                'page' => [
                    'id' => (string) $page->id,
                    'ancestors' => [
                        ['tag' => 'root'],
                        ['tag' => 'blog'],
                    ]
                ],
            ]
        ] );
    }


    public function testPageVersions()
    {
        $page = PageView::where('tag', 'root')->firstOrFail();
        $element = $page->elements()->firstOrFail();

        $this->expectsDatabaseQueryCount(2);

        $response = $this->actingAs($this->user)->graphQL("{
            page(id: \"{$page->id}\") {
                id
                versions {
                    lang
                    data
                    aux
                    editor
                }
            }
        }");

        $pageData = $response->json('data.page');

        $this->assertEquals((string)$page->id, $pageData['id']);

        $this->assertCount(1, $pageData['versions']);
        $version = $pageData['versions'][0];

        $this->assertEquals($page->lang, $version['lang']);
        $this->assertEquals('seeder', $version['editor']);

        // Decode JSON fields to arrays
        $expectedData = [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Home | Laravel CMS',
            'path' => '',
            'to' => '',
            'tag' => 'root',
            'domain' => 'mydomain.tld',
            'theme' => '',
            'type' => '',
            'status' => 1,
            'cache' => 5,
            'editor' => 'seeder',
            'scheduled' => 0,
        ];
        $this->assertEquals($expectedData, json_decode($version['data'], true));

        $expectedAux = [
            'meta' => ['social-media' => [
                'type' => 'social-media',
                'data' => ['title' => 'Laravel CMS is outstanding'],
                'files' => [],
            ]],
            'config' => ['styles' => [
                'type' => 'styles',
                'data' => ['text' => 'body {}'],
                'files' => [],
            ]],
            'content' => [
                ['type' => 'heading', 'data' => ['title' => 'Welcome to Laravel CMS']],
                ['type' => 'reference', 'refid' => $element->id, 'group' => 'footer'],
            ],
        ];
        $this->assertEquals($expectedAux, json_decode($version['aux'], true));
    }


    public function testPageSimple()
    {
        $page = PageView::where('tag', 'disabled')->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 6 );
        $response = $this->actingAs( $this->user )->graphQL( "{
            page(id: \"{$page->id}\") {
                id
                ancestors {
                    id
                }
                children(first: 2) {
                    data {
                        id
                    }
                }
                elements {
                    id
                }
                versions {
                    id
                }
            }
        }" )->assertJson( [
            'data' => [
                'page' => [
                    'id' => (string) $page->id,
                    'ancestors' => [],
                    'children' => [],
                    'elements' => [],
                    'versions' => [],
                ],
            ]
        ] );
    }


    public function testPageElements()
    {
        $page = PageView::where('tag', 'root')->firstOrFail();

        $this->expectsDatabaseQueryCount(2);

        $response = $this->actingAs($this->user)->graphQL("{
            page(id: \"{$page->id}\") {
                id
                elements {
                    lang
                    name
                    data
                }
            }
        }");

        $pageData = $response->json('data.page');

        $this->assertEquals((string)$page->id, $pageData['id']);

        $this->assertCount(1, $pageData['elements']);
        $element = $pageData['elements'][0];

        $this->assertEquals('en', $element['lang']);
        $this->assertEquals('Shared footer', $element['name']);

        // Decode JSON field to array
        $expectedData = [
            'type' => 'footer',
            'data' => [
                'text' => 'Powered by Laravel CMS',
            ],
        ];
        $this->assertEquals($expectedData, json_decode($element['data'], true));
    }


    public function testAddPage()
    {
        $this->expectsDatabaseQueryCount( 7 + $this->locks() );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                addPage(input: {
                    lang: "en"
                    path: "test"
                    name: "test"
                    domain: "test.com"
                    title: "Test page"
                    to: "/to/page"
                    tag: "test"
                    meta: "{\"canonical\":{\"type\":\"canonical\",\"data\":{\"url\":\"to\/page\"},\"files\":[]}}"
                    config: "{\"styles\":{\"type\":\"styles\",\"data\":{\"text\":\"body {}\"},\"files\":[]}}"
                    content: "[{\"type\":\"heading\",\"text\":\"Welcome to Laravel CMS\"}]"
                    status: 0
                    cache: 0
                }) {
                    id
                    parent_id
                    lang
                    path
                    domain
                    name
                    title
                    to
                    tag
                    type
                    theme
                    meta
                    config
                    content
                    status
                    cache
                    editor
                    created_at
                    updated_at
                    deleted_at
                    elements {
                        lang
                        data
                        name
                    }
                }
            }
        ' );

        $page = PageView::where('tag', 'test')->where('lang', 'en')->firstOrFail();

        $attr = collect($page->getAttributes())
            ->except(['tenant_id', 'latest_id', 'source', 'variant_id', 'hashes', 'stale', 'variant_deleted_at', NestedSet::LFT, NestedSet::RGT, NestedSet::DEPTH])
            ->all();

        $expected = [
            'id' => $page->id,
            'parent_id' => null,
            'status' => 0,
            'cache' => 0,
            'created_at' => (string) $page->created_at,
            'updated_at' => (string) $page->updated_at,
        ] + $attr;

        $response->assertJson( [
            'data' => [
                'addPage' => $expected,
            ]
        ] );
    }


    public function testAddPageChild()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();

        $this->expectsDatabaseQueryCount( 8 + $this->locks() );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                addPage(input: {
                    lang: "en"
                    path: "test"
                    name: "test"
                    domain: "test.com"
                    title: "Test page"
                    to: "/to/page"
                    tag: "test"
                    meta: "{}"
                    config: "{}"
                    content: "[]"
                    status: 0
                    cache: 0
                }, parent: "' . $root->id . '") {
                    id
                    parent_id
                }
            }
        ' );

        $page = PageView::where('tag', 'test')->firstOrFail();

        $response->assertJson( [
            'data' => [
                'addPage' => ['id' => $page->id, 'parent_id' => $root->id],
            ]
        ] );
    }


    public function testAddPageChildRef()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();
        $ref = PageView::where('tag', 'blog')->firstOrFail();

        $this->expectsDatabaseQueryCount( 9 + $this->locks() );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                addPage(input: {
                    lang: "en"
                    path: "test"
                    name: "test"
                    domain: ""
                    title: "Test page"
                    to: "/to/page"
                    tag: "test"
                    meta: "{}"
                    config: "{}"
                    content: "[]"
                    status: 0
                    cache: 0
                }, parent: "' . $root->id . '", ref: "' . $ref->id .'") {
                    id
                    parent_id
                }
            }
        ' );

        $page = PageView::where('tag', 'test')->firstOrFail();

        $response->assertJson( [
            'data' => [
                'addPage' => ['id' => $page->id, 'parent_id' => $root->id],
            ]
        ] );
        $this->assertEquals( 2, $page->{NestedSet::LFT} );
        $this->assertEquals( 3, $page->{NestedSet::RGT} );
    }


    public function testMovePage()
    {
        $blog = PageView::where('tag', 'blog')->firstOrFail();

        $this->expectsDatabaseQueryCount( 6 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                movePage(id: "' . $blog->id . '") {
                    id
                    parent_id
                    editor
                }
            }
        ' );

        $page = PageView::where('tag', 'blog')->firstOrFail();

        $response->assertJson( [
            'data' => [
                'movePage' => [
                    'id' => (string) $page->id,
                    'parent_id' => null,
                    'editor' => 'editor@testbench',
                ],
            ]
        ] );
    }


    public function testMovePageParent()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();
        $article = PageView::where('tag', 'article')->firstOrFail();

        $this->expectsDatabaseQueryCount( 6 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                movePage(id: "' . $article->id . '", parent: "' . $root->id . '") {
                    id
                    parent_id
                }
            }
        ' );

        $page = PageView::where('tag', 'article')->firstOrFail();

        $response->assertJson( [
            'data' => [
                'movePage' => [
                    'id' => (string) $page->id,
                    'parent_id' => $root->id
                ],
            ]
        ] );
    }


    public function testMovePageParentRef()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();
        $blog = PageView::where('tag', 'blog')->firstOrFail();
        $article = PageView::where('tag', 'article')->firstOrFail();

        $this->expectsDatabaseQueryCount( 7 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                movePage(id: "' . $article->id . '", parent: "' . $root->id . '", ref: "' . $blog->id . '") {
                    id
                    parent_id
                }
            }
        ' );

        $page = PageView::where('tag', 'article')->firstOrFail();

        $response->assertJson( [
            'data' => [
                'movePage' => [
                    'id' => (string) $page->id,
                    'parent_id' => $root->id
                ],
            ]
        ] );
        $this->assertEquals( 2, $page->{NestedSet::LFT} );
        $this->assertEquals( 3, $page->{NestedSet::RGT} );
    }


    public function testSavePage()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 11 );

        $response = $this->actingAs($this->user)->graphQL('
            mutation {
                savePage(id: "' . $root->id . '", input: {
                    lang: "de"
                    path: "test"
                    domain: "test.com"
                    name: "test"
                    title: "Test page"
                    to: "/to/page"
                    tag: "test"
                    meta: "{\"canonical\":{\"type\":\"canonical\",\"data\":{\"url\":\"to\/page\"},\"files\":[]}}"
                    config: "{\"styles\":{\"type\":\"styles\",\"data\":{\"text\":\"body {}\"},\"files\":[]}}"
                    content: "[{\"type\":\"heading\",\"data\":{\"title\":\"Welcome to Laravel CMS\"}}]"
                    status: 0
                    cache: 5
                }) {
                    id
                    parent_id
                    lang
                    path
                    domain
                    name
                    title
                    to
                    tag
                    type
                    theme
                    meta
                    config
                    content
                    status
                    cache
                    editor
                    elements {
                        lang
                        data
                        name
                    }
                    created_at
                    updated_at
                    deleted_at
                    latest {
                        lang
                        data
                        aux
                        published
                        publish_at
                        editor
                    }
                    versions {
                        lang
                        data
                        aux
                        published
                        publish_at
                        editor
                    }
                }
            }
        ');

        $savePage = $response->json('data.savePage');

        // Assert basic fields
        $this->assertEquals((string)$root->id, $savePage['id']);
        $this->assertEquals(null, $savePage['parent_id']);
        $this->assertEquals('en', $savePage['lang']);
        $this->assertEquals('Home', $savePage['name']);
        $this->assertEquals('Home | Laravel CMS', $savePage['title']);

        // Assert JSON fields as arrays (order-independent)
        $expectedLatestData = [
            'name' => 'test',
            'title' => 'Test page',
            'path' => 'test',
            'to' => '/to/page',
            'tag' => 'test',
            'domain' => 'test.com',
            'theme' => '',
            'type' => '',
            'status' => 0,
            'cache' => 5,
            'editor' => 'seeder',
            'lang' => 'de',
            'scheduled' => 0,
        ];
        $this->assertEquals($expectedLatestData, json_decode($savePage['latest']['data'] ?? null, true));

        $expectedLatestAux = [
            'meta' => ['canonical' => [
                'type' => 'canonical',
                'data' => ['url' => 'to/page'],
                'files' => [],
            ]],
            'config' => ['styles' => [
                'type' => 'styles',
                'data' => ['text' => 'body {}'],
                'files' => [],
            ]],
            'content' => [['type' => 'heading', 'data' => ['title' => 'Welcome to Laravel CMS'], 'group' => 'main']],
        ];
        $latestAux = json_decode($savePage['latest']['aux'] ?? null, true);

        // content elements without ID get a generated one
        $this->assertNotEmpty($latestAux['content'][0]['id'] ?? null);
        unset($latestAux['content'][0]['id']);
        $this->assertEquals($expectedLatestAux, $latestAux);
    }


    public function testBulkPage()
    {
        $pages = PageView::whereNull( 'parent_id' )->take( 2 )->get();
        $ids = $pages->map( fn( $page ) => '"' . $page->id . '"' )->implode( ', ' );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkPage(id: [' . $ids . '], input: { status: 0, cache: 15 }) {
                    ids
                    latest
                    data
                    failed
                }
            }
        ' );

        $response->assertJsonCount( $pages->count(), 'data.bulkPage.ids' );

        // data and latest are JSON scalar strings
        $applied = json_decode( $response->json( 'data.bulkPage.data' ), true );
        $latest = json_decode( $response->json( 'data.bulkPage.latest' ), true );

        $this->assertEquals( 15, $applied['cache'] );
        $this->assertSame( 0, $response->json( 'data.bulkPage.failed' ) );

        foreach( $pages as $page )
        {
            $fresh = PageView::findOrFail( $page->id );
            $data = (array) $fresh->latest->data;

            $this->assertEquals( 0, $data['status'] );
            $this->assertEquals( 15, $data['cache'] );
            $this->assertFalse( (bool) $fresh->latest->published );
            $this->assertEquals( $fresh->latest_id, $latest[$page->id] );
        }
    }


    public function testBulkPageDescendants()
    {
        $root = PageView::where( 'tag', 'root' )->firstOrFail();
        $expected = PageView::withTrashed()
            ->whereBetween( NestedSet::LFT, [$root->getLft(), $root->getRgt()] )
            ->count();

        $this->assertGreaterThan( 1, $expected );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkPage(id: ["' . $root->id . '"], input: { cache: 30 }, descendants: true) {
                    ids
                }
            }
        ' );

        $response->assertJsonCount( $expected, 'data.bulkPage.ids' );

        foreach( $root->children as $child )
        {
            $data = (array) PageView::findOrFail( $child->id )->latest->data;
            $this->assertEquals( 30, $data['cache'] );
        }
    }


    public function testBulkPageDenied()
    {
        $this->user->cmsperms = [];
        $root = PageView::where( 'tag', 'root' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkPage(id: ["' . $root->id . '"], input: { cache: 30 }) {
                    ids
                }
            }
        ' );

        $response->assertJsonPath( 'data.bulkPage', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testSavePageUnknownMetaType()
    {
        $this->user->cmsperms = ['page:save', 'page:view'];
        $root = PageView::where( 'tag', 'root' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                savePage(id: "' . $root->id . '", input: {
                    meta: "{\\"html\\":{\\"type\\":\\"html\\",\\"data\\":{\\"text\\":\\"<script src=\\\\\\"/x.txt\\\\\\"></script>\\"},\\"files\\":[]}}"
                }) {
                    id
                }
            }
        ' );

        $response->assertJsonPath( 'data.savePage', null );
        $this->assertStringContainsString( 'Unknown meta type "html"', $response->json( 'errors.0.message' ) );
        $this->assertStringNotContainsString( '<script', json_encode( PageView::findOrFail( $root->id )->latest?->aux ) );
    }


    public function testDropPage()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 5 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                dropPage(id: ["' . $root->id . '"]) {
                    id
                    content
                    editor
                    meta
                    deleted_at
                }
            }
        ' );

        $page = PageView::withTrashed()->findOrFail( $root->id );

        $response->assertJson( [
            'data' => [
                'dropPage' => [[
                    'id' => (string) $root->id,
                    'content' => json_encode( $root->content ),
                    'editor' => 'editor@testbench',
                    'meta' => json_encode( $root->meta ),
                    'deleted_at' => (string) $page->deleted_at,
                ]],
            ]
        ] );

        foreach( $page->children as $child ) {
            $this->assertNotNull( $child->deleted_at );
        }
    }


    public function testKeepPage()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();
        $root->page->delete();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 5 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                keepPage(id: ["' . $root->id . '"]) {
                    id
                    editor
                    deleted_at
                }
            }
        ' );

        $page = PageView::findOrFail( $root->id );

        $response->assertJson( [
            'data' => [
                'keepPage' => [[
                    'id' => (string) $root->id,
                    'editor' => 'editor@testbench',
                    'deleted_at' => null,
                ]],
            ]
        ] );

        foreach( $page->children as $child ) {
            $this->assertNull( $child->deleted_at );
        }
    }


    public function testPubPage()
    {
        $page = PageView::where('tag', 'root')->firstOrFail();
        $page->latest()->update( ['published' => false] );
        $page->variant->forceFill( ['updated_at' => '2000-01-01 00:00:00'] )->save();

        $this->expectsDatabaseQueryCount( 10 );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubPage(id: ["' . $page->id . '"]) {
                    id
                }
            }
        ' );

        $page = PageView::findOrFail( $page->id );

        $response->assertJson( [
            'data' => [
                'pubPage' => [[
                    'id' => (string) $page->id
                ]],
            ]
        ] );
        $this->assertSame( '2000-01-01 00:00:00', (string) $page->updated_at );
    }


    public function testPubPageAt()
    {
        $page = PageView::where('tag', 'root')->firstOrFail();
        $page->latest()->update( ['published' => false] );

        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubPage(id: ["' . $page->id . '"], at: "2099-01-01 00:00:00") {
                    id
                }
            }
        ' );

        $page = PageView::findOrFail( $page->id );

        $response->assertJson( [
            'data' => [
                'pubPage' => [[
                    'id' => (string) $page->id
                ]],
            ]
        ] );
    }


    public function testPubPageAtWithTime()
    {
        $page = PageView::where('tag', 'root')->firstOrFail();
        $page->latest()->update( ['published' => false] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubPage(id: ["' . $page->id . '"], at: "2099-06-15 14:30:00") {
                    id
                }
            }
        ' );

        $response->assertJson( [
            'data' => [
                'pubPage' => [[
                    'id' => (string) $page->id
                ]],
            ]
        ] );

        $page = PageView::with( 'latest' )->findOrFail( $page->id );
        $this->assertStringContainsString( '14:30:00', $page->latest->publish_at );
    }


    public function testPurgePage()
    {
        $root = PageView::where('tag', 'root')->firstOrFail();

        $this->expectsDatabaseQueryCount( 6 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                purgePage(id: ["' . $root->id . '"]) {
                    id
                }
            }
        ' );

        $this->assertNull( PageView::where('tag', 'root')->first() );
    }


    /**
     * Returns the number of queries locking the new page before its variant IDs are updated.
     *
     * @return int Number of queries, SQLite doesn't need locks because it has only one writer at a time
     */
    private function locks() : int
    {
        return DB::connection()->getDriverName() === 'sqlite' ? 0 : 1;
    }
}
