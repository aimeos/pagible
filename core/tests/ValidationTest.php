<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Validation;
use Aimeos\Cms\Exception;


class ValidationTest extends CoreTestAbstract
{
    public function testLimits()
    {
        Validation::limits( \Aimeos\Cms\Models\PageView::class, [
            'title' => str_repeat( 'ä', 255 ), 'status' => 2, 'cache' => '5', 'tag' => null,
        ] );
        Validation::limits( \Aimeos\Cms\Models\Element::class, ['type' => 'heading', 'name' => 'Test'] );

        $this->addToAssertionCount( 1 );
    }


    public function testLimitsTooLong()
    {
        $this->expectException( Exception::class );
        Validation::limits( \Aimeos\Cms\Models\File::class, ['mime' => str_repeat( 'a', 101 )] );
    }


    public function testLimitsNotScalar()
    {
        $this->expectException( Exception::class );
        Validation::limits( \Aimeos\Cms\Models\Element::class, ['name' => ['a']] );
    }


    public function testLimitsNumberRange()
    {
        $this->expectException( Exception::class );
        Validation::limits( \Aimeos\Cms\Models\PageView::class, ['status' => 32768] );
    }


    public function testLimitsNegativeNumber()
    {
        $this->expectException( Exception::class );
        Validation::limits( \Aimeos\Cms\Models\PageView::class, ['cache' => -1] );
    }


    public function testLimitsLangLocale()
    {
        $file = \Aimeos\Cms\Models\File::class;
        $exception = \Aimeos\Cms\Exceptions\InvalidInputException::class;

        $this->assertThrows( fn() => Validation::limits( $file, ['lang' => 'pt_BR'] ), $exception );

        config( ['cms.locales' => 'pt_BR', 'app.locale' => 'pt_BR'] );

        // the only language the editor offers, but it isn't valid for pages
        Validation::limits( $file, ['lang' => 'pt_BR', 'description' => ['pt_BR' => 'Foto']] );
        Validation::limits( \Aimeos\Cms\Models\Element::class, ['lang' => 'pt_BR'] );

        $this->assertThrows( fn() => Validation::limits( \Aimeos\Cms\Models\PageView::class, ['lang' => 'pt_BR'] ), $exception );
        $this->assertThrows( fn() => Validation::limits( $file, ['lang' => 'de_DE'] ), $exception );
    }


    public function testLimitsLang()
    {
        $element = \Aimeos\Cms\Models\Element::class;
        $file = \Aimeos\Cms\Models\File::class;
        $page = \Aimeos\Cms\Models\PageView::class;

        foreach( [$element, $file, $page] as $model )
        {
            Validation::limits( $model, ['lang' => null] );
            Validation::limits( $model, ['lang' => 'pt-BR'] );

            $this->assertThrows( fn() => Validation::limits( $model, ['lang' => 'english'] ), \Aimeos\Cms\Exceptions\InvalidInputException::class );
        }

        // only pages require a language
        Validation::limits( $element, ['lang' => ''] );
        Validation::limits( $file, ['lang' => ''] );

        $this->assertThrows( fn() => Validation::limits( $page, ['lang' => ''] ), \Aimeos\Cms\Exceptions\InvalidInputException::class );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['description', 10000] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['transcription', 1000000] )]
    public function testLimitsTexts( string $key, int $max )
    {
        $model = \Aimeos\Cms\Models\File::class;

        Validation::limits( $model, [$key => null] );
        Validation::limits( $model, [$key => []] );
        Validation::limits( $model, [$key => (object) ['en' => str_repeat( 'ä', $max ), 'pt-BR' => '', 'de' => null]] );

        $this->addToAssertionCount( 1 );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider( 'invalidTexts' )]
    public function testLimitsTextsInvalid( mixed $texts )
    {
        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        Validation::limits( \Aimeos\Cms\Models\File::class, ['description' => $texts] );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['description', 10001] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['transcription', 1000001] )]
    public function testLimitsTextsTooLong( string $key, int $length )
    {
        $this->expectException( \Aimeos\Cms\Exceptions\InvalidInputException::class );
        Validation::limits( \Aimeos\Cms\Models\File::class, [$key => ['en' => str_repeat( 'a', $length )]] );
    }


    public function testTruncateTexts()
    {
        $texts = ['en' => str_repeat( 'ä', 10001 ), 'de' => 'Foto', 'fr' => null];
        $result = Validation::truncate( \Aimeos\Cms\Models\File::class, ['name' => str_repeat( 'a', 256 ), 'description' => $texts] );

        $this->assertSame( ['en' => str_repeat( 'ä', 10000 )] + $texts, $result['description'] );
        $this->assertSame( 255, strlen( $result['name'] ) );
    }


    public static function invalidTexts() : array
    {
        return [
            'string' => ['A photo'],
            'list' => [['A photo']],
            'language code' => [['english' => 'A photo']],
            'line break' => [["en\n" => 'A photo']],
            'nested' => [['en' => ['text' => 'A photo']]],
            'number' => [['en' => 123]],
        ];
    }


    public function testPageLimits()
    {
        $this->expectException( Exception::class );
        Validation::page( ['lang' => 'zh-Hant-TW-x'] );
    }


    public function testContentValid()
    {
        Validation::content( [
            (object) ['type' => 'heading', 'data' => (object) ['title' => 'Test', 'level' => '2']],
        ] );

        $this->assertTrue( true );
    }


    public function testContentBadType()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Unknown content type "nonexistent"' );

        Validation::content( [
            (object) ['type' => 'nonexistent', 'data' => (object) []],
        ] );
    }


    public function testContentNoType()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Unknown content type ""' );

        Validation::content( [
            (object) ['data' => (object) []],
        ] );
    }


    public function testContentNoData()
    {
        Validation::content( [
            (object) ['type' => 'heading'],
        ] );

        $this->assertTrue( true );
    }


    public function testContentRef()
    {
        Validation::content( [
            (object) ['type' => 'reference', 'refid' => 'abc123'],
        ] );

        $this->assertTrue( true );
    }


    public function testContentRefRequiresId()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Invalid content reference ID' );

        Validation::content( [['type' => 'reference']] );
    }


    public function testContentExtraFields()
    {
        Validation::content( [
            (object) ['type' => 'heading', 'data' => (object) ['title' => 'Test', 'level' => '2', 'extra' => 'ignored']],
        ] );

        $this->assertTrue( true );
    }


    public function testContentArray()
    {
        Validation::content( [
            ['type' => 'heading', 'data' => (object) ['title' => 'Test', 'level' => '2']],
        ] );

        $this->assertTrue( true );
    }


    public function testContentEmpty()
    {
        Validation::content( [] );

        $this->assertTrue( true );
    }


    public function testContentDerivesFiles()
    {
        $result = Validation::content( [
            (object) ['type' => 'image', 'data' => (object) ['file' => (object) ['type' => 'file', 'id' => 'file-1']]],
        ] );

        $this->assertEquals( ['file-1'], $result[0]->files );
    }


    public function testContentNoFilesWithoutReference()
    {
        $result = Validation::content( [
            (object) ['type' => 'heading', 'data' => (object) ['title' => 'Test', 'level' => '2']],
        ] );

        $this->assertObjectNotHasProperty( 'files', $result[0] );
    }


    public function testContentKeepsReferenceFiles()
    {
        $result = Validation::content( [
            ['type' => 'reference', 'refid' => 'el-1', 'files' => ['file-1']],
        ] );

        $this->assertEquals( ['file-1'], $result[0]->files );
    }


    public function testPageDerivesFiles()
    {
        $result = Validation::page( ['content' => [
            ['type' => 'image', 'data' => ['file' => ['type' => 'file', 'id' => 'file-1']]],
        ]] );

        $this->assertEquals( ['file-1'], $result['content'][0]->files );
    }


    public function testPageClearsStaleFiles()
    {
        $result = Validation::page( ['content' => [
            ['type' => 'heading', 'data' => ['title' => 'Test', 'level' => '2'], 'files' => ['stale-1']],
        ]] );

        $this->assertObjectNotHasProperty( 'files', $result['content'][0] );
    }


    public function testPageKeepsReferenceFiles()
    {
        $result = Validation::page( ['content' => [
            ['type' => 'reference', 'refid' => 'el-1', 'files' => ['file-1']],
        ]] );

        $this->assertEquals( ['file-1'], $result['content'][0]->files );
    }


    public function testPageAcceptsCanonicalMetaAndConfig()
    {
        $result = Validation::page( [
            'meta' => ['meta-tags' => [
                'type' => 'meta-tags',
                'data' => ['description' => 'Test'],
                'files' => [],
            ]],
        ] );
        $config = Validation::structured( [
            'logo' => [
                'type' => 'logo',
                'data' => ['file' => ['type' => 'file', 'id' => 'file-1']],
                'files' => ['file-1'],
            ],
        ], 'config' );

        $this->assertEquals( 'meta-tags', $result['meta']->{'meta-tags'}->type );
        $this->assertEquals( [], $result['meta']->{'meta-tags'}->files );
        $this->assertEquals( ['file-1'], $config->logo->files );
        $this->assertObjectNotHasProperty( 'id', $config->logo );
    }


    public function testContentHiddenDefault()
    {
        $result = Validation::content( [
            ['type' => 'toc', 'data' => ['title' => 'On this page']],
        ] );

        $this->assertCount( 1, $result );
        $this->assertEquals( 'toc', $result[0]->type );
        $this->assertEquals( '\\Aimeos\\Cms\\Actions\\Toc', $result[0]->data->action );
        $this->assertEquals( 'On this page', $result[0]->data->title );
    }


    public function testContentHiddenDefaultNotOverwritten()
    {
        $result = Validation::content( [
            ['type' => 'toc', 'data' => ['action' => 'custom']],
        ] );

        $this->assertEquals( 'custom', $result[0]->data->action );
    }


    public function testDefaultsAppliesHiddenValue()
    {
        $data = Validation::defaults( 'toc', ['title' => 'Test'] );

        $this->assertEquals( '\\Aimeos\\Cms\\Actions\\Toc', $data->action );
        $this->assertEquals( 'Test', $data->title );
    }


    public function testDefaultsGeneratesItemIdentities()
    {
        $data = Validation::defaults( 'pricing', [
            'items' => [[
                'id' => '',
                'name' => 'Professional',
                'prices' => [['id' => null, 'amount' => '10.00']],
            ]],
        ], schemas: $this->schemas() );

        $this->assertMatchesRegularExpression( '/^[A-Za-z][A-Za-z0-9_-]{5}$/', $data->items[0]->id );
        $this->assertMatchesRegularExpression( '/^[A-Za-z][A-Za-z0-9_-]{5}$/', $data->items[0]->prices[0]->id );
    }


    public function testDefaultsPreservesItemIdentities()
    {
        $data = Validation::defaults( 'pricing', [
            'items' => [[
                'id' => 'package-1',
                'name' => 'Professional',
                'prices' => [['id' => 'price-1', 'amount' => '10.00']],
            ]],
        ], schemas: $this->schemas() );

        $this->assertSame( 'package-1', $data->items[0]->id );
        $this->assertSame( 'price-1', $data->items[0]->prices[0]->id );
    }


    public function testDefaultsUnknownType()
    {
        $data = Validation::defaults( 'nonexistent', ['foo' => 'bar'] );

        $this->assertEquals( 'bar', $data->foo );
    }


    public function testDefaultsSanitizesHtmlFields()
    {
        $schemas = ['app::promo' => ['fields' => [
            'body' => ['type' => 'html'],
            'title' => ['type' => 'string'],
            'items' => ['type' => 'items', 'item' => ['text' => ['type' => 'html']]],
        ]]];

        $data = Validation::defaults( 'app::promo', [
            'body' => '<p>Body</p><script>alert(1)</script>',
            'title' => '<script>kept</script>',
            'items' => [['text' => '<a href="javascript:alert(1)" onclick="alert(1)">Link</a>']],
        ], schemas: $schemas );

        $this->assertSame( '<p>Body</p>', $data->body );
        $this->assertSame( '<script>kept</script>', $data->title );
        $this->assertStringNotContainsString( 'javascript', $data->items[0]->text );
        $this->assertStringNotContainsString( 'onclick', $data->items[0]->text );
    }


    public function testElementSanitizesHtml()
    {
        $data = Validation::element( 'html', ['text' => '<p>Text</p><script>alert(1)</script>'] );

        $this->assertSame( '<p>Text</p>', $data['text'] );
    }


    public function testPageSanitizesHtml()
    {
        $input = Validation::page( ['content' => [
            ['id' => 'abc123', 'type' => 'html', 'group' => 'main', 'data' => ['text' => '<b>Bold</b><img src=x onerror="alert(1)">']],
        ]] );

        $this->assertStringNotContainsString( 'onerror', $input['content'][0]->data->text );
        $this->assertStringContainsString( '<b>Bold</b>', $input['content'][0]->data->text );
    }


    public function testElementValid()
    {
        Validation::element( 'heading' );

        $this->assertTrue( true );
    }


    public function testElementBadType()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Unknown element type "nonexistent"' );

        Validation::element( 'nonexistent' );
    }


    public function testElementEmptyType()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Unknown element type ""' );

        Validation::element( '' );
    }


    public function testStructuredValid()
    {
        $result = Validation::structured( [
            'meta-tags' => [
                'type' => 'meta-tags',
                'data' => ['description' => 'Test'],
                'files' => [],
            ],
        ], 'meta' );

        $this->assertIsObject( $result );
        $this->assertIsObject( $result->{'meta-tags'} );
        $this->assertEquals( 'meta-tags', $result->{'meta-tags'}->type );
        $this->assertEquals( 'Test', $result->{'meta-tags'}->data->description );
        $this->assertEquals( [], $result->{'meta-tags'}->files );
        $this->assertObjectNotHasProperty( 'id', $result->{'meta-tags'} );
        $this->assertObjectNotHasProperty( 'group', $result->{'meta-tags'} );
    }


    public function testStructuredRejectsId()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'expected type, data and files' );

        Validation::structured( [
            'meta-tags' => [
                'id' => 'legacy-id',
                'type' => 'meta-tags',
                'data' => ['description' => 'Test'],
                'files' => [],
            ],
        ], 'meta' );
    }


    public function testStructuredRejectsGroup()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'expected type, data and files' );

        Validation::structured( [
            'meta-tags' => [
                'type' => 'meta-tags',
                'group' => 'main',
                'data' => ['description' => 'Test'],
                'files' => [],
            ],
        ], 'meta' );
    }


    public function testStructuredLegacyList()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'entries must be keyed by type' );

        Validation::structured( [
            ['type' => 'meta-tags', 'data' => ['description' => 'Test']],
            ['type' => 'robots', 'data' => ['index' => 'noindex']],
        ], 'meta' );
    }


    public function testStructuredSingleLegacyEntry()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'entry must be an object' );

        Validation::structured( [
            'type' => 'meta-tags',
            'data' => ['description' => 'Test'],
        ], 'meta' );
    }


    public function testStructuredUnknownType()
    {
        $result = Validation::structured( [
            'nonexistent' => [
                'type' => 'nonexistent',
                'data' => [],
                'files' => [],
            ],
        ], 'meta' );

        $this->assertEquals( new \stdClass(), $result );
    }


    public function testStructuredUnknownTypeStrict()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Unknown meta type "html"' );

        Validation::structured( [
            'html' => [
                'type' => 'html',
                'data' => ['text' => '<script src="/x.txt"></script>'],
                'files' => [],
            ],
        ], 'meta', true );
    }


    public function testPageRejectsUnknownMetaType()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Unknown meta type "html"' );

        Validation::page( ['meta' => [
            'html' => ['type' => 'html', 'data' => ['text' => '<script></script>'], 'files' => []],
        ]] );
    }


    public function testEntryDerivesFiles()
    {
        $result = Validation::entry( 'logo', [
            'file' => ['type' => 'file', 'id' => 'file-1'],
        ], 'config' );

        $this->assertEquals( ['file-1'], $result->files );
    }


    public function testStructuredRejectsCompactInput()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'expected type, data and files' );

        Validation::structured( [
            'meta-tags' => ['description' => 'Test'],
        ], 'meta' );
    }


    public function testStructuredRejectsStaleFiles()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'files must match data references' );

        Validation::structured( [
            'logo' => [
                'type' => 'logo',
                'data' => ['file' => ['type' => 'file', 'id' => 'file-1']],
                'files' => [],
            ],
        ], 'config' );
    }


    public function testStructuredRejectsMismatchedType()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'key and type must match' );

        Validation::structured( [
            'logo' => [
                'type' => 'icon',
                'data' => [],
                'files' => [],
            ],
        ], 'config' );
    }


    public function testStructuredEmpty()
    {
        $result = Validation::structured( [], 'meta' );

        $this->assertIsObject( $result );
    }


    public function testPublishAtNull()
    {
        Validation::publishAt( null );

        $this->assertTrue( true );
    }


    public function testPublishAtEmpty()
    {
        Validation::publishAt( '' );

        $this->assertTrue( true );
    }


    public function testPublishAtFuture()
    {
        Validation::publishAt( now()->addDay()->toDateTimeString() );

        $this->assertTrue( true );
    }


    public function testPublishAtFutureWithTime()
    {
        Validation::publishAt( '2099-06-15 14:30:00' );

        $this->assertTrue( true );
    }


    public function testPublishAtPast()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Publish date must be in the future' );

        Validation::publishAt( '2020-01-01 00:00:00' );
    }


    public function testPublishAtInvalid()
    {
        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Invalid publish date' );

        Validation::publishAt( 'not-a-date' );
    }


    private function schemas() : array
    {
        return [
            'pricing' => [
                'fields' => [
                    'items' => [
                        'type' => 'items',
                        'identity' => 'id',
                        'item' => [
                            'name' => ['type' => 'string'],
                            'prices' => [
                                'type' => 'items',
                                'identity' => 'id',
                                'item' => [
                                    'amount' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
