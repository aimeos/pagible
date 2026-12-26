<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestSeeder;
use Aimeos\Cms\Facades\Elements;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Illuminate\Support\Facades\DB;


class GraphqlElementTest extends GraphqlTestAbstract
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


    public function testVersionFilesBatched()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $add = fn( string $name ) => Elements::add( [
            'lang' => 'en', 'type' => 'image', 'name' => $name,
            'data' => ['file' => ['id' => $file->id, 'type' => 'file']],
        ], $this->user );

        $count = function( int $size ) use ( $file ) {
            $db = DB::connection( config( 'cms.db', 'sqlite' ) );
            $db->flushQueryLog();
            $db->enableQueryLog();

            $response = $this->actingAs( $this->user )->graphQL( '{
                elements(filter: {type: "image"}, first: 10) { data { latest { files { id } } } }
            }' );
            $queries = count( $db->getQueryLog() );
            $db->disableQueryLog();

            $items = $response->assertGraphQLErrorFree()->json( 'data.elements.data' );
            $this->assertSame( array_fill( 0, $size, ['latest' => ['files' => [['id' => $file->id]]]] ), $items );

            return $queries;
        };

        $add( 'First' );
        $queries = $count( 1 );

        array_map( $add, ['Second', 'Third', 'Fourth'] );
        $this->assertSame( $queries, $count( 4 ) );
    }


    public function testElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $expected = [
            'id' => $element->id,
            'data' => $element->data,
            'bypages' => $element->bypages->sortBy( 'id' )->map( fn( $item ) => ['id' => $item->id] )->values()->all(),
            'byversions' => $element->byversions->sortBy( 'id' )->map( fn( $item ) => ['id' => $item->id] )->values()->all(),
            'versions' => $element->versions->map( fn( $item ) => ['published' => $item->published] )->all(),
            'created_at' => (string) $element->created_at,
            'updated_at' => (string) $element->updated_at,
        ] + collect($element->getAttributes())->except(['tenant_id', 'latest_id'])->all();

        $this->expectsDatabaseQueryCount(4);

        $response = $this->actingAs($this->user)->graphQL('{
            element(id: "' . $element->id . '") {
                id
                lang
                type
                name
                data
                editor
                created_at
                updated_at
                deleted_at
                bypages {
                    id
                }
                byversions {
                    id
                }
                versions {
                    published
                }
            }
        }');

        $elementData = $response->json('data.element');
        $elementData['data'] = json_decode( $elementData['data'] );
        $elementData['bypages'] = collect( $elementData['bypages'] )->sortBy( 'id' )->values()->all();
        $elementData['byversions'] = collect( $elementData['byversions'] )->sortBy( 'id' )->values()->all();

        $this->assertEquals($expected, $elementData);
    }


    public function testElements()
    {
        $element = Element::where('type', 'footer')->first();

        $expected = [
            'id' => $element->id,
            'data' => $element->data,
            'created_at' => (string) $element->created_at,
            'updated_at' => (string) $element->updated_at,
        ] + collect($element->getAttributes())->except(['tenant_id', 'latest_id'])->all();

        $this->expectsDatabaseQueryCount(2);

        $response = $this->actingAs($this->user)->graphQL('{
            elements(filter: {
                id: ["' . $element->id . '"]
                lang: "en"
                type: "footer"
                editor: "seeder"
            }, sort: [{column: TYPE, order: ASC}], first: 10, trashed: WITH, publish: DRAFT) {
                data {
                    id
                    lang
                    type
                    name
                    data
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

        $elementsData = $response->json('data.elements.data');
        $elementsData[0]['data'] = json_decode( $elementsData[0]['data'] );

        // Assert elements
        $this->assertCount(1, $elementsData);
        $this->assertEquals($expected, $elementsData[0]);

        // Assert paginator info
        $paginator = $response->json('data.elements.paginatorInfo');
        $this->assertEquals(1, $paginator['currentPage']);
        $this->assertEquals(1, $paginator['lastPage']);
    }


    public function testElementsSortModified()
    {
        $first = Element::orderBy( 'latest_id' )->take( 2 )->pluck( 'id' )->map( strval(...) )->all();
        $last = Element::orderByDesc( 'latest_id' )->take( 2 )->pluck( 'id' )->map( strval(...) )->all();

        $this->expectsDatabaseQueryCount( 4 );

        $response = $this->actingAs( $this->user )->graphQL( '{
            first: elements(sort: [{column: LATEST_ID, order: ASC}], first: 2) {
                data {
                    id
                }
            }
            last: elements(sort: [{column: LATEST_ID, order: DESC}], first: 2) {
                data {
                    id
                }
            }
        }' );

        $this->assertSame( $first, array_column( $response->json( 'data.first.data' ), 'id' ) );
        $this->assertSame( $last, array_column( $response->json( 'data.last.data' ), 'id' ) );
    }


    public function testElementRelationsRequireTheirViewPermissions()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => ['element:view']] );

        $response = $this->actingAs( $user )->graphQL( '{
            pages: element(id: "' . $element->id . '") {
                bypages { id }
            }
            versions: element(id: "' . $element->id . '") {
                byversions { id }
            }
            files: element(id: "' . $element->id . '") {
                files { id }
            }
        }' );

        $this->assertCount( 3, $response->json( 'errors' ) );
        $response->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testElementMutationPermissionsDiscloseResultsWithoutViewPermission()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => [
            'element:save', 'element:drop', 'element:keep', 'element:purge', 'element:publish', 'file:publish',
        ]] );

        foreach( [
            'saveElement(id: "' . $element->id . '", input: {}) { id }',
            'bulkElement(id: ["' . $element->id . '"], input: {}) { ids }',
            'dropElement(id: ["' . $element->id . '"]) { id }',
            'keepElement(id: ["' . $element->id . '"]) { id }',
            'pubElement(id: ["' . $element->id . '"]) { id }',
            'purgeElement(id: ["' . $element->id . '"]) { id }',
        ] as $mutation ) {
            $this->actingAs( $user )->graphQL( 'mutation {' . $mutation . '}' )
                ->assertGraphQLErrorFree();
        }
    }


    public function testElementsPublished()
    {
        $this->expectsDatabaseQueryCount( 1 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            elements(publish: PUBLISHED) {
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
                'elements' => [
                    'data' => [],
                    'paginatorInfo' => [
                        'currentPage' => 1,
                        'lastPage' => 1,
                    ]
                ],
            ]
        ] );
    }


    public function testElementsScheduled()
    {
        $element = Element::where( 'type', 'footer' )->get()->first();

        $this->expectsDatabaseQueryCount( 2 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            elements(publish: SCHEDULED) {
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
                'elements' => [
                    'data' => [[
                        'id' => (string) $element->id,
                    ]],
                    'paginatorInfo' => [
                        'currentPage' => 1,
                        'lastPage' => 1,
                    ]
                ],
            ]
        ] );
    }


    public function testElementVersions()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $this->expectsDatabaseQueryCount(3);

        $response = $this->actingAs($this->user)->graphQL('{
            element(id: "' . $element->id . '") {
                id
                type
                versions {
                    lang
                    data
                    files {
                        path
                    }
                    editor
                }
            }
        }');

        $elementData = $response->json('data.element');

        // Assert scalar fields
        $this->assertEquals($element->id, $elementData['id']);
        $this->assertEquals($element->type, $elementData['type']);

        // Assert versions
        $this->assertCount(1, $elementData['versions']);
        $version = $elementData['versions'][0];

        $this->assertEquals($element->lang, $version['lang']);
        $this->assertEquals('seeder', $version['editor']);
        $this->assertEquals([], $version['files']);
    }


    public function testAddElement()
    {
        $this->expectsDatabaseQueryCount( 5 );

        $response = $this->actingAs($this->user)->graphQL('
            mutation {
                addElement(input: {
                    type: "heading"
                    lang: "en"
                    data: "{\\"key\\":\\"value\\"}"
                }) {
                    id
                    type
                    lang
                    data
                    editor
                    created_at
                    updated_at
                    bypages {
                        id
                    }
                    latest {
                        data
                    }
                }
            }
        ');

        $result = $response->json('data.addElement');
        $element = Element::findOrFail( $result['id'] );

        $response->assertJson( [
            'data' => [
                'addElement' => [
                    'id' => $element->id,
                    'type' => 'heading',
                    'lang' => 'en',
                    'data' => json_encode( $element->data ),
                    'editor' => 'editor@testbench',
                    'created_at' => (string) $element->created_at,
                    'updated_at' => (string) $element->updated_at,
                    'bypages' => [],
                ]
            ]
        ] );

        $this->assertEquals( [
            'data' => ['key' => 'value'],
            'lang' => 'en',
            'name' => '',
            'type' => 'heading',
            'scheduled' => 0,
        ], json_decode( $result['latest']['data'], true ) );
    }


    public function testSaveElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 7 );

        $response = $this->actingAs($this->user)->graphQL('
            mutation {
                saveElement(id: "' . $element->id . '", input: {
                    type: "heading"
                    lang: "de"
                    data: "{\\"key\\":\\"value\\"}"
                }) {
                    id
                    type
                    lang
                    data
                    editor
                    latest {
                        lang
                        data
                        published
                        publish_at
                        editor
                    }
                }
            }
        ');

        $element = Element::findOrFail($element->id);
        $saveElement = $response->json('data.saveElement');

        // Assert scalar fields
        $this->assertEquals($element->id, $saveElement['id']);
        $this->assertEquals('footer', $saveElement['type']);
        $this->assertEquals('en', $saveElement['lang']);
        $this->assertEquals('seeder', $saveElement['editor']);
        $this->assertEquals(['type' => 'footer', 'data' => ['text' => 'Powered by Laravel CMS']], json_decode($saveElement['data'], true));

        // Decode latest->data JSON for order-independent comparison (merged with existing)
        $latestData = json_decode($saveElement['latest']['data'] ?? null, true);
        $this->assertNull($saveElement['latest']['publish_at'] ?? null);
        $this->assertEquals('de', $saveElement['latest']['lang'] ?? null);
        $this->assertEquals(false, $saveElement['latest']['published'] ?? null);
        $this->assertEquals('editor@testbench', $saveElement['latest']['editor'] ?? null);
        $this->assertEquals('heading', $latestData['type']);
        $this->assertEquals('de', $latestData['lang']);
        $this->assertEquals(['key' => 'value'], $latestData['data']);
        $this->assertArrayHasKey('name', $latestData);
    }


    public function testBulkElement()
    {
        $elements = Element::get();
        $ids = $elements->map( fn( $element ) => '"' . $element->id . '"' )->implode( ', ' );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkElement(id: [' . $ids . '], input: { lang: "de" }) {
                    ids
                    latest
                    data
                    failed
                }
            }
        ' );

        $response->assertJsonCount( $elements->count(), 'data.bulkElement.ids' );

        // data and latest are JSON scalar strings
        $data = json_decode( $response->json( 'data.bulkElement.data' ), true );
        $latest = json_decode( $response->json( 'data.bulkElement.latest' ), true );

        $this->assertEquals( 'de', $data['lang'] );
        $this->assertFalse( $data['published'] );
        $this->assertSame( 0, $response->json( 'data.bulkElement.failed' ) );

        foreach( $elements as $element )
        {
            $fresh = Element::findOrFail( $element->id );
            $this->assertEquals( 'de', $fresh->latest->lang );
            $this->assertFalse( (bool) $fresh->latest->published );
            $this->assertEquals( $fresh->latest_id, $latest[$element->id] );
        }
    }


    public function testBulkElementRejectsTooManyIds()
    {
        $element = Element::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation BulkElement($ids: [ID!]!) {
                bulkElement(id: $ids, input: { lang: "de" }) {
                    ids
                }
            }
        ', ['ids' => array_fill( 0, 1001, $element->id )] );

        $response->assertJsonPath( 'data.bulkElement', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testBulkElementRejectsData()
    {
        $element = Element::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkElement(id: ["' . $element->id . '"], input: { data: {} }) {
                    ids
                }
            }
        ' );

        $response->assertJsonPath( 'data.bulkElement', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testBulkElementDenied()
    {
        $this->user->cmsperms = [];
        $element = Element::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkElement(id: ["' . $element->id . '"], input: { lang: "de" }) {
                    ids
                }
            }
        ' );

        $response->assertJsonPath( 'data.bulkElement', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testAddElementBadType()
    {
        $response = $this->actingAs($this->user)->graphQL('
            mutation {
                addElement(input: {
                    type: "nonexistent"
                    lang: "en"
                    data: "{\\"key\\":\\"value\\"}"
                }) {
                    id
                }
            }
        ');

        $response->assertGraphQLErrorMessage( 'Unknown element type "nonexistent"' );
    }


    public function testSaveElementBadType()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $response = $this->actingAs($this->user)->graphQL('
            mutation {
                saveElement(id: "' . $element->id . '", input: {
                    type: "nonexistent"
                    lang: "en"
                    data: "{\\"key\\":\\"value\\"}"
                }) {
                    id
                }
            }
        ');

        $response->assertGraphQLErrorMessage( 'Unknown element type "nonexistent"' );
    }


    public function testDropElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 5 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                dropElement(id: ["' . $element->id . '"]) {
                    id
                    deleted_at
                }
            }
        ' );

        $element = Element::withTrashed()->find( $element->id );

        $response->assertJson( [
            'data' => [
                'dropElement' => [[
                    'id' => $element->id,
                    'deleted_at' => (string) $element->deleted_at,
                ]],
            ]
        ] );
    }


    public function testKeepElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $element->delete();

        $this->expectsDatabaseQueryCount( 5 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                keepElement(id: ["' . $element->id . '"]) {
                    id
                    deleted_at
                }
            }
        ' );

        $element = Element::find( $element->id );

        $response->assertJson( [
            'data' => [
                'keepElement' => [[
                    'id' => $element->id,
                    'deleted_at' => null,
                ]],
            ]
        ] );
    }


    public function testPubElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 6 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubElement(id: ["' . $element->id . '"]) {
                    id
                }
            }
        ' );

        $element = Element::findOrFail( $element->id );

        $response->assertJson( [
            'data' => [
                'pubElement' => [[
                    'id' => (string) $element->id
                ]],
            ]
        ] );
    }


    public function testPubElementOverride()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();
        $published = [];

        // resources bound by the application are used by the GraphQL mutations too
        $this->app->singleton( \Aimeos\Cms\Resource\Elements::class, function() use ( &$published ) {
            return new class( $published ) extends \Aimeos\Cms\Resource\Elements {
                public function __construct( private array &$published ) {}

                public function publishMany( array $ids, ?\Illuminate\Contracts\Auth\Authenticatable $user = null, ?string $at = null ) : \Illuminate\Support\Collection
                {
                    $this->published = $ids;
                    return parent::publishMany( $ids, $user, $at );
                }
            };
        } );

        $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubElement(id: ["' . $element->id . '"]) {
                    id
                }
            }
        ' )->assertJson( ['data' => ['pubElement' => [['id' => (string) $element->id]]]] );

        $this->assertSame( [(string) $element->id], $published );
    }


    public function testPubElementAt()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubElement(id: ["' . $element->id . '"], at: "2099-01-01 00:00:00") {
                    id
                }
            }
        ' );

        $element = Element::findOrFail( $element->id );

        $response->assertJson( [
            'data' => [
                'pubElement' => [[
                    'id' => (string) $element->id
                ]],
            ]
        ] );
    }


    public function testPubElementAtWithTime()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubElement(id: ["' . $element->id . '"], at: "2099-06-15 14:30:00") {
                    id
                }
            }
        ' );

        $response->assertJson( [
            'data' => [
                'pubElement' => [[
                    'id' => (string) $element->id
                ]],
            ]
        ] );

        $element = Element::with( 'latest' )->findOrFail( $element->id );
        $this->assertStringContainsString( '14:30:00', $element->latest->publish_at );
    }


    public function testPurgeElement()
    {
        $element = Element::where( 'type', 'footer' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 5 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                purgeElement(id: "' . $element->id . '") {
                    id
                }
            }
        ' );

        $this->assertNull( Element::where('id', $element->id)->first() );
    }
}
