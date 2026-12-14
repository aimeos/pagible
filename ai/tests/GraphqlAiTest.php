<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Aimeos\Prisma\Prisma;
use Aimeos\Prisma\Exceptions\PrismaException;
use Aimeos\Prisma\Responses\FileResponse;
use Aimeos\Prisma\Responses\TextResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Nuwave\Lighthouse\Testing\RefreshesSchemaCache;


class GraphqlAiTest extends AiTestAbstract
{
    // settings are read from the database
    use CmsWithMigrations;
    use RefreshDatabase;

    use MakesGraphQLRequests;
    use RefreshesSchemaCache;


	protected function defineEnvironment( $app )
	{
        parent::defineEnvironment( $app );

		$app['config']->set( 'lighthouse.schema_path', __DIR__ . '/default-schema.graphql' );
		$app['config']->set( 'lighthouse.namespaces.models', ['App\Models', 'Aimeos\\Cms\\Models'] );
		$app['config']->set( 'lighthouse.namespaces.mutations', ['Aimeos\\Cms\\GraphQL\\Mutations'] );
		$app['config']->set( 'lighthouse.namespaces.directives', ['Aimeos\\Cms\\GraphQL\\Directives'] );
    }


	protected function getPackageProviders( $app )
	{
		return array_merge( parent::getPackageProviders( $app ), [
			'Nuwave\Lighthouse\LighthouseServiceProvider'
		] );
	}


    protected function setUp(): void
    {
        parent::setUp();
        $this->bootRefreshesSchemaCache();

        $this->user = new \App\Models\User([
            'name' => 'Test editor',
            'email' => 'editor@testbench',
            'password' => 'secret',
        ]);
        $this->user->cmsperms = \Aimeos\Cms\Permission::all();
    }


    public function testErase()
    {
        $image = $this->pngBinary();
        Prisma::fake( [FileResponse::fromBinary( $image, 'image/png' )] );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $mask: Upload!) {
                    erase(file: $file, mask: $mask)
                }
            ',
            'variables' => [
                'file' => null,
                'mask' => null,
            ],
        ], [
            '0' => ['variables.file'],
            '1' => ['variables.mask'],
        ], [
            '0' => UploadedFile::fake()->createWithContent('test.png', $image),
            '1' => UploadedFile::fake()->createWithContent('test.png', $image),
        ] )->assertJson( [
            'data' => [
                'erase' => base64_encode( $image )
            ]
        ] );
    }


    public function testInpaint()
    {
        $image = $this->pngBinary();
        Prisma::fake( [FileResponse::fromBinary( $image, 'image/png' )] );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $mask: Upload!, $prompt: String!) {
                    inpaint(file: $file, mask: $mask, prompt: $prompt)
                }
            ',
            'variables' => [
                'file' => null,
                'mask' => null,
                'prompt' => 'Test prompt',
            ],
        ], [
            '0' => ['variables.file'],
            '1' => ['variables.mask'],
        ], [
            '0' => UploadedFile::fake()->createWithContent('test.png', $image),
            '1' => UploadedFile::fake()->createWithContent('test.png', $image),
        ] )->assertJson( [
            'data' => [
                'inpaint' => base64_encode( $image )
            ]
        ] );
    }


    public function testIsolate()
    {
        $image = $this->pngBinary();
        Prisma::fake( [FileResponse::fromBinary( $image, 'image/png' )] );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    isolate(file: $file)
                }
            ',
            'variables' => [
                'file' => null,
            ],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent('test.png', $image),
        ] )->assertJson( [
            'data' => [
                'isolate' => base64_encode( $image )
            ]
        ] );
    }


    public function testRefine()
    {
        Prisma::fake( [
            TextResponse::fromText( '' )->withStructured( [
                'contents' => [[
                    'id' => 'content-1',
                    'type' => 'heading',
                    'group' => 'main',
                    'data' => [
                        'title' => 'Generated title',
                        'level' => '1',
                    ]
                ] ]
            ] )
        ] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($prompt: String!, $content: JSON!, $type: String, $context: String, $lang: String) {
                refine(prompt: $prompt, content: $content, type: $type, context: $context, lang: $lang)
            }
        ', [
            'prompt' => 'Refine this content',
            'context' => 'Testing refine mutation',
            'type' => 'content',
            'lang' => 'en',
            'content' => json_encode( [ [
                'id' => 'content-1',
                'type' => 'heading',
                'data' => [
                    'title' => 'Old title',
                    'level' => '2'
                ]
            ] ] ),
        ] );

        $response->assertJson( [
            'data' => [
                'refine' => json_encode( [ [
                    'id' => 'content-1',
                    'type' => 'heading',
                    'group' => 'main',
                    'data' => [
                        'title' => 'Generated title',
                        'level' => '1'
                    ],
                ] ] )
            ]
        ] );
    }


    public function testRefineProviderError()
    {
        config( ['app.debug' => false, 'lighthouse.debug' => 0] );

        $error = new PrismaException( 'Your prepayment credits are depleted.' );
        Prisma::fake( [$error] );

        Log::spy();

        $this->actingAs( $this->user )->graphQL( '
            mutation($content: JSON!) {
                refine(prompt: "Refine this content", content: $content)
            }
        ', [
            'content' => json_encode( [] ),
        ] )->assertGraphQLErrorMessage( 'The AI service failed' )
            ->assertJsonPath( 'data.refine', null )
            ->assertJsonMissingPath( 'errors.0.extensions.debugMessage' )
            ->assertJsonMissingPath( 'errors.0.extensions.trace' );

        Log::shouldHaveReceived( 'error' )->once()->with( 'AI service error', [
            'field' => 'Mutation.refine',
            'message' => $error->getMessage(),
            'trace' => $error->getTraceAsString(),
        ] );
    }


    public function testAiSchemaShape()
    {
        $ai = \Aimeos\Cms\JsonSchema::build( 'content', 'page' );

        $byType = [];
        foreach( $ai['properties']['contents']['items']['anyOf'] as $v ) {
            $byType[$v['properties']['type']['enum'][0] ?? '?'] = $v;
        }

        // group is always present on every variant
        $this->assertArrayHasKey( 'group', $byType['heading']['properties'] );
        $this->assertArrayHasKey( 'group', $byType['reference']['properties'] );

        // file references are {id,type} objects
        $file = $byType['image']['properties']['data']['properties']['file'];
        $this->assertSame( 'object', $file['type'] );
        $this->assertArrayHasKey( 'id', $file['properties'] );
        $this->assertSame( ['file'], $file['properties']['type']['enum'] );
    }


    public function testAiSchemaUsesPricingConstraints()
    {
        $ai = \Aimeos\Cms\JsonSchema::build( 'content', 'page' );
        $pricing = null;

        foreach( $ai['properties']['contents']['items']['anyOf'] as $variant )
        {
            if( ( $variant['properties']['type']['enum'][0] ?? null ) === 'pricing' ) {
                $pricing = $variant;
                break;
            }
        }

        $this->assertIsArray( $pricing );

        $package = $pricing['properties']['data']['properties']['items']['items']['properties'];
        $prices = $package['prices'];
        $price = $prices['items']['properties'];

        $this->assertSame( 5, $prices['maxItems'] );
        $this->assertArrayNotHasKey( 'pattern', $package['access'] );
        $this->assertSame( ['number', 'null'], $price['amount']['type'] );
        $this->assertSame( 0.01, $price['amount']['multipleOf'] );
        $this->assertSame( '^[A-Z]{3}$', $price['currency']['pattern'] );
    }


    public function testRefineDerivesFiles()
    {
        $uuid = '11111111-1111-4111-8111-111111111111';

        Prisma::fake( [
            TextResponse::fromText( '' )->withStructured( [
                'contents' => [[
                    'id' => 'img-1',
                    'type' => 'image',
                    'group' => 'main',
                    'data' => ['file' => ['id' => $uuid, 'type' => 'file']],
                ]]
            ] )
        ] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($prompt: String!, $content: JSON!) {
                refine(prompt: $prompt, content: $content)
            }
        ', [
            'prompt' => 'Add an image',
            'content' => json_encode( [] ),
        ] );

        $refine = json_decode( (string) $response->json( 'data.refine' ), true );

        $this->assertSame( ['id' => $uuid, 'type' => 'file'], $refine[0]['data']['file'] );
        $this->assertSame( [$uuid], $refine[0]['files'] );
    }


    public function testRefineKeepsType()
    {
        Prisma::fake( [
            TextResponse::fromText( '' )->withStructured( [
                'contents' => [
                    ['id' => 'txt-1', 'type' => 'heading', 'group' => 'main', 'data' => ['title' => 'Refined', 'level' => '2']],
                    ['id' => 'new-1', 'type' => 'heading', 'group' => 'main', 'data' => ['title' => 'New', 'level' => '2']],
                ]
            ] )
        ] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($prompt: String!, $content: JSON!) {
                refine(prompt: $prompt, content: $content)
            }
        ', [
            'prompt' => 'Refine',
            'content' => json_encode( [['id' => 'txt-1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Old']]] ),
        ] );

        $refine = json_decode( (string) $response->json( 'data.refine' ), true );

        // existing elements keep their type, new elements get the type of the response
        $this->assertSame( 'text', $refine[0]['type'] );
        $this->assertSame( 'heading', $refine[1]['type'] );
        $this->assertNotSame( 'new-1', $refine[1]['id'] );
    }


    public function testRefineNewWithoutId()
    {
        Prisma::fake( [
            TextResponse::fromText( '' )->withStructured( [
                'contents' => [
                    ['id' => 'txt-1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Refined']],
                    ['id' => null, 'type' => 'heading', 'group' => 'main', 'data' => ['title' => 'New', 'level' => '2']],
                ]
            ] )
        ] );

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation($prompt: String!, $content: JSON!) {
                refine(prompt: $prompt, content: $content)
            }
        ', [
            'prompt' => 'Refine',
            'content' => json_encode( [
                ['id' => 'txt-1', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Old']],
                ['id' => 'txt-2', 'type' => 'text', 'group' => 'main', 'data' => ['text' => 'Other']],
            ] ),
        ] );

        $refine = json_decode( (string) $response->json( 'data.refine' ), true );

        // new elements without ID don't get the existing elements merged into them
        $this->assertCount( 2, $refine );
        $this->assertSame( 'heading', $refine[1]['type'] );
        $this->assertSame( ['title' => 'New', 'level' => '2'], array_intersect_key( $refine[1]['data'], ['title' => 1, 'level' => 1] ) );
        $this->assertArrayNotHasKey( 'txt-2', $refine[1] );
        $this->assertArrayNotHasKey( 'txt-2', $refine[1]['data'] );
        $this->assertNotEmpty( $refine[1]['id'] );
    }


    public function testRefineInvalidResponse()
    {
        Prisma::fake( [
            TextResponse::fromText( '' )->withStructured( [
                'contents' => [[
                    'id' => 'content-1',
                    'type' => 'heading',
                    'group' => 'nonexistent',
                    'data' => ['title' => 'Generated title', 'level' => '1'],
                ]]
            ] )
        ] );

        $response = $this->assertExecutionLimitRestored( fn() => $this->actingAs( $this->user )->graphQL( '
                mutation($prompt: String!, $content: JSON!) {
                    refine(prompt: $prompt, content: $content)
                }
            ', [
                'prompt' => 'Refine this content',
                'content' => json_encode( [] ),
            ] )
        );

        $this->assertNull( $response->json( 'data.refine' ) );
        $this->assertStringContainsString( 'refine response', (string) $response->json( 'errors.0.message' ) );
    }


    public function testRefineMeta()
    {
        Prisma::fake( [
            TextResponse::fromText( '' )->withStructured( [
                'canonical' => ['url' => 'https://example.com/new'],
            ] )
        ] );

        $this->actingAs( $this->user )->graphQL( '
            mutation($prompt: String!, $content: JSON!, $type: String) {
                refine(prompt: $prompt, content: $content, type: $type)
            }
        ', [
            'prompt' => 'Refine meta',
            'type' => 'meta',
            'content' => json_encode( new \stdClass() ),
        ] )->assertOk()
            ->assertSee( 'canonical' )
            ->assertSee( 'example.com' );
    }


    public function testAiPageTypeGroups()
    {
        // bundled theme defines no sections -> fallback
        $this->assertSame( [], \Aimeos\Cms\Schema::sections( 'page' ) );

        $ai = \Aimeos\Cms\JsonSchema::build( 'content', 'page' );
        $variant = $ai['properties']['contents']['items']['anyOf'][0];
        $this->assertSame( ['main'], $variant['properties']['group']['enum'] );

        // a theme with page-type sections constrains the element groups,
        // registered themes are reset with the application after the test
        \Aimeos\Cms\Schema::register( dirname( __DIR__, 2 ) . '/themes/pagible', 'pg' );

        $this->assertSame( ['main', 'footer'], \Aimeos\Cms\Schema::sections( 'page' ) );

        $ai = \Aimeos\Cms\JsonSchema::build( 'content', 'page' );
        $variant = $ai['properties']['contents']['items']['anyOf'][0];
        $reference = end( $ai['properties']['contents']['items']['anyOf'] );

        $this->assertSame( ['main', 'footer'], $variant['properties']['group']['enum'] );
        $this->assertSame( ['main', 'footer'], $reference['properties']['group']['enum'] );
    }


    public function testAiNoUnsupportedFormat()
    {
        // "format" (e.g. uri-reference) is rejected by OpenAI strict; must not be emitted
        $json = (string) json_encode( \Aimeos\Cms\JsonSchema::build( 'content' ) );

        $this->assertStringNotContainsString( '"format"', $json );
        $this->assertStringContainsString( 'site-relative path', $json );
    }


    public function testContentGroupCoercion()
    {
        // registered themes are reset with the application after the test
        \Aimeos\Cms\Schema::register( dirname( __DIR__, 2 ) . '/themes/pagible', 'pg' );

        $result = \Aimeos\Cms\Validation::content( [
            ['type' => 'heading', 'group' => 'footer', 'data' => ['title' => 'A', 'level' => '2']],
            ['type' => 'heading', 'group' => 'bogus', 'data' => ['title' => 'B', 'level' => '2']],
            ['type' => 'heading', 'data' => ['title' => 'C', 'level' => '2']],
        ], 'page' );

        $this->assertSame( 'footer', $result[0]->group ); // valid section kept
        $this->assertSame( 'main', $result[1]->group );   // invalid group coerced
        $this->assertSame( 'main', $result[2]->group );   // missing group defaulted
    }


    public function testTranslate()
    {
        $texts = ['Hello', 'World'];
        $expected = ['Hallo', 'Welt'];

        $response = TextResponse::fromText( $expected[0] )->add( $expected[1] );
        Prisma::fake( [$response] );

        $this->actingAs( $this->user )->graphQL( '
            mutation($texts: [String!]!, $to: String!, $from: String, $context: String) {
                translate(texts: $texts, to: $to, from: $from, context: $context)
            }
        ', [
            'texts' => $texts,
            'to' => 'de',
            'from' => 'en',
            'context' => 'General translation',
        ] )->assertJson( [
            'data' => [
                'translate' => $expected
            ]
        ] );
    }


    public function testTranslateEmptyTexts()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation($texts: [String!]!, $to: String!) {
                translate(texts: $texts, to: $to)
            }
        ', [
            'texts' => [],
            'to' => 'de',
        ] )->assertGraphQLValidationError(
            'texts',
            'The texts field must have at least 1 items.',
        );
    }


    public function testTranscribe()
    {
        $fake = Prisma::fake( [
            TextResponse::fromText( 'test transcription' )->withStructured( [
                ['start' => 0, 'end' => 3723.25, 'text' => 'test transcription'],
                ['start' => 3723.25, 'end' => 3724.001, 'text' => 'rounded'],
            ] )
        ] );

        $response = $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    transcribe(file: $file, lang: "en")
                }
            ',
            'variables' => [
                'file' => null,
            ],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.mp3', "\xFF\xFB\x90\x64" . str_repeat( "\0", 1024 ) ),
        ] )->assertJson( [
            'data' => [
                'transcribe' => '[{"start":"00:00:00.000","end":"01:02:03.250","text":"test transcription"},{"start":"01:02:03.250","end":"01:02:04.001","text":"rounded"}]'
            ]
        ] );

        $fake->assertCalled( 'transcribe', fn( $args ) => $args[1] === 'en' );
    }


    public function testImagineNoPermission()
    {
        $user = $this->noPermUser();

        $this->actingAs( $user )->graphQL( '
            mutation {
                imagine(prompt: "test", context: "ctx")
            }
        ' )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testInpaintNoPermission()
    {
        $user = $this->noPermUser();
        $image = $this->pngBinary();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $mask: Upload!, $prompt: String!) {
                    inpaint(file: $file, mask: $mask, prompt: $prompt)
                }
            ',
            'variables' => ['file' => null, 'mask' => null, 'prompt' => 'test'],
        ], [
            '0' => ['variables.file'],
            '1' => ['variables.mask'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.png', $image ),
            '1' => UploadedFile::fake()->createWithContent( 'mask.png', $image ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testIsolateNoPermission()
    {
        $user = $this->noPermUser();
        $image = $this->pngBinary();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    isolate(file: $file)
                }
            ',
            'variables' => ['file' => null],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.png', $image ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testRepaintNoPermission()
    {
        $user = $this->noPermUser();
        $image = $this->pngBinary();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $prompt: String!) {
                    repaint(file: $file, prompt: $prompt)
                }
            ',
            'variables' => ['file' => null, 'prompt' => 'test'],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.png', $image ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testEraseNoPermission()
    {
        $user = $this->noPermUser();
        $image = $this->pngBinary();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!, $mask: Upload!) {
                    erase(file: $file, mask: $mask)
                }
            ',
            'variables' => ['file' => null, 'mask' => null],
        ], [
            '0' => ['variables.file'],
            '1' => ['variables.mask'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.png', $image ),
            '1' => UploadedFile::fake()->createWithContent( 'mask.png', $image ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testUncropNoPermission()
    {
        $user = $this->noPermUser();
        $image = $this->pngBinary();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    uncrop(file: $file, top: 100, right: 100, bottom: 100, left: 100)
                }
            ',
            'variables' => ['file' => null],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.png', $image ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testUpscaleNoPermission()
    {
        $user = $this->noPermUser();
        $image = $this->pngBinary();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    upscale(file: $file, factor: 2)
                }
            ',
            'variables' => ['file' => null],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.png', $image ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testWriteNoPermission()
    {
        $user = $this->noPermUser();

        $this->actingAs( $user )->graphQL( '
            mutation {
                write(prompt: "test")
            }
        ' )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testRefineNoPermission()
    {
        $user = $this->noPermUser();

        $this->actingAs( $user )->graphQL( '
            mutation($prompt: String!, $content: JSON!) {
                refine(prompt: $prompt, content: $content)
            }
        ', [
            'prompt' => 'test',
            'content' => json_encode( [] ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testTranslateNoPermission()
    {
        $user = $this->noPermUser();

        $this->actingAs( $user )->graphQL( '
            mutation($texts: [String!]!, $to: String!) {
                translate(texts: $texts, to: $to)
            }
        ', [
            'texts' => ['Hello'],
            'to' => 'de',
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testTranscribeNoPermission()
    {
        $user = $this->noPermUser();

        $this->actingAs( $user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    transcribe(file: $file)
                }
            ',
            'variables' => ['file' => null],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => UploadedFile::fake()->createWithContent( 'test.mp3', "\xFF\xFB\x90\x64" . str_repeat( "\0", 1024 ) ),
        ] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    public function testStoredFileInputsRequireViewPermission()
    {
        $user = new \App\Models\User([
            'name' => 'No file view',
            'email' => 'nofileview@testbench',
            'password' => 'secret',
            'cmsperms' => array_values( array_diff( \Aimeos\Cms\Permission::all(), ['file:view'] ) ),
        ]);
        $id = '00000000-0000-0000-0000-000000000000';

        $this->actingAs( $user )->graphQL( '
            mutation($file: String!) {
                describe(file: $file)
            }
        ', ['file' => $id] )->assertGraphQLErrorMessage( 'Insufficient permissions' );

        $this->actingAs( $user )->graphQL( '
            mutation($files: [String!]) {
                imagine(prompt: "test", files: $files)
            }
        ', ['files' => [$id]] )->assertGraphQLErrorMessage( 'Insufficient permissions' );

        $this->actingAs( $user )->graphQL( '
            mutation($files: [String!]) {
                write(prompt: "test", files: $files)
            }
        ', ['files' => [$id]] )->assertGraphQLErrorMessage( 'Insufficient permissions' );
    }


    // --- Input validation tests ---

    public function testImageUploadFormat()
    {
        config( ['cms.upload.mimetypes' => ['image/gif']] );

        $this->isolateUpload( UploadedFile::fake()->createWithContent(
            'test.gif',
            base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ),
        ) )->assertGraphQLErrorMessage( 'Image type "image/gif" is not allowed' );
    }


    public function testImageUploadMimePolicy()
    {
        config( ['cms.upload.mimetypes' => ['image/jpeg']] );

        $this->isolateUpload( UploadedFile::fake()->createWithContent(
            'test.png',
            $this->pngBinary(),
        ) )->assertGraphQLErrorMessage( 'File type "image/png" not allowed, permitted types: image/jpeg' );
    }


    public function testImageUploadPixelLimit()
    {
        config( ['cms.upload.maxpixels' => 10] );

        $this->isolateUpload( UploadedFile::fake()->createWithContent(
            'test.png',
            $this->pngBinary(),
        ) )->assertGraphQLErrorMessage( 'Image exceeds the maximum size of 10 pixels' );
    }


    public function testImageUploadSizeLimit()
    {
        config( ['cms.upload.filesize' => 0] );

        $this->isolateUpload( UploadedFile::fake()->createWithContent(
            'test.png',
            $this->pngBinary(),
        ) )->assertGraphQLErrorMessage( 'File size of 0 MB exceeds the maximum of 0 MB' );
    }


    public function testImagineFilesLimit()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation($files: [String!]) {
                imagine(prompt: "test", files: $files)
            }
        ', [
            'files' => array_fill( 0, 11, '00000000-0000-0000-0000-000000000000' ),
        ] )->assertGraphQLValidationError(
            'files',
            'The files field must not have more than 10 items.',
        );
    }


    public function testImagineEmptyPrompt()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation {
                imagine(prompt: "")
            }
        ' )->assertGraphQLValidationError( 'prompt', 'The prompt field is required.' );
    }


    public function testImaginePromptLimit()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation($prompt: String!) {
                imagine(prompt: $prompt)
            }
        ', [
            'prompt' => str_repeat( 'x', 2001 ),
        ] )->assertGraphQLValidationError(
            'prompt',
            'The prompt field must not be greater than 2000 characters.',
        );
    }


    public function testRefineContentDepthLimit()
    {
        config( ['cms.ai.maxdepth' => 2] );

        $this->actingAs( $this->user )->graphQL( '
            mutation($content: JSON!) {
                refine(prompt: "test", content: $content)
            }
        ', [
            'content' => json_encode( ['a' => ['b' => ['c' => 'test']]] ),
        ] )->assertGraphQLErrorMessage( 'Content exceeds the maximum nesting depth of 2' );
    }


    public function testRefineContentSizeLimit()
    {
        config( ['cms.ai.maxinput' => 10] );

        $this->actingAs( $this->user )->graphQL( '
            mutation($content: JSON!) {
                refine(prompt: "test", content: $content)
            }
        ', [
            'content' => json_encode( ['text' => str_repeat( 'x', 20 )] ),
        ] )->assertGraphQLErrorMessage( 'Content exceeds the maximum input size of 10 bytes' );
    }


    public function testTranslateTextsLimit()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation($texts: [String!]!) {
                translate(texts: $texts, to: "de")
            }
        ', [
            'texts' => array_fill( 0, 51, 'test' ),
        ] )->assertGraphQLValidationError(
            'texts',
            'The texts field must not have more than 50 items.',
        );
    }


    public function testWriteFilesLimit()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation($files: [String!]) {
                write(prompt: "test", files: $files)
            }
        ', [
            'files' => array_fill( 0, 11, '00000000-0000-0000-0000-000000000000' ),
        ] )->assertGraphQLValidationError(
            'files',
            'The files field must not have more than 10 items.',
        );
    }


    public function testWriteEmptyPrompt()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation {
                write(prompt: "")
            }
        ' )->assertGraphQLValidationError( 'prompt', 'The prompt field is required.' );
    }


    public function testRefineEmptyPrompt()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation {
                refine(prompt: "", content: "[]")
            }
        ' )->assertGraphQLValidationError( 'prompt', 'The prompt field is required.' );
    }


    public function testDescribeEmptyFile()
    {
        $this->actingAs( $this->user )->graphQL( '
            mutation {
                describe(file: "", lang: "en")
            }
        ' )->assertGraphQLValidationError( 'file', 'The file field is required.' );
    }


    protected function isolateUpload( UploadedFile $upload ) : \Illuminate\Testing\TestResponse
    {
        return $this->actingAs( $this->user )->multipartGraphQL( [
            'query' => '
                mutation($file: Upload!) {
                    isolate(file: $file)
                }
            ',
            'variables' => ['file' => null],
        ], [
            '0' => ['variables.file'],
        ], [
            '0' => $upload,
        ] );
    }


    protected function noPermUser(): \App\Models\User
    {
        $user = new \App\Models\User([
            'name' => 'No permission',
            'email' => 'noperm@testbench',
            'password' => 'secret',
        ]);
        $user->cmsperms = [];
        return $user;
    }
}
