<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestSeeder;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Facades\Files;
use PHPUnit\Framework\Attributes\Group;


class GraphqlFileTest extends GraphqlTestAbstract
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


    public function testFile()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $expected = [
            'id' => $file->id,
            'previews' => (array) $file->previews,
            'description' => (array) $file->description,
            'transcription' => (array) $file->transcription,
            'byelements' => $file->byelements->sortBy( 'id' )->map( fn( $item ) => ['id' => $item->id] )->values()->all(),
            'bypages' => $file->bypages->sortBy( 'id' )->map( fn( $item ) => ['id' => $item->id, 'lang' => $item->lang] )->values()->all(),
            'byversions' => $file->byversions->map( fn( $item ) => ['published' => $item->published] )->all(),
            'versions' => $file->versions->map( fn( $item ) => ['published' => $item->published] )->all(),
            'created_at' => (string) $file->created_at,
            'updated_at' => (string) $file->updated_at,
        ] + collect($file->getAttributes())->except(['tenant_id', 'latest_id', 'kbytes'])->all();

        $this->expectsDatabaseQueryCount(5);

        $response = $this->actingAs($this->user)->graphQL("{
            file(id: \"{$file->id}\") {
                disk
                id
                lang
                mime
                name
                tag
                path
                previews
                description
                transcription
                meta
                editor
                created_at
                updated_at
                deleted_at
                byelements {
                    id
                }
                bypages {
                    id
                    lang
                }
                byversions {
                    published
                }
                versions {
                    published
                }
            }
        }");

        $fileData = $response->json('data.file');
        $fileData['previews'] = json_decode( $fileData['previews'], true );
        $fileData['description'] = json_decode( $fileData['description'], true );
        $fileData['transcription'] = json_decode( $fileData['transcription'], true );
        $fileData['byelements'] = collect( $fileData['byelements'] )->sortBy( 'id' )->values()->all();
        $fileData['bypages'] = collect( $fileData['bypages'] )->sortBy( 'id' )->values()->all();

        $this->assertEquals($expected, $fileData);
    }


    public function testFiles()
    {
        $expected = File::orderBy( 'mime' )->get()->map( function( $file ) {
            return [
                'id' => $file->id,
                'previews' => (array) $file->previews,
                'description' => (array) $file->description,
                'transcription' => (array) $file->transcription,
                'byversions_count' => $file->byversions()->count(),
                'created_at' => (string) $file->created_at,
                'updated_at' => (string) $file->updated_at,
            ] + collect($file->getAttributes())->except(['tenant_id', 'latest_id', 'kbytes'])->all();
        } )->all();

        $this->expectsDatabaseQueryCount(3);

        $response = $this->actingAs($this->user)->graphQL('{
            files(filter: {
            }, sort: [{column: MIME, order: ASC}], first: 10, trashed: WITH) {
                data {
                    disk
                    id
                    lang
                    mime
                    name
                    tag
                    path
                    previews
                    description
                    transcription
                    meta
                    editor
                    created_at
                    updated_at
                    deleted_at
                    byversions_count
                }
                paginatorInfo {
                    currentPage
                    lastPage
                }
            }
        }');

        $filesData = $response->json('data.files.data');
        $this->assertCount(2, $filesData);

        $filesData[0]['previews'] = json_decode( $filesData[0]['previews'], true );
        $filesData[0]['description'] = json_decode( $filesData[0]['description'], true );
        $filesData[0]['transcription'] = json_decode( $filesData[0]['transcription'], true );
        $filesData[1]['previews'] = json_decode( $filesData[1]['previews'], true );
        $filesData[1]['description'] = json_decode( $filesData[1]['description'], true );
        $filesData[1]['transcription'] = json_decode( $filesData[1]['transcription'], true );

        $this->assertEquals($expected, $filesData);

        // Assert paginator info
        $paginator = $response->json('data.files.paginatorInfo');
        $this->assertEquals(1, $paginator['currentPage']);
        $this->assertEquals(1, $paginator['lastPage']);
    }


    public function testFilesSortModified()
    {
        $first = File::orderBy( 'latest_id' )->take( 2 )->pluck( 'id' )->map( strval(...) )->all();
        $last = File::orderByDesc( 'latest_id' )->take( 2 )->pluck( 'id' )->map( strval(...) )->all();

        $this->expectsDatabaseQueryCount( 6 );

        $response = $this->actingAs( $this->user )->graphQL( '{
            first: files(sort: [{column: LATEST_ID, order: ASC}], first: 2) {
                data {
                    id
                }
            }
            last: files(sort: [{column: LATEST_ID, order: DESC}], first: 2) {
                data {
                    id
                }
            }
        }' );

        $this->assertSame( $first, array_column( $response->json( 'data.first.data' ), 'id' ) );
        $this->assertSame( $last, array_column( $response->json( 'data.last.data' ), 'id' ) );
    }


    public function testFileRelationsRequireAllOwnerViewPermissions()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => ['file:view', 'page:view']] );

        $response = $this->actingAs( $user )->graphQL( '{
            elements: file(id: "' . $file->id . '") {
                byelements { id }
            }
            pages: file(id: "' . $file->id . '") {
                bypages { id }
            }
            versions: file(id: "' . $file->id . '") {
                byversions { id }
            }
        }' );

        $this->assertCount( 2, $response->json( 'errors' ) );
        $this->assertNotNull( $response->json( 'data.pages' ) );
        $response->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testFileMutationPermissionsDiscloseResultsWithoutViewPermission()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $user = new \App\Models\User( ['cmsperms' => [
            'file:save', 'file:drop', 'file:keep', 'file:purge', 'file:publish',
        ]] );

        foreach( [
            'saveFile(id: "' . $file->id . '", input: {}) { id }',
            'bulkFile(id: ["' . $file->id . '"], input: {}) { ids }',
            'dropFile(id: ["' . $file->id . '"]) { id }',
            'keepFile(id: ["' . $file->id . '"]) { id }',
            'pubFile(id: ["' . $file->id . '"]) { id }',
            'purgeFile(id: ["' . $file->id . '"]) { id }',
        ] as $mutation ) {
            $this->actingAs( $user )->graphQL( 'mutation {' . $mutation . '}' )
                ->assertGraphQLErrorFree();
        }
    }


    public function testRelocateFileRejectsOversizedLists()
    {
        $ids = array_map( strval(...), range( 1, \Aimeos\Cms\Resource\Files::MAX_RELOCATE + 1 ) );

        $relocator = new \App\Models\User( ['cmsperms' => ['file:relocate']] );
        $response = $this->actingAs( $relocator )->graphQL( '
            mutation($id: [ID!]!) {
                relocateFile(id: $id, disk: private) {
                    id
                }
            }
        ', ['id' => $ids] );

        $response->assertGraphQLErrorMessage( 'Validation failed for the field [relocateFile].' );
        $this->assertSame(
            'The id field must not have more than 100 items.',
            $response->json( 'errors.0.extensions.validation.id.0' ),
        );
    }


    public function testFilesMime()
    {
        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            files(filter: {
                mime: ["image/jpeg", "image/png"]
            }) {
                data {
                    id
                    mime
                }
            }
        }' );

        $filesData = $response->json( 'data.files.data' );
        $this->assertCount( 1, $filesData );
        $this->assertEquals( 'image/jpeg', $filesData[0]['mime'] );
    }


    public function testFilesRejectTooManyMimeFilters()
    {
        $response = $this->actingAs( $this->user )->graphQL( '
            query Files($mimes: [String!]) {
                files(filter: {mime: $mimes}) {
                    data { id }
                }
            }
        ', ['mimes' => array_fill( 0, 1001, 'image/jpeg' )] );

        $response->assertJsonPath( 'data.files', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testFilesTag()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $file->forceFill( ['tag' => 'published-tag'] )->saveQuietly();

        // the saved tag is only stored in the draft version until the file is published
        $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!) {
                saveFile(id: $id, input: {tag: "campaign-2026"}) {
                    id
                }
            }
        ', ['id' => $file->id] )->assertJsonPath( 'data.saveFile.id', $file->id );

        $query = 'query($tag: String) {
            files(filter: {tag: $tag}) {
                data {
                    id
                }
            }
        }';

        $this->actingAs( $this->user )->graphQL( $query, ['tag' => 'campaign-2026'] )
            ->assertJsonPath( 'data.files.data', [['id' => $file->id]] );

        $this->actingAs( $this->user )->graphQL( $query, ['tag' => 'published-tag'] )
            ->assertJsonPath( 'data.files.data', [] );
    }


    public function testSaveFileRejectsLongTag()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!, $tag: String) {
                saveFile(id: $id, input: {tag: $tag}) {
                    id
                }
            }
        ', ['id' => $file->id, 'tag' => str_repeat( 'a', 41 )] );

        $response->assertJsonPath( 'data.saveFile', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
        // the rejected save doesn't create a new version
        $this->assertSame( $file->latest_id, File::findOrFail( $file->id )->latest_id );
    }


    public function testSaveFileMeta()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!, $meta: JSON) {
                saveFile(id: $id, input: {meta: $meta}) {
                    id
                    latest {
                        data
                    }
                }
            }
        ', ['id' => $file->id, 'meta' => json_encode( ['focus' => [30, 60]] )] );

        $this->assertSame( ['focus' => [30, 60]], json_decode( $response->json( 'data.saveFile.latest.data' ), true )['meta'] ?? null );
    }


    public function testSaveFileMetaRemovedExtension()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation ($id: ID!, $meta: JSON) {
                saveFile(id: $id, input: { meta: $meta }) {
                    latest { data }
                }
            }
        ', ['id' => $file->id, 'meta' => json_encode( ['focus' => [30, 60], 'removed::key' => 1] )] );

        $this->assertSame( ['focus' => [30, 60]], json_decode( $response->json( 'data.saveFile.latest.data' ), true )['meta'] ?? null );
    }


    public function testSaveFileRejectsInvalidMeta()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        // the values are validated by the core, which tests the invalid cases
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!, $meta: JSON) {
                saveFile(id: $id, input: {meta: $meta}) {
                    id
                }
            }
        ', ['id' => $file->id, 'meta' => json_encode( ['focus' => [30, 101]] )] );

        $response->assertJsonPath( 'data.saveFile', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );

        // the rejected save doesn't create a new version
        $this->assertSame( $file->latest_id, File::findOrFail( $file->id )->latest_id );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['description'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['transcription'] )]
    public function testSaveFileRejectsInvalidTexts( string $key )
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($id: ID!, $input: FileInput!) {
                saveFile(id: $id, input: $input) {
                    id
                }
            }
        ', ['id' => $file->id, 'input' => [$key => json_encode( ['en' => ['A photo']] )]] );

        $response->assertJsonPath( 'data.saveFile', null );
        $this->assertStringContainsString( $key . '.en', (string) $response->json( 'errors.0.message' ) );
        $this->assertSame( $file->latest_id, File::findOrFail( $file->id )->latest_id );
    }


    public function testFilesSelectOnlyRequestedColumns()
    {
        $this->expectsDatabaseQueryCount( 4 );

        $response = $this->actingAs( $this->user )->graphQL( '{
            files {
                data {
                    id
                    name
                    latest {
                        id
                        data
                    }
                }
            }
        }' )->assertGraphQLErrorFree();

        $files = $response->json( 'data.files.data' );

        $this->assertNotEmpty( $files );
        $this->assertArrayHasKey( 'id', $files[0] );
        $this->assertArrayHasKey( 'name', $files[0] );
        $this->assertArrayHasKey( 'data', $files[0]['latest'] );
    }


    public function testFilesPublished()
    {
        $file = File::where( 'mime', 'image/tiff' )->first();

        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            files(publish: PUBLISHED) {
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
                'files' => [
                    'data' => [[
                        'id' => (string) $file->id
                    ]],
                    'paginatorInfo' => [
                        'currentPage' => 1,
                        'lastPage' => 1,
                    ]
                ],
            ]
        ] );
    }


    public function testFilesScheduled()
    {
        $file = File::whereHas( 'latest', function( $builder ) {
            $builder->where( 'cms_versions.publish_at', '!=', null )->where( 'cms_versions.published', false );
        } )->firstOrFail();

        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( '{
            files(publish: SCHEDULED) {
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
                'files' => [
                    'data' => [[
                        'id' => (string) $file->id,
                    ]],
                    'paginatorInfo' => [
                        'currentPage' => 1,
                        'lastPage' => 1,
                    ]
                ],
            ]
        ] );
    }


    public function testAddFile()
    {
        $tmpFile = tempnam( sys_get_temp_dir(), 'pdf' );
        file_put_contents( $tmpFile, '%PDF-1.4 test content' );
        $upload = new UploadedFile( $tmpFile, 'test.pdf', 'application/pdf', null, true );

        $tmpPreview = tempnam( sys_get_temp_dir(), 'jpg' );
        $img = imagecreatetruecolor( 20, 20 );
        imagejpeg( $img, $tmpPreview );
        imagedestroy( $img );
        $preview = new UploadedFile( $tmpPreview, 'test-preview-1.jpg', 'image/jpeg', null, true );

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $preview: Upload) {
                    addFile(file: $file, input: {
                        transcription: "{\"en\": \"Test file transcription\"}"
                        description: "{\"en\": \"Test file description\"}"
                        name: "Test file name"
                        lang: "en-GB"
                    }, preview: $preview) {
                        id
                        lang
                        mime
                        name
                        path
                        previews
                        description
                        transcription
                        editor
                        created_at
                        updated_at
                    }
                }
            ',
            'variables' => [
                'file' => null,
                'preview' => null,
            ],
        ], [
            '0' => ['variables.file'],
            '1' => ['variables.preview'],
        ], [
            '0' => $upload,
            '1' => $preview,
        ] );

        $result = $response->json('data.addFile');
        $file = File::findOrFail( $result['id'] );

        $response->assertJson( [
            'data' => [
                'addFile' => [
                    'id' => $file->id,
                    'mime' => 'application/pdf',
                    'lang' => 'en-GB',
                    'name' => 'Test file name',
                    'path' => $file->path,
                    'previews' => json_encode( $file->previews ),
                    'description' => json_encode( $file->description ),
                    'transcription' => json_encode( $file->transcription ),
                    'editor' => 'editor@testbench',
                    'created_at' => (string) $file->created_at,
                    'updated_at' => (string) $file->updated_at,
                ],
            ]
        ] );
    }


    public function testAddPrivateFileAndRelocateIt()
    {
        config( [
            'cms.disks.public.name' => 'graphql-public',
            'cms.disks.private.name' => 'graphql-private',
        ] );
        Storage::fake( 'graphql-public' );
        Storage::fake( 'graphql-private' );

        $upload = UploadedFile::fake()->createWithContent( 'private.pdf', '%PDF-1.4 private' );
        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    addFile(file: $file, disk: private, input: {name: "Private upload"}) {
                        id
                        disk
                        path
                    }
                }
            ',
            'variables' => ['file' => null],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => $upload,
        ] );

        $id = $response->json( 'data.addFile.id' );
        $path = $response->json( 'data.addFile.path' );

        $response->assertJsonPath( 'data.addFile.disk', 'private' );
        Storage::disk( 'graphql-private' )->assertExists( $path );

        $relocator = new \App\Models\User( ['cmsperms' => ['file:relocate']] );
        $response = $this->actingAs( $relocator )->graphQL( '
            mutation {
                relocateFile(id: ["' . $id . '"], disk: public) {
                    id
                    disk
                    path
                }
            }
        ' );

        $response->assertJsonPath( 'data.relocateFile.0.disk', 'public' );
        Storage::disk( 'graphql-private' )->assertMissing( $path );
        Storage::disk( 'graphql-public' )->assertExists( $path );
    }


    public function testSaveFile()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        // settings are cached and not loaded by each request
        \Aimeos\Cms\Settings::get( 'cms.navdepth' );
        $this->expectsDatabaseQueryCount( 11 );

        $response = $this->actingAs($this->user)->multipartGraphQL([
            'query' => '
                mutation($preview: Upload) {
                    saveFile(id: "' . $file->id . '", input: {
                        transcription: "{\"en\": \"Test file transcription\"}"
                        description: "{\"en\": \"Test file description\"}"
                        name: "test file"
                        tag: "0193f5a2-7c1e-7b3a-9f4d-2c8e6a1b5d70"
                        lang: "en-GB"
                    }, preview: $preview) {
                        id
                        mime
                        lang
                        name
                        path
                        previews
                        description
                        transcription
                        editor
                        latest {
                            aux
                            data
                            editor
                        }
                    }
                }
            ',
            'variables' => [
                'preview' => null,
            ],
        ], [
            '0' => ['variables.preview'],
        ], [
            '0' => UploadedFile::fake()->image('test-preview-1.jpg', 200),
        ]);

        $file = File::findOrFail($file->id);
        $saveFile = $response->json('data.saveFile');

        $this->assertEquals($file->id, $saveFile['id']);

        // Cast nested objects to arrays
        $expectedLatestData = [
            'mime' => 'image/jpeg',
            'lang' => 'en-GB',
            'name' => 'test file',
            'tag' => '0193f5a2-7c1e-7b3a-9f4d-2c8e6a1b5d70',
            'path' => $file->path,
            'previews' => (array) ( $file->latest?->data?->previews ?? [] ),
            'meta' => [],
            'scheduled' => 0,
        ];

        $expectedLatestAux = [
            'description' => (array) ( $file->latest?->aux?->description ?? [] ),
            'transcription' => (array) ( $file->latest?->aux?->transcription ?? [] ),
        ];

        // Assert scalar fields
        $this->assertEquals($file->id, $saveFile['id']);
        $this->assertEquals('image/jpeg', $saveFile['mime']);
        $this->assertEquals('en', $saveFile['lang']);
        $this->assertEquals('Test image', $saveFile['name']);
        $this->assertEquals($file->path, $saveFile['path']);
        $this->assertEquals('seeder', $saveFile['editor']);

        // Assert JSON-like fields as arrays
        $this->assertEquals((array) $file->previews, json_decode($saveFile['previews'], true));
        $this->assertEquals((array) $file->description, json_decode($saveFile['description'], true));
        $this->assertEquals((array) $file->transcription, json_decode($saveFile['transcription'], true));

        // Assert latest version JSON sections as arrays
        $this->assertEquals($expectedLatestData, json_decode($saveFile['latest']['data'] ?? null, true));
        $this->assertEquals($expectedLatestAux, json_decode($saveFile['latest']['aux'] ?? null, true));
        $this->assertEquals('editor@testbench', $saveFile['latest']['editor'] ?? null);
    }


    public function testBulkFile()
    {
        $files = File::get();
        $ids = $files->map( fn( $file ) => '"' . $file->id . '"' )->implode( ', ' );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkFile(id: [' . $ids . '], input: { lang: "de" }) {
                    ids
                    latest
                    data
                    failed
                }
            }
        ' );

        $response->assertJsonCount( $files->count(), 'data.bulkFile.ids' );
        $this->assertGreaterThan( 1, $files->count() );

        // data and latest are JSON scalar strings
        $data = json_decode( $response->json( 'data.bulkFile.data' ), true );
        $latest = json_decode( $response->json( 'data.bulkFile.latest' ), true );

        $this->assertEquals( 'de', $data['lang'] );
        $this->assertSame( 0, $response->json( 'data.bulkFile.failed' ) );

        foreach( $files as $file )
        {
            $fresh = File::findOrFail( $file->id );
            $this->assertEquals( 'de', $fresh->latest->lang );
            $this->assertFalse( (bool) $fresh->latest->published );
            $this->assertEquals( $fresh->latest_id, $latest[$file->id] );
        }
    }


    public function testBulkFileTag()
    {
        $files = File::get();
        $ids = $files->map( fn( $file ) => '"' . $file->id . '"' )->implode( ', ' );
        $langs = $files->mapWithKeys( fn( $file ) => [$file->id => $file->latest?->lang] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkFile(id: [' . $ids . '], input: { tag: "campaign-2026" }) {
                    ids
                    failed
                }
            }
        ' );

        $response->assertJsonCount( $files->count(), 'data.bulkFile.ids' );
        $this->assertSame( 0, $response->json( 'data.bulkFile.failed' ) );

        foreach( $files as $file )
        {
            $fresh = File::findOrFail( $file->id );
            $this->assertEquals( 'campaign-2026', $fresh->latest->data->tag );
            // properties which are not passed stay unchanged
            $this->assertEquals( $langs[$file->id], $fresh->latest->lang );
        }
    }


    public function testBulkFileRejectsTooManyIds()
    {
        $file = File::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation BulkFile($ids: [ID!]!) {
                bulkFile(id: $ids, input: { lang: "de" }) {
                    ids
                }
            }
        ', ['ids' => array_fill( 0, 1001, $file->id )] );

        $response->assertJsonPath( 'data.bulkFile', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testBulkFileRejectsPath()
    {
        $file = File::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkFile(id: ["' . $file->id . '"], input: { path: "cms/test/x.jpg" }) {
                    ids
                }
            }
        ' );

        $response->assertJsonPath( 'data.bulkFile', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testBulkFileDenied()
    {
        $this->user->cmsperms = [];
        $file = File::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                bulkFile(id: ["' . $file->id . '"], input: { lang: "de" }) {
                    ids
                }
            }
        ' );

        $response->assertJsonPath( 'data.bulkFile', null );
        $this->assertNotEmpty( $response->json( 'errors' ) );
    }


    public function testDropFile()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 5 );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                dropFile(id: ["' . $file->id . '"]) {
                    id
                    deleted_at
                }
            }
        ' );

        $file = File::withTrashed()->find( $file->id );

        $response->assertJson( [
            'data' => [
                'dropFile' => [[
                    'id' => $file->id,
                    'deleted_at' => (string) $file->deleted_at,
                ]],
            ]
        ] );
    }


    public function testKeepFile()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();
        $file->delete();

        $this->expectsDatabaseQueryCount( 5 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                keepFile(id: ["' . $file->id . '"]) {
                    id
                    deleted_at
                }
            }
        ' );

        $file = File::find( $file->id );

        $response->assertJson( [
            'data' => [
                'keepFile' => [[
                    'id' => $file->id,
                    'deleted_at' => null,
                ]],
            ]
        ] );
    }


    public function testPubFile()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 6 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubFile(id: ["' . $file->id . '"]) {
                    id
                }
            }
        ' );

        $file = File::findOrFail( $file->id );

        $response->assertJson( [
            'data' => [
                'pubFile' => [[
                    'id' => (string) $file->id
                ]],
            ]
        ] );
    }


    public function testPubFileAt()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 3 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubFile(id: ["' . $file->id . '"], at: "2099-01-01 00:00:00") {
                    id
                }
            }
        ' );

        $file = File::findOrFail( $file->id );

        $response->assertJson( [
            'data' => [
                'pubFile' => [[
                    'id' => (string) $file->id
                ]],
            ]
        ] );
    }


    public function testPubFileAtWithTime()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                pubFile(id: ["' . $file->id . '"], at: "2099-06-15 14:30:00") {
                    id
                }
            }
        ' );

        $response->assertJson( [
            'data' => [
                'pubFile' => [[
                    'id' => (string) $file->id
                ]],
            ]
        ] );

        $file = File::with( 'latest' )->findOrFail( $file->id );
        $this->assertStringContainsString( '14:30:00', $file->latest->publish_at );
    }


    public function testPurgeFile()
    {
        $file = File::where( 'mime', 'image/jpeg' )->firstOrFail();

        $this->expectsDatabaseQueryCount( 7 );
        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                purgeFile(id: ["' . $file->id . '"]) {
                    id
                }
            }
        ' );

        $this->assertNull( File::find( $file->id ) );
    }


    public function testAddFileRejectsSize()
    {
        config()->set( 'cms.upload.filesize', 0.001 ); // ~1 KB

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    addFile(file: $file, input: { name: "test" }) {
                        id
                    }
                }
            ',
            'variables' => [
                'file' => null,
            ],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->create( 'test.pdf', 100 ),
        ] );

        $response->assertGraphQLErrorMessage( 'File size of 0.098 MB exceeds the maximum of 0.001 MB' );
    }


    public function testAddFileRejectsPreviewSize()
    {
        config()->set( 'cms.upload.filesize', 0.01 );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $preview: Upload!) {
                    addFile(file: $file, preview: $preview, input: { name: "test" }) { id }
                }
            ',
            'variables' => ['file' => null, 'preview' => null],
        ], [
            '0' => ['variables.file'],
            '1' => ['variables.preview'],
        ], [
            '0' => UploadedFile::fake()->create( 'test.pdf', 1, 'application/pdf' ),
            '1' => UploadedFile::fake()->image( 'preview.jpg' )->size( 100 ),
        ] );

        $response->assertGraphQLErrorMessage( 'Preview size of 0.098 MB exceeds the maximum of 0.01 MB' );
    }


    public function testSaveFileRejectsPreviewSize()
    {
        config()->set( 'cms.upload.filesize', 0.01 );
        $file = File::firstOrFail();

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($preview: Upload!) {
                    saveFile(id: "' . $file->id . '", input: {}, preview: $preview) { id }
                }
            ',
            'variables' => ['preview' => null],
        ], [
            '0' => ['variables.preview'],
        ], [
            '0' => UploadedFile::fake()->image( 'preview.jpg' )->size( 100 ),
        ] );

        $response->assertGraphQLErrorMessage( 'Preview size of 0.098 MB exceeds the maximum of 0.01 MB' );
    }


    public function testSaveFileValidatesMimeFromBoundedRemoteFetch()
    {
        config( ['cms.upload.mimetypes' => ['image/']] );
        Http::fake( ['example.com/*' => Http::response( '%PDF-1.4 remote', 200 )] );
        $file = File::firstOrFail();

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                saveFile(id: "' . $file->id . '", input: {path: "https://example.com/file.pdf"}) { id }
            }
        ' );

        $response->assertGraphQLErrorMessage( 'File type "application/pdf" not allowed, permitted types: image/' );
        Http::assertSentCount( 1 );
    }


    public function testAddFileRejectsMime()
    {
        config()->set( 'cms.upload.mimetypes', ['image/'] );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    addFile(file: $file, input: { name: "test" }) {
                        id
                    }
                }
            ',
            'variables' => [
                'file' => null,
            ],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->create( 'test.pdf', 1 ),
        ] );

        $response->assertGraphQLErrorMessage( 'File type "application/pdf" not allowed, permitted types: image/' );
    }


    public function testAddFileSanitizesSvg()
    {
        $svgContent = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/><script>alert(1)</script></svg>';
        $tmpFile = tempnam( sys_get_temp_dir(), 'svg' );
        file_put_contents( $tmpFile, $svgContent );

        $upload = new UploadedFile( $tmpFile, 'test.svg', 'image/svg+xml', null, true );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    addFile(file: $file, input: { name: "test.svg" }) {
                        id
                        path
                    }
                }
            ',
            'variables' => [
                'file' => null,
            ],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => $upload,
        ] );

        $result = $response->json( 'data.addFile' );
        $stored = \Illuminate\Support\Facades\Storage::disk( config( 'cms.disks.public.name', 'public' ) )->get( $result['path'] );

        $this->assertStringContainsString( '<rect', $stored );
        $this->assertStringNotContainsString( '<script', $stored );

        @unlink( $tmpFile );
    }


    #[Group('network')]
    public function testAddFileFromUrlStoresSvgPreview()
    {
        $disk = config( 'cms.disks.public.name', 'public' );
        Storage::fake( $disk );

        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            . '<rect width="10" height="10"/><script>alert(1)</script></svg>';

        Http::fake( ['example.com/*' => Http::response( $svg, 200, ['Content-Type' => 'image/svg+xml'] )] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                addFile(input: { name: "logo", path: "https://example.com/logo.svg" }) {
                    mime
                    path
                    previews
                }
            }
        ' );

        $result = $response->json( 'data.addFile' );
        $previews = json_decode( $result['previews'], true );

        $this->assertEquals( 'image/svg+xml', $result['mime'] );
        $this->assertEquals( 'https://example.com/logo.svg', $result['path'] );
        $this->assertNotEmpty( $previews );

        $preview = (string) reset( $previews );
        $this->assertStringEndsWith( '.svg', $preview );

        $stored = Storage::disk( $disk )->get( $preview );
        $this->assertStringContainsString( '<rect', $stored );
        $this->assertStringNotContainsString( '<script', $stored );
    }


    #[Group('network')]
    public function testAddFileFromUrlStoresCompressedSvgPreview()
    {
        $disk = config( 'cms.disks.public.name', 'public' );
        Storage::fake( $disk );

        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            . '<rect width="10" height="10"/><script>alert(1)</script></svg>';

        Http::fake( ['example.com/*' => Http::response( gzencode( $svg ), 200, ['Content-Type' => 'image/svg+xml'] )] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation {
                addFile(input: { name: "logo", path: "https://example.com/logo.svgz" }) {
                    mime
                    previews
                }
            }
        ' );

        $result = $response->json( 'data.addFile' );
        $previews = json_decode( $result['previews'], true );

        $this->assertEquals( 'image/svg+xml', $result['mime'] );
        $this->assertNotEmpty( $previews );

        $stored = Storage::disk( $disk )->get( (string) reset( $previews ) );
        $this->assertStringStartsWith( '<', ltrim( $stored ) );
        $this->assertStringContainsString( '<rect', $stored );
        $this->assertStringNotContainsString( '<script', $stored );
    }
}
