<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\Statamic;

use Aimeos\Cms\Import\Statamic\Assets;
use Aimeos\Cms\Import\Statamic\Bard;
use Aimeos\Cms\Import\Statamic\Content;
use Aimeos\Cms\Import\Statamic\Markdown;
use Aimeos\Cms\Import\Statamic\Meta;
use Aimeos\Cms\Import\Statamic\Reader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


/**
 * Tests of the Statamic content, meta data and database readers.
 */
class ContentTest extends TestAbstract
{
    /** @var array<int, array{0: string, 1: string}> Imported assets with their alt text */
    protected array $imported = [];


    public function testAsset(): void
    {
        $this->assertSame( 'assets::img/a.jpg', Assets::asset( 'asset::assets::img/a.jpg', 'assets' ) );
        $this->assertSame( 'media::img/a.jpg', Assets::asset( 'statamic://asset::media::/img/a.jpg', 'assets' ) );
        $this->assertSame( 'media::img/a.jpg', Assets::asset( 'img/a.jpg', 'media' ) );
        $this->assertSame( 'https://x.test/asset::a::b', Assets::asset( 'https://x.test/asset::a::b', 'assets' ) );
        $this->assertSame( '/img/a.jpg', Assets::asset( '/img/a.jpg', 'assets' ) );
        $this->assertSame( '', Assets::asset( ' ', 'assets' ) );
    }


    public function testAssetUrlsAreEncoded(): void
    {
        $created = [];
        $assets = new Assets( new Reader( DB::connection( 'statamic' ), 'en', ['pages'] ), fn( string $url ) => null,
            function( string $mime, string $name, string $url ) use ( &$created ) {
                $created[] = [$name, $url];
                return 'file-1';
            }, ['assets' => 'https://x.test/assets'] );

        $this->assertSame( 'https://x.test/assets/img/a%23b%3F%20c%25d.jpg', $assets->url( 'assets::img/a#b? c%d.jpg' ) );
        // characters allowed in URL paths and non-ASCII characters are kept like in the URLs of previous imports
        $this->assertSame( 'https://x.test/assets/img/Bild_(1)+ä@2x.jpg', $assets->url( 'assets::img/Bild_(1)+ä@2x.jpg' ) );
        // colons in the first segment aren't mistaken for a URL scheme, the ones in other segments are kept
        $this->assertSame( 'https://x.test/assets/note%3A1.jpg', $assets->url( 'assets::note:1.jpg' ) );
        $this->assertSame( 'https://x.test/assets/img/note:1.jpg', $assets->url( 'assets::img/note:1.jpg' ) );
        $this->assertSame( 'file-1', $assets->import( 'assets::img/a b.jpg' ) );
        $this->assertSame( [['a b', 'https://x.test/assets/img/a%20b.jpg']], $created );
    }


    public function testAssets(): void
    {
        $data = [
            'image' => 'img/a.jpg',
            'body' => [['type' => 'set', 'attrs' => ['values' => ['type' => 'gallery', 'images' => ['img/b.jpg', 'asset::media::c.jpg']]]]],
            'title' => 'img/no.jpg',
        ];

        $this->assertSame( ['assets::img/a.jpg', 'assets::img/b.jpg', 'media::c.jpg'], $this->content()->assets( $data ) );
    }


    public function testBard(): void
    {
        $result = $this->content()->elements( ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'Bold', 'marks' => [['type' => 'bold']]],
                ['type' => 'text', 'text' => ' and '],
                ['type' => 'text', 'text' => 'link', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'statamic://entry::about']]]],
                ['type' => 'text', 'text' => ' and '],
                ['type' => 'text', 'text' => 'unsafe', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
            ]],
            ['type' => 'heading', 'attrs' => ['level' => 9], 'content' => [['type' => 'text', 'text' => 'Title']]],
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'One']]]]],
                ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Two']]]]],
            ]],
            ['type' => 'codeBlock', 'attrs' => ['language' => 'php'], 'content' => [['type' => 'text', 'text' => 'echo 1;']]],
            ['type' => 'horizontalRule'],
            ['type' => 'table', 'content' => [
                ['type' => 'tableRow', 'content' => [
                    ['type' => 'tableHeader', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Name']]]]],
                ]],
                ['type' => 'tableRow', 'content' => [
                    ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Alice']]]]],
                ]],
            ]],
            ['type' => 'set', 'attrs' => ['enabled' => false, 'values' => ['type' => 'text', 'text' => 'Hidden']]],
            ['type' => 'image', 'attrs' => ['src' => 'asset::assets::img/a.jpg', 'alt' => 'A']],
        ]] );

        $this->assertSame( [
            ['text', ['text' => '**Bold** and [link](</about>) and unsafe']],
            ['heading', ['level' => 6, 'title' => 'Title']],
            ['text', ['text' => "- One\n- Two"]],
            ['code', ['language' => 'php', 'text' => 'echo 1;']],
            ['html', ['text' => '<hr>']],
            ['table', ['title' => '', 'header' => 'row', 'table' => [['Name'], ['Alice']]]],
            ['image', 'file-assets::img/a.jpg'],
        ], $this->data( $result ) );
        $this->assertSame( [['assets::img/a.jpg', 'A']], $this->imported );
        $this->assertSame( ['file-assets::img/a.jpg'], $result['fileIds'] );
    }


    public function testBardTableHeaderColumnAndSetextLines(): void
    {
        $cell = fn( string $type, string $text ) => ['type' => $type, 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
        $table = fn( array ...$rows ) => ['type' => 'doc', 'content' => [['type' => 'table', 'content' => array_map( fn( $row ) => ['type' => 'tableRow', 'content' => $row], $rows )]]];

        $this->assertSame( [['table', ['title' => '', 'header' => 'col', 'table' => [['A', '1'], ['B', '2']]]]], $this->data( $this->content()->elements(
            $table( [$cell( 'tableHeader', 'A' ), $cell( 'tableCell', '1' )], [$cell( 'tableHeader', 'B' ), $cell( 'tableCell', '2' )] )
        ) ) );
        $this->assertSame( [['table', ['title' => '', 'header' => 'row+col', 'table' => [['', 'X'], ['B', '2']]]]], $this->data( $this->content()->elements(
            $table( [$cell( 'tableHeader', '' ), $cell( 'tableHeader', 'X' )], [$cell( 'tableHeader', 'B' ), $cell( 'tableCell', '2' )] )
        ) ) );

        // "===" after a line break would make the line before a heading
        $result = $this->content()->elements( ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Title'], ['type' => 'hardBreak'], ['type' => 'text', 'text' => '==='],
        ]]]] );
        $this->assertStringNotContainsString( '<h1>', Str::markdown( $this->data( $result )[0][1]['text'] ) );
    }


    public function testBardInlineImages(): void
    {
        $warnings = [];
        $content = $this->content( $warnings );

        $result = $content->elements( ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'Before'],
                ['type' => 'image', 'attrs' => ['src' => 'asset::assets::img/a.jpg', 'alt' => 'A']],
                ['type' => 'text', 'text' => 'After'],
            ]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Next']]],
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'image', 'attrs' => ['src' => 'img/b.jpg']]]]]],
            ]],
        ]] );

        // images in paragraphs split the text, the text after the image is merged with the following paragraphs
        $this->assertSame( [
            ['text', ['text' => 'Before']],
            ['image', 'file-assets::img/a.jpg'],
            ['text', ['text' => "After\n\nNext\n\n-"]],
        ], $this->data( $result ) );
        $this->assertArrayHasKey( 'bard:image', $warnings );
    }


    public function testBardSuperscriptAndSubscript(): void
    {
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'E = mc'],
            ['type' => 'text', 'text' => '2', 'marks' => [['type' => 'superscript']]],
            ['type' => 'text', 'text' => ' and H'],
            ['type' => 'text', 'text' => '2', 'marks' => [['type' => 'subscript']]],
            ['type' => 'text', 'text' => 'O'],
        ]]] );

        $this->assertSame( [['html', ['text' => '<p>E = mc<sup>2</sup> and H<sub>2</sub>O</p>']]], $this->data( $result ) );

        // tags in the text are escaped and don't make it HTML
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Use <sup> tags']]]] );

        $this->assertSame( 'text', $result['elements'][0]['type'] ?? null );
    }


    public function testBardAndPlainTextEscapeEntities(): void
    {
        // entity-like text isn't decoded when the Markdown is rendered, other ampersands are kept
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '&copy; &#169; & x']]]] );

        $this->assertSame( [['text', ['text' => '\\&copy; \\&#169; & x']]], $this->data( $result ) );
        $this->assertSame( 'A \\&amp; B', Markdown::plain( 'A &amp; B' ) );
    }


    public function testBardDestinationKeepsEntitiesAndBackslashes(): void
    {
        // entities and backslash escapes in link destinations are decoded when the Markdown is rendered
        $this->assertSame( '<x?a&amp;copy;=1&b=2>', Bard::destination( 'x?a&copy;=1&b=2' ) );
        $this->assertSame( '<a\\\\*b%20c>', Bard::destination( 'a\\*b c' ) );
        $this->assertStringContainsString( 'href="x?a&amp;copy;=1&amp;b=2"', Str::markdown( '[a](' . Bard::destination( 'x?a&copy;=1&b=2' ) . ')' ) );
        // line breaks would end the link destination, other control characters are encoded
        $this->assertSame( '<a/b%01c>', Bard::destination( "a/\r\nb\x01c\t" ) );
        $this->assertStringContainsString( 'href="a/b"', Str::markdown( '[a](' . Bard::destination( "a/\nb" ) . ')' ) );
    }


    public function testBardHardBreaksInHeadingsOfQuotes(): void
    {
        // line breaks would split the heading, so they are spaces
        $result = $this->content()->elements( [['type' => 'blockquote', 'content' => [['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [
            ['type' => 'text', 'text' => 'A'], ['type' => 'hardBreak'], ['type' => 'text', 'text' => 'B'],
        ]]]]] );

        $this->assertSame( [['text', ['text' => '> ### A B']]], $this->data( $result ) );
    }


    public function testBardHeadingsOfQuotesEndingWithHash(): void
    {
        // "#" at the end of the heading would be its closing sequence and removed when the Markdown is rendered
        $result = $this->content()->elements( [['type' => 'blockquote', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Issue #']]],
            ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [['type' => 'text', 'text' => '##']]],
            ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [['type' => 'text', 'text' => 'C#']]],
        ]]] );

        $this->assertSame( [['text', ['text' => "> ## Issue \\#\n>\n> ### \\##\n>\n> ### C#"]]], $this->data( $result ) );
        $this->assertStringContainsString( '<h2>Issue #</h2>', Str::markdown( (string) ( $result['elements'][0]['data']['text'] ?? '' ) ) );
    }


    public function testBardMarksWithHtml(): void
    {
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Under', 'marks' => [['type' => 'underline']]],
            ['type' => 'text', 'text' => ' '],
            ['type' => 'text', 'text' => 'small', 'marks' => [['type' => 'small']]],
            ['type' => 'text', 'text' => ' '],
            ['type' => 'text', 'text' => 'new', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com/', 'target' => '_blank', 'title' => 'Ex']]]],
        ]]] );

        $html = (string) ( $result['elements'][0]['data']['text'] ?? '' );

        $this->assertSame( 'html', $result['elements'][0]['type'] ?? null );
        $this->assertStringContainsString( '<u>Under</u> <small>small</small>', $html );
        $this->assertStringContainsString( 'href="https://example.com/"', $html );
        $this->assertStringContainsString( 'target="_blank"', $html );
        $this->assertStringContainsString( 'title="Ex"', $html );

        // link types like "nofollow" need HTML links and are kept by the sanitizer
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Ad', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://shop.test/', 'rel' => 'Sponsored  nofollow']]]],
        ]]] );

        $this->assertSame( 'html', $result['elements'][0]['type'] ?? null );
        $this->assertStringContainsString( '<a href="https://shop.test/" rel="sponsored nofollow">Ad</a>', (string) ( $result['elements'][0]['data']['text'] ?? '' ) );

        // links in the same window keep their title in Markdown
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'About', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'entry::about', 'title' => 'Say "hi"']]]],
        ]]] );

        $this->assertSame( [['text', ['text' => '[About](</about> "Say \\"hi\\"")']]], $this->data( $result ) );
    }


    public function testBardCodeIsntHtml(): void
    {
        // tags in code are shown as they are, so the text isn't converted to HTML
        $this->assertFalse( Bard::hasHtml( 'Use `<strong>` or ``a`<em>`b`` tags' ) );
        $this->assertFalse( Bard::hasHtml( "```html\n<strong>x</strong>\n```\n\nText" ) );
        $this->assertFalse( Bard::hasHtml( "- Item\n\n  ~~~\n  <em>x</em>\n  ~~~\n" ) );
        $this->assertFalse( Bard::hasHtml( "```\n<em>unclosed" ) );
        $this->assertTrue( Bard::hasHtml( '```code``` H<sub>2</sub>O' ) );
        $this->assertTrue( Bard::hasHtml( 'A `b` <a href="x">link</a>' ) );

        $this->assertSame( 'text', Bard::element( 'Use `<strong>` tags' )['type'] );
    }


    public function testBardInline(): void
    {
        $result = $this->content()->elements( [
            ['type' => 'text', 'text' => 'Bold', 'marks' => [['type' => 'bold']]],
            ['type' => 'hardBreak'],
            ['type' => 'text', 'text' => 'text'],
        ] );

        $this->assertSame( [['text', ['text' => "**Bold**  \ntext"]]], $this->data( $result ) );
    }


    public function testBardMarkSpacesAndAdjacentMarks(): void
    {
        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'A '],
            ['type' => 'text', 'text' => ' bold ', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => 'both', 'marks' => [['type' => 'bold'], ['type' => 'italic']]],
            ['type' => 'text', 'text' => 'again ', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => 'end'],
        ]]] );

        // spaces are moved outside the marks and marks of adjacent text stay open
        $this->assertSame( [['text', ['text' => 'A  **bold *both*again** end']]], $this->data( $result ) );

        $result = $this->content()->elements( [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'one', 'marks' => [['type' => 'italic']]],
            ['type' => 'text', 'text' => 'two', 'marks' => [['type' => 'italic'], ['type' => 'bold']]],
            ['type' => 'text', 'text' => 'three', 'marks' => [['type' => 'bold']]],
        ]]] );

        // marks directly following closed marks use HTML because Markdown would join their syntax
        $this->assertSame( 'html', $result['elements'][0]['type'] ?? null );
        $this->assertStringContainsString( '<em>one<strong>two</strong></em><strong>three</strong>', (string) ( $result['elements'][0]['data']['text'] ?? '' ) );
    }


    public function testBardNestedCodeFence(): void
    {
        $result = $this->content()->elements( [['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [
            ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => "a\n````\nb"]]],
        ]]]]] );

        $this->assertSame( [['text', ['text' => "- `````\n  a\n  ````\n  b\n  `````"]]], $this->data( $result ) );
    }


    public function testHtmlAndMarkdownReferences(): void
    {
        $result = $this->content()->elements( '<p><a href="statamic://entry::about">About</a> <a href="statamic://entry::missing">Gone</a></p>' );
        $html = (string) ( $result['elements'][0]['data']['text'] ?? '' );

        $this->assertStringContainsString( '<a href="/about">About</a>', $html );
        $this->assertStringContainsString( 'Gone', $html );
        $this->assertStringNotContainsString( 'statamic://', $html );

        $result = $this->content()->elements( 'See [About](statamic://entry::about) and [Gone](statamic://entry::missing)' );

        $this->assertSame( [['text', ['text' => 'See [About](</about>) and Gone']]], $this->data( $result ) );
    }


    public function testMarkdownReferencesWithBracketsAndTitles(): void
    {
        // link texts with nested or escaped brackets and titles in single quotes or parentheses or with escaped quotes
        $result = $this->content()->elements( "See [Read [PDF]](statamic://entry::about) [a \\] b](statamic://entry::about \"x \\\"y\\\"\") "
            . "[c](statamic://entry::about 'T') [d](statamic://entry::about (T)) [Gone [x]](statamic://entry::missing)" );

        $this->assertSame( [['text', ['text' => "See [Read [PDF]](</about>) [a \\] b](</about> \"x \\\"y\\\"\") "
            . "[c](</about> 'T') [d](</about> (T)) Gone [x]"]]], $this->data( $result ) );
    }


    public function testMarkdownReferencesAfterBackslashesInCodeAndInDeeplyNestedBrackets(): void
    {
        // an even number of backslashes doesn't escape the bracket, links in code spans and fenced code are text only
        $result = $this->content()->elements( "\\\\[a](statamic://entry::about) \\[b](statamic://entry::about) `[c](statamic://entry::about)` "
            . "``x ` [d](statamic://entry::about)`` [Read [the [PDF]]](statamic://entry::about)\n\n```\n[e](statamic://entry::about)\n```" );

        $this->assertSame( [['text', ['text' => "\\\\[a](</about>) \\[b](statamic://entry::about) `[c](statamic://entry::about)` "
            . "``x ` [d](statamic://entry::about)`` [Read [the [PDF]]](</about>)\n\n```\n[e](statamic://entry::about)\n```"]]], $this->data( $result ) );
    }


    public function testMarkdownReferenceDefinitions(): void
    {
        // definitions of entries are resolved, the ones of missing entries are dropped and the ones in code are kept
        $text = "See [About][a], [Gone][g] and [Doc][d]\n\n[a]: <statamic://entry::about> \"Title\"\n [g]: statamic://entry::missing\n"
            . "[d]:\n  statamic://entry::about (T)\n\n```\n[c]: statamic://entry::about\n```\n\n`[e]: statamic://entry::about`";
        $result = $this->content()->elements( $text );

        $this->assertSame( [['text', ['text' => "See [About][a], [Gone][g] and [Doc][d]\n\n[a]: </about> \"Title\"\n\n"
            . "[d]: </about> (T)\n\n```\n[c]: statamic://entry::about\n```\n\n`[e]: statamic://entry::about`"]]], $this->data( $result ) );

        $html = Str::markdown( "[About][a]\n\n[a]: </about> \"Title\"" );
        $this->assertStringContainsString( '<a href="/about" title="Title">About</a>', $html );
    }


    public function testHtmlReferencesWithGreaterThanSignsInAttributes(): void
    {
        // a ">" in quoted attribute values doesn't end the link tag
        $result = $this->content()->elements( '<p><a title="1 > 0" href="statamic://entry::about">About</a> <a href="statamic://entry::missing" title="a > b">Gone</a></p>' );
        $html = (string) ( $result['elements'][0]['data']['text'] ?? '' );

        $this->assertStringContainsString( '<a title="1 &gt; 0" href="/about">About</a>', $html );
        $this->assertStringContainsString( 'Gone', $html );
        $this->assertStringNotContainsString( 'statamic://', $html );
    }


    public function testHtmlReferencesWithUnclosedLinksInLinearTime(): void
    {
        // many link tags without closing ones after the last "</a>" don't make the search for the link text slow
        $references = new \ReflectionMethod( Content::class, 'references' );
        $unclosed = str_repeat( '<a href="statamic://entry::about">t ', 20000 );

        $start = microtime( true );
        $text = $references->invoke( $this->content(), '<a href="statamic://entry::about">About</a> <a href="statamic://entry::missing">Gone</a> ' . $unclosed );

        $this->assertLessThan( 1, microtime( true ) - $start );
        $this->assertSame( '<a href="/about">About</a> Gone ' . $unclosed, $text );
        $this->assertSame( '<a href="statamic://entry::about">x', $references->invoke( $this->content(), '<a href="statamic://entry::about">x' ) );
    }


    public function testBlueprintContainers(): void
    {
        $this->blueprint( 'pages', 'hidden', ['image' => 'hidden'], ['hide' => true, 'order' => 1] );
        $this->blueprint( 'pages', 'special', ['image' => 'special'] );
        $this->blueprint( 'pages', 'page', ['hero' => 'images', 'image' => 'photos'], ['order' => 2] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );

        // entries without or with unknown blueprint use the first ordered blueprint which isn't hidden
        $this->assertEquals( ['hero' => 'images', 'image' => 'photos'], $reader->blueprints->get( (object) ['collection' => 'pages', 'blueprint' => null] )['containers'] );
        $this->assertEquals( ['hero' => 'images', 'image' => 'photos'], $reader->blueprints->get( (object) ['collection' => 'pages', 'blueprint' => 'unknown'] )['containers'] );
        $this->assertEquals( ['image' => 'special'], $reader->blueprints->get( (object) ['collection' => 'pages', 'blueprint' => 'special'] )['containers'] );
        $this->assertEquals( ['image' => 'hidden'], $reader->blueprints->get( (object) ['collection' => 'pages', 'blueprint' => 'hidden'] )['containers'] );
        // older versions of the Eloquent driver store the blueprint in the data
        $this->assertEquals( ['image' => 'special'], $reader->blueprints->get( (object) ['collection' => 'pages', 'blueprint' => null, 'data' => ['blueprint' => 'special']] )['containers'] );
        // the data already decoded by the caller is used instead of the data of the entry
        $this->assertEquals( ['image' => 'special'], $reader->blueprints->get( (object) ['collection' => 'pages', 'data' => '{}'], ['blueprint' => 'special'] )['containers'] );
        $this->assertSame( [], $reader->blueprints->get( (object) ['collection' => 'news'] )['containers'] );

        $content = $this->content()->blueprint( ['containers' => ['hero' => 'images', 'image' => 'photos']] );
        $data = ['hero' => 'a.jpg', 'blocks' => [['type' => 'image', 'image' => 'b.jpg'], ['type' => 'gallery', 'images' => ['c.jpg']]]];

        $this->assertSame( ['images::a.jpg', 'photos::b.jpg', 'assets::c.jpg'], $content->assets( $data ) );
        $this->assertSame( [['image', 'file-photos::b.jpg'], ['image', 'file-assets::c.jpg']], array_map(
            fn( $el ) => [$el['type'] ?? null, $el['data']['file']['id'] ?? null], $content->elements( $data['blocks'] )['elements']
        ) );
    }


    public function testBlueprintTexts(): void
    {
        $this->blueprint( 'pages', 'page', [
            'body' => ['type' => 'markdown', 'automatic_line_breaks' => false, 'automatic_links' => true],
            'intro' => ['type' => 'textarea'],
            'blocks' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => ['text' => ['fields' => [['handle' => 'text', 'field' => ['type' => 'markdown']]]]]]]],
            'image' => 'images',
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );
        $entry = (object) ['collection' => 'pages', 'blueprint' => null];

        $this->assertEquals( [
            'body' => ['type' => 'markdown', 'breaks' => false, 'links' => true, 'escape' => false, 'smart' => false, 'antlers' => false],
            'intro' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'text.text' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'text' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ], $reader->blueprints->get( $entry )['texts'] );
        $this->assertEquals( ['image' => 'images'], $reader->blueprints->get( $entry )['containers'] );
    }


    public function testBlueprintFieldsets(): void
    {
        $this->fieldset( 'common', [
            ['handle' => 'body', 'field' => ['type' => 'markdown', 'automatic_links' => true]],
            ['handle' => 'image', 'field' => ['type' => 'assets', 'container' => 'media', 'max_files' => 1]],
            ['import' => 'seo', 'prefix' => 'seo_'],
        ] );
        $this->fieldset( 'seo', [['handle' => 'note', 'field' => ['type' => 'textarea', 'antlers' => true]]] );
        $this->blueprint( 'pages', 'page', [
            ['import' => 'common', 'prefix' => 'x_'],
            ['handle' => 'intro', 'field' => 'common.body', 'config' => ['automatic_line_breaks' => false]],
            ['handle' => 'note', 'field' => 'common.seo_note'],
            ['handle' => 'gone', 'field' => 'common.gone'],
            'links' => ['type' => 'grid', 'fields' => [['handle' => 'url', 'field' => ['type' => 'text']]]],
            'blocks' => ['type' => 'replicator', 'sets' => [
                'quote' => ['fields' => [['handle' => 'text', 'field' => ['type' => 'textarea']], ['handle' => 'image', 'field' => ['type' => 'assets', 'container' => 'quotes']]]],
                'promo' => ['fields' => [['handle' => 'clip', 'field' => ['type' => 'video']], ['handle' => 'target', 'field' => ['type' => 'link']],
                    ['handle' => 'global', 'field' => ['type' => 'link', 'select_across_sites' => true]], ['handle' => 'points', 'field' => ['type' => 'list']], ['handle' => 'facts', 'field' => ['type' => 'array', 'keys' => ['size' => 'Size', 'age' => '']]],
                    ['handle' => 'specs', 'field' => ['type' => 'array', 'key_header' => 'Spec', 'value_header' => 'Value', 'keys' => [['key' => 'cpu', 'value' => 'CPU']]]],
                    ['handle' => 'address', 'field' => ['type' => 'array', 'mode' => 'keyed', 'key_header' => 'Ignored']]]],
                'article' => ['fields' => [['handle' => 'text', 'field' => ['type' => 'markdown', 'escape_markup' => true, 'smartypants' => true]], ['import' => 'seo']]],
            ]],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );
        $entry = (object) ['collection' => 'pages', 'blueprint' => 'page'];

        $this->assertEquals( [
            'x_body' => ['type' => 'markdown', 'breaks' => true, 'links' => true, 'escape' => false, 'smart' => false, 'antlers' => false],
            'x_seo_note' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => true],
            'intro' => ['type' => 'markdown', 'breaks' => false, 'links' => true, 'escape' => false, 'smart' => false, 'antlers' => false],
            'note' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => true],
            'url' => ['type' => 'text', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'quote.text' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'article.text' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => true, 'smart' => true, 'antlers' => false],
            'article.note' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => true],
            'text' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ], $reader->blueprints->get( $entry )['texts'] );
        $this->assertEquals( ['x_image' => 'media', 'quote.image' => 'quotes', 'image' => 'quotes'], $reader->blueprints->get( $entry )['containers'] );
        $this->assertSame( ['links' => true], $reader->blueprints->get( $entry )['grids'] );
        $this->assertSame( ['promo.clip' => true, 'clip' => true], $reader->blueprints->get( $entry )['videos'] );
        $this->assertSame( ['promo.target' => true, 'promo.global' => true, 'target' => true, 'global' => true], $reader->blueprints->get( $entry )['links'] );
        // Link fields selecting entries across sites aren't localized
        $this->assertSame( ['promo.target' => false, 'promo.global' => true, 'target' => false, 'global' => true], $reader->blueprints->get( $entry )['across'] );
        $this->assertSame( ['promo.points' => true, 'points' => true], $reader->blueprints->get( $entry )['lists'] );
        // keys are configured as map or as list of key/value pairs, the column headers are only used in the dynamic mode
        $this->assertSame( [
            'promo.facts' => ['labels' => ['size' => 'Size'], 'headers' => ['', '']],
            'promo.specs' => ['labels' => ['cpu' => 'CPU'], 'headers' => ['Spec', 'Value']],
            'promo.address' => ['labels' => [], 'headers' => ['', '']],
            'facts' => ['labels' => ['size' => 'Size'], 'headers' => ['', '']],
            'specs' => ['labels' => ['cpu' => 'CPU'], 'headers' => ['Spec', 'Value']],
            'address' => ['labels' => [], 'headers' => ['', '']],
        ], $reader->blueprints->get( $entry )['arrays'] );
        $this->assertSame( ['x_image'], $reader->blueprints->get( $entry )['images'] );
    }


    public function testBlueprintFieldsInRowsDontOverrideTopLevelFields(): void
    {
        $this->blueprint( 'pages', 'page', [
            'rows' => ['type' => 'grid', 'fields' => [
                ['handle' => 'body', 'field' => ['type' => 'markdown', 'automatic_line_breaks' => false]],
                ['handle' => 'image', 'field' => ['type' => 'assets', 'container' => 'rows', 'max_files' => 1]],
                ['handle' => 'title', 'field' => ['type' => 'link']],
            ]],
            'body' => ['type' => 'markdown', 'automatic_links' => true],
            'image' => ['type' => 'assets', 'container' => 'media'],
            'title' => ['type' => 'text'],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );
        $fields = $reader->blueprints->get( (object) ['collection' => 'pages', 'blueprint' => 'page'] );

        $this->assertEquals( ['type' => 'markdown', 'breaks' => true, 'links' => true, 'escape' => false, 'smart' => false, 'antlers' => false], $fields['texts']['body'] );
        $this->assertSame( ['type' => 'text'], array_intersect_key( $fields['texts']['title'], ['type' => 1] ) );
        $this->assertSame( ['image' => 'media'], $fields['containers'] );
        $this->assertSame( [], $fields['links'] );
        $this->assertSame( [], $fields['images'] );
    }


    public function testSetFieldSettings(): void
    {
        $content = $this->content()->blueprint( ['texts' => [
            'quote.text' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'article.text' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'text' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ], 'containers' => ['quote.image' => 'quotes', 'image' => 'other']] );

        $this->assertSame( [
            ['text', ['text' => '> \\*a\\* https\\://example.com' . "\n>\n" . '> -- *A \\*B\\**']],
            ['text', ['text' => '*a*']],
        ], $this->data( $content->elements( [
            ['type' => 'quote', 'text' => '*a* https://example.com', 'cite' => 'A *B*'],
            ['type' => 'article', 'text' => '*a*'],
        ] ) ) );
        $this->assertSame( ['quotes::q.jpg', 'other::o.jpg'], $content->assets( ['blocks' => [['type' => 'quote', 'image' => 'q.jpg'], ['type' => 'other', 'image' => 'o.jpg']]] ) );
    }


    public function testMarkdownHtmlBlocks(): void
    {
        $text = "<div>\nSee https://x.com\nnext\n</div>\n\nText https://y.com\nmore\n\n<!-- a\nhttps://c.com -->\nAfter https://z.com";
        $content = $this->content()->blueprint( ['texts' => ['body' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false]]] );
        $html = json_encode( $this->data( $content->elements( $text, 'body' ) ) );

        // URLs and line breaks in HTML blocks are unchanged, the backslashes would be shown
        $this->assertStringNotContainsString( 'https\\\\:', (string) $html );
        $this->assertStringContainsString( 'See https:\\/\\/x.com\\nnext', (string) $html );
        $this->assertStringContainsString( 'Text https:\\/\\/y.com<br', (string) $html );
        $this->assertStringNotContainsString( '<a ', (string) $html );
    }


    public function testMarkdownWithHtmlRemovesUnsafeLinks(): void
    {
        $html = (string) Markdown::toHtml( '<b>Bold</b> [a](javascript:alert(1)) [b](/ok)', ['type' => 'markdown'] );

        $this->assertStringContainsString( '<b>Bold</b>', $html );
        $this->assertStringContainsString( '<a href="/ok">b</a>', $html );
        $this->assertStringNotContainsString( 'javascript:', $html );
    }


    public function testMarkdownNestingIsLimited(): void
    {
        // deeply nested blocks take superlinear time, deeper levels are rendered as text
        $html = (string) Markdown::toHtml( str_repeat( '> ', 100 ) . 'x <b>y</b>', ['type' => 'markdown'] );
        $ext = (string) Markdown::toHtml( str_repeat( '> ', 100 ) . "x [^1]\n\n[^1]: Note", ['type' => 'markdown'] );

        $this->assertSame( 25, substr_count( $html, '<blockquote>' ) );
        $this->assertSame( 25, substr_count( $ext, '<blockquote>' ) );
        $this->assertStringContainsString( '<b>y</b>', $html );
    }


    public function testMarkdownStatamicExtensions(): void
    {
        $result = $this->data( $this->content()->elements( "Text[^1] and more\n\n[^1]: The note", 'body' ) );
        $this->assertSame( 'html', $result[0][0] ?? null );
        $this->assertStringNotContainsString( '[^1]', (string) json_encode( $result ) );
        $this->assertStringContainsString( 'The note', (string) json_encode( $result ) );

        $result = $this->data( $this->content()->elements( "## Title {.lead}\n\nText", 'body' ) );
        $this->assertStringNotContainsString( '{.lead}', (string) json_encode( $result ) );
        $this->assertStringContainsString( 'Title', (string) json_encode( $result ) );

        $result = $this->data( $this->content()->elements( "Term\n: Definition", 'body' ) );
        $this->assertStringNotContainsString( ': Definition', (string) json_encode( $result ) );

        $content = $this->content()->blueprint( ['texts' => ['body' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => true, 'antlers' => false]]] );
        $this->assertStringContainsString( '“a”', (string) json_encode( $this->data( $content->elements( '"a" -- b', 'body' ) ), JSON_UNESCAPED_UNICODE ) );
    }


    public function testMarkdownEscapeMarkup(): void
    {
        $content = $this->content()->blueprint( ['texts' => ['body' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => true, 'smart' => false, 'antlers' => false]]] );
        $result = $this->data( $content->elements( "<div>A <b>x</b> `<i>` <https://a.example></div>", 'body' ) );

        $this->assertSame( [['text', ['text' => '\\<div>A \\<b>x\\</b> `<i>` <https://a.example>\\</div>']]], $result );
        $this->assertStringContainsString( '&lt;div&gt;A &lt;b&gt;x&lt;/b&gt; <code>&lt;i&gt;</code>', Str::markdown( $result[0][1]['text'] ) );
    }


    public function testMarkdownEscapeMarkupOfTagsSpanningLinesAndComments(): void
    {
        // tags spanning several lines and comments are shown as text, escaped tags, autolinks and other "<" are kept
        $md = Markdown::convert( "Text <!-- c --> \\<i> <a@b.example> 1 < 2\n<div\nclass=x>hi</div>", false, true, true );

        $this->assertSame( "Text \\<!-- c --> \\<i> <a@b.example> 1 < 2\n\\<div\nclass=x>hi\\</div>", $md );
        $this->assertStringContainsString( 'hi&lt;/div&gt;', Str::markdown( $md, ['html_input' => 'strip'] ) );
    }


    public function testMarkdownEscapeMarkupKeepsLinkDestinationsInAngleBrackets(): void
    {
        // "[a](\\</p q>)" wouldn't be a link, Statamic links to "/p%20q"
        $md = Markdown::convert( '[a](</p q>) <b>', false, true, true );

        $this->assertSame( '[a](</p q>) \\<b>', $md );
        $this->assertStringContainsString( '<a href="/p%20q">a</a>', Str::markdown( $md, ['html_input' => 'escape'] ) );
    }


    public function testMarkdownEscapeMarkupKeepsCodeSpansSpanningLines(): void
    {
        // the code span continues in the next lines of the paragraph and line breaks within aren't hard breaks
        $md = Markdown::convert( "x `a\nb\n<b>` <i>\n\n` <c>", true, true, true );

        $this->assertSame( "x `a\nb\n<b>` \\<i>\n\n` \\<c>", $md );
        $this->assertStringContainsString( '<code>a b &lt;b&gt;</code> &lt;i&gt;', Str::markdown( $md, ['html_input' => 'escape'] ) );
    }


    public function testMarkdownCodeSpansContinueAfterLinesWhichCantInterruptParagraphs(): void
    {
        // ordered lists not starting at 1 and lines indented by four spaces don't interrupt the paragraph
        $this->assertSame( "see `www.a.test\n2. b` end", Markdown::convert( "see `www.a.test\n2. b` end", false, false ) );
        $this->assertSame( "see `www.a.test\n    > b` end", Markdown::convert( "see `www.a.test\n    > b` end", false, false ) );

        // also within list items, so the markup in the code span isn't escaped, but less indented items end them
        $this->assertSame( "- a `<b>\n  2. y` c", Markdown::convert( "- a `<b>\n  2. y` c", false, true, true ) );
        $this->assertSame( "1. a `\\<b>\n2. y` c", Markdown::convert( "1. a `<b>\n2. y` c", false, true, true ) );
    }


    public function testMarkdownEscapeMarkupKeepsLinkDestinationsOnTheNextLine(): void
    {
        // the destination in angle brackets can start on the line after the link text or the reference label
        $this->assertSame( "[x](\n<a b>)", Markdown::convert( "[x](\n<a b>)", false, true, true ) );
        $this->assertSame( "[x]:\n<a b>\n\n[x]", Markdown::convert( "[x]:\n<a b>\n\n[x]", false, true, true ) );
        $this->assertStringContainsString( '<a href="a%20b">x</a>', Str::markdown( Markdown::convert( "[x](\n<a b>)", false, true, true ), ['html_input' => 'escape'] ) );
    }


    public function testMarkdownEscapeMarkupEscapesTagsAfterBracketsWhichArentLinks(): void
    {
        // tags are only destinations if a title or the closing parenthesis or the end of the definition follows
        $this->assertSame( "see [x](\n\\<b>bold\\</b> text", Markdown::convert( "see [x](\n<b>bold</b> text", false, true, true ) );
        $this->assertSame( "see [x](\\<b>bold\\</b> text", Markdown::convert( "see [x](<b>bold</b> text", false, true, true ) );
        $this->assertSame( "[x]: \\<b> text\n\n[x]", Markdown::convert( "[x]: <b> text\n\n[x]", false, true, true ) );
        $this->assertSame( "[x](<a b> \"t\") [y](\n<c>\n'u')\n\n[z]: <d> (v)", Markdown::convert( "[x](<a b> \"t\") [y](\n<c>\n'u')\n\n[z]: <d> (v)", false, true, true ) );
    }


    public function testMarkdownEscapeMarkupKeepsDefinitionsOnlyAtTheStartOfParagraphs(): void
    {
        // definitions can't interrupt a paragraph, so the tags after their labels are tags then
        $this->assertSame( "Some text\n[x]: \\<b>", Markdown::convert( "Some text\n[x]: <b>", false, true, true ) );
        $this->assertSame( "Some text\n[x]:\n\\<b>", Markdown::convert( "Some text\n[x]:\n<b>", false, true, true ) );
        $this->assertSame( "> a\n> [x]: \\<b>", Markdown::convert( "> a\n> [x]: <b>", false, true, true ) );
        // but they can follow other definitions, blocks ending the paragraph and start a paragraph in blockquotes
        $this->assertSame( "[a]: /u\n[x]: <b>\n[y]:\n<c>", Markdown::convert( "[a]: /u\n[x]: <b>\n[y]:\n<c>", false, true, true ) );
        $this->assertSame( "# H\n[x]: <b>", Markdown::convert( "# H\n[x]: <b>", false, true, true ) );
        $this->assertSame( "> [x]: <b>\n>\n> [y]:\n> <c>", Markdown::convert( "> [x]: <b>\n>\n> [y]:\n> <c>", false, true, true ) );
        $this->assertSame( "<blockquote>\n</blockquote>\n", Str::markdown( "> [x]: <b>\n>\n> [y]:\n> <c>" ) );
    }


    public function testMarkdownCodeSpansDontContinueInOtherBlocks(): void
    {
        // blockquotes, headings, list items and thematic breaks end the paragraph and the code span within
        $this->assertSame( "x `a  \n> \\<i>` b", Markdown::convert( "x `a\n> <i>` b", true, true, true ) );
        $this->assertSame( "x `a  \n# \\<i>` b", Markdown::convert( "x `a\n# <i>` b", true, true, true ) );
        $this->assertSame( "x `a\n- https\\://a.example `", Markdown::convert( "x `a\n- https://a.example `", false, false ) );
        $this->assertSame( "x `a\n---\n\\<i>` b", Markdown::convert( "x `a\n---\n<i>` b", false, true, true ) );
        $this->assertStringContainsString( '<h1>&lt;i&gt;` b</h1>', Str::markdown( Markdown::convert( "x `a\n# <i>` b", true, true, true ), ['html_input' => 'escape'] ) );
    }


    public function testMarkdownEscapeMarkupKeepsDestinationsOfReferencesAndAfterWhitespace(): void
    {
        // reference definitions and whitespace after "](" enclose link destinations, an escaped bracket doesn't
        $this->assertSame( "[d]: <https://x.y/a b>\n\n[x][d] \\<b>", Markdown::convert( "[d]: <https://x.y/a b>\n\n[x][d] <b>", false, true, true ) );
        $this->assertSame( '[a]( <b>) \\<i>', Markdown::convert( '[a]( <b>) <i>', false, true, true ) );
        $this->assertSame( '[a\\](\\<b>x\\</b>', Markdown::convert( '[a\\](<b>x</b>', false, true, true ) );
        $this->assertStringContainsString( '<a href="https://x.y/a%20b">x</a>', Str::markdown( Markdown::convert( "[d]: <https://x.y/a b>\n\n[x][d]", false, true, true ) ) );
    }


    public function testMarkdownEscapeMarkupKeepsDestinationsBeforeTitlesWithEscapes(): void
    {
        // titles can contain escaped quotes and parentheses
        $this->assertSame( '[x](<a> "say \\"hi\\"")', Markdown::convert( '[x](<a> "say \\"hi\\"")', false, true, true ) );
        $this->assertSame( "[x](<a> 'it\\'s') [y](<b> (a\\)b))", Markdown::convert( "[x](<a> 'it\\'s') [y](<b> (a\\)b))", false, true, true ) );
        $this->assertStringContainsString( '<a href="a" title="say &quot;hi&quot;">x</a>', Str::markdown( Markdown::convert( '[x](<a> "say \\"hi\\"")', false, true, true ) ) );
    }


    public function testMarkdownEscapeMarkupNeedsLinkTextsForDestinations(): void
    {
        // "](" without an unescaped "[" before isn't the end of a link text, nested and escaped brackets can be in the text
        $this->assertSame( '\\[x](\\<b>) and a](\\<i>)', Markdown::convert( '\\[x](<b>) and a](<i>)', false, true, true ) );
        $this->assertSame( '[a [b] \\[c](<d>)', Markdown::convert( '[a [b] \\[c](<d>)', false, true, true ) );
        $this->assertSame( '\\\\[a](<b>) [a\\\\](<c>) [\\\\\\](\\<d>)', Markdown::convert( '\\\\[a](<b>) [a\\\\](<c>) [\\\\\\](<d>)', false, true, true ) );
    }


    public function testMarkdownEscapeMarkupFindsLinkTextsInLinearTime(): void
    {
        // many unclosed brackets before many tags don't make the search for the link text slow
        $start = microtime( true );
        $md = Markdown::convert( str_repeat( '[', 2000 ) . '](' . str_repeat( '<b>', 2000 ), true, false, true );

        $this->assertLessThan( 1, microtime( true ) - $start );
        $this->assertTrue( str_ends_with( $md, '](' . str_repeat( '\\<b>', 2000 ) ) );

        $start = microtime( true );
        Markdown::convert( str_repeat( '[', 5000 ) . str_repeat( '](<b>', 5000 ), true, false, true );

        $this->assertLessThan( 1, microtime( true ) - $start );

        // link texts spanning many lines and many backticks without closing ones don't make it slow either
        $start = microtime( true );
        Markdown::convert( str_repeat( "[a\n", 3000 ) . str_repeat( "b](<c d>)\n", 3000 ), true, false, true );
        Markdown::convert( implode( ' ', array_map( fn( $num ) => str_repeat( '`', $num % 100 + 1 ), range( 1, 5000 ) ) ) . ' [a](<b>)', true, false, true );

        $this->assertLessThan( 1, microtime( true ) - $start );
    }


    public function testMarkdownEscapeMarkupFindsLinkTextsAcrossLines(): void
    {
        // link texts can span several lines of the paragraph before the destination
        $this->assertSame( "[foo\nbar](<http://x y>)", Markdown::convert( "[foo\nbar](<http://x y>)", false, true, true ) );
        $this->assertSame( "[a [b] c\nd](<http://e f>)", Markdown::convert( "[a [b] c\nd](<http://e f>)", false, true, true ) );
        $this->assertSame( "- [a\n  b](<c d>)", Markdown::convert( "- [a\n  b](<c d>)", false, true, true ) );
        // but not across paragraphs
        $this->assertSame( "[a\n\nb](\\<c>)", Markdown::convert( "[a\n\nb](<c>)", false, true, true ) );
        $this->assertStringContainsString( '<a href="http://x%20y">foo', Str::markdown( Markdown::convert( "[foo\nbar](<http://x y>)", false, true, true ), ['html_input' => 'escape'] ) );
    }


    public function testMarkdownEscapeMarkupSkipsBracketsInCodeSpans(): void
    {
        // brackets in code spans don't start or end link texts, also in code spans spanning several lines
        $this->assertSame( '`[` x](\\<y>) end', Markdown::convert( '`[` x](<y>) end', false, true, true ) );
        $this->assertSame( "x\n``[\n`` y](\\<z>)", Markdown::convert( "x\n``[\n`` y](<z>)", false, true, true ) );
        $this->assertSame( '[a `]` b](<c d>) ` [x](<y>)', Markdown::convert( '[a `]` b](<c d>) ` [x](<y>)', false, true, true ) );
        $this->assertStringContainsString( '&lt;y&gt;', Str::markdown( Markdown::convert( '`[` x](<y>) end', false, true, true ), ['html_input' => 'escape'] ) );
    }


    public function testMarkdownCodeSpansWithoutClosingBackticksInLinearTime(): void
    {
        // closing backticks are searched in the rest of the paragraph, which ends at blank lines and other blocks also within list items
        $this->assertSame( "`a\n`b  \n`c \\<b>", Markdown::convert( "`a\n`b\n`c <b>", true, false, true ) );
        $this->assertSame( "x `a  \n2. b  \n- c` \\<b>", Markdown::convert( "x `a\n2. b\n- c` <b>", true, false, true ) );
        $this->assertSame( "- x ``a \\<b>  \n  2. y  \n 3. z`` \\<i>", Markdown::convert( "- x ``a <b>\n  2. y\n 3. z`` <i>", true, false, true ) );
        $this->assertSame( "a `` b \\<i>  \n`c\n\n`` \\<d>", Markdown::convert( "a `` b <i>\n`c\n\n`` <d>", true, false, true ) );

        // many code spans continuing in the next line don't scan the rest of the paragraph again for each one
        $start = microtime( true );
        $md = Markdown::convert( str_repeat( "`a\n", 16000 ), true, false, false );

        $this->assertLessThan( 2, microtime( true ) - $start );
        $this->assertSame( str_repeat( "`a\n`a  \n", 7999 ) . "`a\n`a\n", $md );
    }


    public function testGridsAndAntlers(): void
    {
        $warnings = [];
        $content = $this->content( $warnings, fn( string $asset ) => $asset );
        $content->blueprint( ['grids' => ['links' => true, 'faq.rows' => true], 'texts' => ['body' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => true]]] );

        $this->assertSame( [], $content->elements( [['url' => 'https://a.example']], 'links' )['elements'] );
        $this->assertSame( [], $content->elements( [['id' => 'x1', 'label' => 'A']], 'other' )['elements'] );
        $content->elements( [['type' => 'faq', 'rows' => [['q' => 'Q']], 'text' => 'T']] );
        $content->elements( 'Hello {{ name }}', 'body' );

        $this->assertSame( ['grid:links', 'grid:other', 'grid:faq.rows', 'antlers:body'], array_keys( $warnings ) );
    }


    public function testTableFields(): void
    {
        $content = $this->content();
        $result = $this->data( $content->elements( [['cells' => ['*A*', "B\nC"]], ['cells' => ['1', null]]], 'body' ) );

        // the cells of Table fields are inline Markdown like rendered by the "markdown" modifier
        $this->assertSame( [['table', ['title' => '', 'header' => '', 'table' => [['*A*', 'B C'], ['1', '']]]]], $result );
        // URLs aren't linked
        $this->assertSame( [['https\\://example.com']], $content->elements( [['cells' => ['https://example.com']]], 'body' )['elements'][0]['data']['table'] ?? null );
        // the first row is the header if the "first_row_headers" field next to the table is set
        $this->assertSame( 'row', $content->content( ['body' => [['cells' => ['A']], ['cells' => ['1']]], 'first_row_headers' => true] )['elements'][0]['data']['header'] ?? null );
        $this->assertSame( 'row', $content->elements( [['type' => 'table', 'first_row_headers' => true, 'table' => [['cells' => ['A']], ['cells' => ['1']]]]] )['elements'][0]['data']['header'] ?? null );
        $this->assertSame( 'table', $content->elements( [['type' => 'table', 'table' => [['cells' => ['A']]]]] )['elements'][0]['type'] ?? null );
        $this->assertSame( [], $content->elements( [['cells' => ['', '']]], 'body' )['elements'] );
    }


    public function testSetsWithoutTextField(): void
    {
        $warnings = [];
        $content = $this->content( $warnings );
        $content->blueprint( ['texts' => ['hero.subtitle' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false]]] );

        $result = $this->data( $content->elements( [
            ['type' => 'hero', 'id' => 'h1', 'title' => 'Hero', 'subtitle' => 'Some *text*', 'style' => 'dark', 'image' => 'img/a.jpg'],
            ['type' => 'section', 'blocks' => [['type' => 'text', 'text' => 'Inner']]],
            ['type' => 'columns', 'left' => 'Left', 'right' => 'Right'],
            ['type' => 'spacer', 'id' => 's1'],
        ] ) );

        $this->assertSame( [
            ['heading', ['level' => 2, 'title' => 'Hero']],
            ['text', ['text' => 'Some *text*']],
            ['image', 'file-assets::img/a.jpg'],
            ['text', ['text' => 'Inner']],
        ], $result );
        // sets whose fields are unknown are reported, sets without fields aren't
        $this->assertSame( ['set:columns'], array_keys( $warnings ) );
    }


    public function testSetsWithTextAndOtherFields(): void
    {
        $content = $this->content();
        $content->blueprint( ['texts' => [
            'feature.button_text' => ['type' => 'text', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'feature.anchor' => ['type' => 'text', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'feature.notes' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ]] );

        $result = $this->data( $content->elements( [
            ['type' => 'feature', 'heading' => "Big\nNews", 'level' => 'h3', 'text' => 'Body', 'image' => 'img/a.jpg',
                'button_text' => 'Read more', 'anchor' => 'news', 'notes' => 'Plain', 'file' => 'docs/a b.pdf'],
            ['type' => 'hero', 'text' => '', 'title' => 'Hero'],
        ] ) );

        // all fields of the sets are imported in their order, Text fields only if they are named like text fields
        $this->assertSame( [
            ['heading', ['level' => 3, 'title' => 'Big News']],
            ['text', ['text' => 'Body']],
            ['image', 'file-assets::img/a.jpg'],
            ['text', ['text' => 'Plain']],
            ['file', ['file' => ['id' => 'file-assets::docs/a b.pdf', 'type' => 'file']]],
            ['heading', ['level' => 2, 'title' => 'Hero']],
        ], $result );

        // heading levels of Select fields like "h4" and line breaks in Bard headings
        $this->assertSame( 4, Bard::level( 'h4' ) );
        $this->assertSame( 2, Bard::level( 'big' ) );
        $this->assertSame( [['heading', ['level' => 2, 'title' => 'A B']]], $this->data( $content->elements( [['type' => 'heading', 'attrs' => ['level' => 2],
            'content' => [['type' => 'text', 'text' => 'A'], ['type' => 'hardBreak'], ['type' => 'text', 'text' => 'B']]]] ) ) );
    }


    public function testFileFields(): void
    {
        $content = new Content( fn( string $asset ) => str_contains( $asset, 'missing' ) ? null : 'file-' . $asset, fn( string $ref ) => null );

        $result = $content->elements( [
            ['type' => 'download', 'file' => 'docs/a b.pdf'],
            ['type' => 'download', 'file' => ['media/clip.mp4', 'media/song.mp3', 'docs/missing.pdf']],
        ] );

        // files which aren't images become file, video and audio elements, files which couldn't be imported are left out
        $this->assertSame( [
            ['file', ['file' => ['id' => 'file-assets::docs/a b.pdf', 'type' => 'file']]],
            ['video', ['file' => ['id' => 'file-assets::media/clip.mp4', 'type' => 'file']]],
            ['audio', ['file' => ['id' => 'file-assets::media/song.mp3', 'type' => 'file']]],
        ], $this->data( $result ) );
        $this->assertSame( ['file-assets::docs/a b.pdf', 'file-assets::media/clip.mp4', 'file-assets::media/song.mp3'], $result['fileIds'] );
    }


    public function testImageFieldsWithAltAndCaption(): void
    {
        $result = $this->content()->elements( [
            ['type' => 'figure', 'image' => 'img/a.jpg', 'alt' => 'Alt A', 'caption' => 'Caption A'],
            ['type' => 'figure', 'image' => 'img/b.jpg', 'caption' => 'Caption B'],
            ['type' => 'figure', 'image' => 'img/c.jpg'],
        ] );

        $this->assertSame( [['assets::img/a.jpg', 'Alt A'], ['assets::img/b.jpg', 'Caption B'], ['assets::img/c.jpg', '']], $this->imported );
        $this->assertSame( ['image-text', 'image-text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'Caption A', $result['elements'][0]['data']['text'] );
    }


    public function testImageCaptionsOfTextFieldsAreUsedOnce(): void
    {
        $content = $this->content()->blueprint( ['texts' => [
            'figure.caption' => ['type' => 'textarea', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
            'figure.alt' => ['type' => 'markdown', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ]] );

        // the caption and alt text of the image aren't texts too and only the first image of the set uses them
        $result = $content->elements( [['type' => 'figure', 'caption' => 'Caption A', 'image' => 'img/a.jpg', 'alt' => 'Alt A', 'cover' => 'img/b.jpg']] );
        $this->assertSame( [['assets::img/a.jpg', 'Alt A'], ['assets::img/b.jpg', '']], $this->imported );
        $this->assertSame( [['image-text', 'Caption A'], ['image', null]], array_map( fn( $el ) => [$el['type'], $el['data']['text'] ?? null], $result['elements'] ) );

        // without image, the caption is a text in the order of the fields
        $result = $content->elements( [['type' => 'figure', 'title' => 'Title', 'caption' => 'Caption B', 'body' => 'Body']] );
        $this->assertSame( [['heading', null], ['text', 'Caption B'], ['text', 'Body']], array_map( fn( $el ) => [$el['type'], $el['data']['text'] ?? null], $result['elements'] ) );
    }


    public function testCodeFields(): void
    {
        $warnings = [];
        $content = $this->content( $warnings );
        $content->blueprint( ['texts' => ['example.snippet' => ['type' => 'code', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false, 'mode' => 'php']]] );

        $result = $this->data( $content->elements( [
            ['type' => 'example', 'source' => ['code' => '<?php echo 1;', 'mode' => 'php'], 'snippet' => 'echo *2*;'],
        ] ) );

        $this->assertSame( [
            ['code', ['language' => 'php', 'text' => '<?php echo 1;']],
            ['code', ['language' => 'php', 'text' => 'echo *2*;']],
        ], $result );
        $this->assertSame( [], $warnings );
    }


    public function testCodeLanguages(): void
    {
        $content = $this->content();
        $content->blueprint( ['texts' => [
            'example.html' => ['type' => 'code', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false, 'mode' => 'htmlmixed'],
            'example.other' => ['type' => 'code', 'breaks' => true, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ]] );

        $result = $this->data( $content->elements( [
            ['type' => 'example', 'html' => '<p>A</p>', 'other' => '<p>B</p>', 'source' => ['code' => 'class A {}', 'mode' => 'text/x-java']],
            ['type' => 'code', 'code' => ['code' => '# A', 'mode' => 'gfm']],
        ] ) );
        $result = array_merge( $result, $this->data( $content->elements( [
            ['type' => 'codeBlock', 'attrs' => ['language' => 'JSX'], 'content' => [['type' => 'text', 'text' => '<A />']]],
        ] ) ) );

        $this->assertSame( [
            ['code', ['language' => 'html', 'text' => '<p>A</p>']],
            ['code', ['language' => 'html', 'text' => '<p>B</p>']],
            ['code', ['language' => 'java', 'text' => 'class A {}']],
            ['code', ['language' => 'markdown', 'text' => '# A']],
            ['code', ['language' => 'javascript', 'text' => '<A />']],
        ], $result );
    }


    public function testGroupFields(): void
    {
        $warnings = [];
        $content = $this->content( $warnings );

        $result = $this->data( $content->elements( ['heading' => 'Hi', 'text' => 'Group text', 'color' => 'red'], 'body' ) );

        $this->assertSame( [['heading', ['level' => 2, 'title' => 'Hi']], ['text', ['text' => 'Group text']]], $result );
        $this->assertSame( [], $content->elements( ['color' => 'red'], 'intro' )['elements'] );
        $this->assertSame( ['group:intro'], array_keys( $warnings ) );
    }


    public function testMarkdownImages(): void
    {
        $text = "Text [About](statamic://entry::about)\n\n![Alt](statamic://asset::media::img/a.jpg)\n\n![Rel](/assets/b.jpg)";
        $result = $this->data( $this->content()->elements( $text, 'body' ) );

        // images become image elements whose assets are imported with their meta data
        $this->assertSame( [
            ['html', ['text' => '<p>Text <a href="/about">About</a></p>']],
            ['image', 'file-media::img/a.jpg'],
            ['image', 'file-/assets/b.jpg'],
        ], $result );
    }


    public function testBardTableCells(): void
    {
        $cell = fn( array $content, array $attrs = [], string $type = 'tableCell' ) => ['type' => $type, 'attrs' => $attrs, 'content' => $content];
        $text = fn( string $text, array $marks = [] ) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text, 'marks' => $marks]]];

        $result = $this->data( $this->content()->elements( [['type' => 'table', 'content' => [
            ['type' => 'tableRow', 'content' => [
                $cell( [$text( 'Wide', [['type' => 'bold']] )], ['colspan' => 2] ),
                $cell( [$text( 'Tall' )], ['rowspan' => 2] ),
            ]],
            ['type' => 'tableRow', 'content' => [
                $cell( [$text( 'Link', [['type' => 'link', 'attrs' => ['href' => 'https://x.test']]] )] ),
                $cell( [$text( '2*3*4' ), $text( '# Not' )] ),
            ]],
            ['type' => 'tableRow', 'content' => [$cell( [$text( 'A' )] ), $cell( [$text( 'B' )] ), $cell( [$text( 'C' )] )]],
        ]]] ) );

        $this->assertSame( [['table', ['title' => '', 'header' => '', 'table' => [
            ['**Wide**', '', 'Tall'],
            ['[Link](<https://x.test>)', '2\\*3\\*4 \\# Not', ''],
            ['A', 'B', 'C'],
        ]]]], $result );
    }


    public function testMarkdownLineBreaksAndLinks(): void
    {
        $text = "Line one\nline two https://example.com/a_b www.example.com me@example.com\n\n```\nhttps://code.example\nnext\n```\n\n`https://span.example` <https://auto.example> [Link](https://link.example)\n\n    https://indented.example";
        $result = $this->data( $this->content()->elements( $text, 'body' ) );

        // Statamic converts single line breaks to line breaks and doesn't link URLs by default
        $this->assertSame( [['text', ['text' => "Line one  \nline two https\\://example.com/a_b www\\.example.com me\\@example.com\n\n```\nhttps://code.example\nnext\n```\n\n`https://span.example` <https://auto.example> [Link](https\\://link.example)\n\n    https://indented.example"]]], $result );

        $html = Str::markdown( $result[0][1]['text'] );
        $this->assertStringContainsString( "Line one<br />\nline two https://example.com/a_b www.example.com me@example.com</p>", $html );
        $this->assertStringContainsString( '<a href="https://link.example">Link</a>', $html );
        $this->assertStringContainsString( '<a href="https://auto.example">', $html );
        $this->assertSame( 2, substr_count( $html, '<a ' ) );

        // the settings of the Markdown field are used
        $content = $this->content()->blueprint( ['texts' => ['body' => ['type' => 'markdown', 'breaks' => false, 'links' => true]]] );
        $this->assertSame( [['text', ['text' => "A\nB https://example.com"]]], $this->data( $content->elements( "A\nB https://example.com", 'body' ) ) );

        // Bard doesn't link URLs either
        $bard = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'See https://example.com']]]]];
        $this->assertSame( [['text', ['text' => 'See https\\://example.com']]], $this->data( $this->content()->elements( $bard ) ) );
    }


    public function testMarkdownCodeBlocksInListItemsAndCodeSpans(): void
    {
        // fenced code blocks in list items are indented like the content of the item
        $text = "1. Step\n\n    ```\n    https://code.example\n    next\n    ```\n\n2. Done";
        $this->assertSame( "1. Step\n\n    ```\n    https://code.example\n    next\n    ```\n\n2. Done", Markdown::convert( $text, true, false ) );

        // lines with code spans like "```code```" don't open a code block
        $text = "```https://a.example```\nhttps://b.example\nnext";
        $this->assertSame( "```https://a.example```  \nhttps\\://b.example  \nnext", Markdown::convert( $text, true, false ) );

        // tilde fences can contain backticks in their info string and fences indented more than the list item are code
        $this->assertSame( "~~~ `js`\nhttps://code.example\n~~~", Markdown::convert( "~~~ `js`\nhttps://code.example\n~~~", true, false ) );
        $this->assertSame( "- A\n\n        ```\n        https://code.example", Markdown::convert( "- A\n\n        ```\n        https://code.example", true, false ) );
    }


    public function testPlainTextFields(): void
    {
        $content = $this->content()->blueprint( ['texts' => ['intro' => ['type' => 'textarea', 'breaks' => true, 'links' => false], 'title' => ['type' => 'text', 'breaks' => true, 'links' => false]]] );

        $this->assertSame( [['text', ['text' => "\\# Not \\*a\\* heading\n1\\. https\\://example.com"]]], $this->data( $content->elements( "# Not *a* heading\n1. https://example.com", 'intro' ) ) );
        $this->assertSame( [['text', ['text' => 'A \\_b\\_']]], $this->data( $content->elements( 'A _b_', 'title' ) ) );
        // HTML in plain text fields isn't Markdown
        $this->assertSame( 'html', $content->elements( '<b>A</b> *b*', 'intro' )['elements'][0]['type'] ?? null );
        $this->assertStringContainsString( '*b*', (string) json_encode( $content->elements( '<b>A</b> *b*', 'intro' )['elements'] ) );
    }


    public function testReplicatorSets(): void
    {
        $result = $this->content()->elements( [
            ['type' => 'heading', 'heading' => 'Intro', 'level' => 3],
            ['type' => 'text', 'text' => 'Some *text*'],
            ['type' => 'code', 'code' => ['code' => '<?php', 'mode' => 'php']],
            ['type' => 'quote', 'quote' => 'Wise words', 'cite' => 'Someone'],
            ['type' => 'callout', 'callout_type' => 'warning', 'text' => 'Careful'],
            ['type' => 'callout', 'text' => 'Plain note'],
            ['type' => 'gallery', 'images' => ['img/b.jpg', 'img/c.jpg']],
            ['type' => 'image', 'image' => ['img/d.jpg'], 'caption' => 'Caption'],
            ['type' => 'text', 'enabled' => false, 'text' => 'Hidden'],
            ['type' => 'custom_set', 'body' => 'Custom body'],
            ['type' => 'custom_set'],
        ] );
        $data = $this->data( $result );

        $this->assertSame( ['heading', ['level' => 3, 'title' => 'Intro']], $data[0] );
        $this->assertSame( ['text', ['text' => 'Some *text*']], $data[1] );
        $this->assertSame( ['code', ['language' => 'php', 'text' => '<?php']], $data[2] );
        $this->assertStringContainsString( 'Wise words', (string) json_encode( $data[3] ) );
        $this->assertSame( ['text', ['text' => '**Warning:** Careful']], $data[4] );
        $this->assertSame( ['text', ['text' => '**Note:** Plain note']], $data[5] );
        $this->assertSame( ['image', 'file-assets::img/b.jpg'], $data[6] );
        $this->assertSame( ['image', 'file-assets::img/c.jpg'], $data[7] );
        $this->assertSame( ['image-text', 'file-assets::img/d.jpg'], [$result['elements'][8]['type'] ?? null, $result['elements'][8]['data']['file']['id'] ?? null] );
        $this->assertStringContainsString( 'Caption', (string) json_encode( $result['elements'][8] ) );
        $this->assertSame( ['text', ['text' => 'Custom body']], $data[9] );
        $this->assertCount( 10, $data );
        $this->assertStringNotContainsString( 'Hidden', (string) json_encode( $data ) );
    }


    public function testSetsSkipEmptyFields(): void
    {
        // empty fields like "callout_text" don't hide the content of the following fields
        $result = $this->content()->elements( [
            ['type' => 'callout', 'callout_text' => '', 'text' => 'Hi'],
            ['type' => 'quote', 'quote' => ' ', 'text' => 'Wise words'],
        ] );
        $data = $this->data( $result );

        $this->assertSame( ['text', ['text' => '**Note:** Hi']], $data[0] ?? null );
        $this->assertStringContainsString( 'Wise words', (string) json_encode( $data[1] ?? null ) );
    }


    public function testBardQuoteCalloutHtmlAndImageSets(): void
    {
        $bard = [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Wise'], ['type' => 'text', 'text' => ' words', 'marks' => [['type' => 'bold']]],
        ]]];
        $underline = [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Wise', 'marks' => [['type' => 'underline']]]]]];

        $result = $this->content()->elements( [
            // quotes in Bard fields store nodes
            ['type' => 'quote', 'quote' => $bard, 'cite' => 'Someone'],
            ['type' => 'quote', 'quote' => $underline],
            // callouts in Bard fields saving HTML get the label as HTML
            ['type' => 'callout', 'callout_type' => 'tip', 'text' => '<p>Use <em>this</em> <a href="statamic://entry::about">page</a></p><p>Second</p>'],
            ['type' => 'callout', 'text' => '<ul><li><strong>One</strong></li></ul>'],
            // image sets with several images import all of them, the caption belongs to the first one
            ['type' => 'image', 'image' => ['img/a.jpg', 'img/b.jpg'], 'caption' => 'Caption'],
        ] );
        $data = $this->data( $result );

        $this->assertSame( ['text', ['text' => "> Wise **words**\n>\n> -- *Someone*"]], $data[0] );
        $this->assertSame( 'html', $data[1][0] );
        $this->assertStringContainsString( '<blockquote>', (string) ( $data[1][1]['text'] ?? '' ) );
        $this->assertStringContainsString( '<u>Wise</u>', (string) ( $data[1][1]['text'] ?? '' ) );
        $this->assertSame( ['html', ['text' => '<p><strong>Tip:</strong> Use <em>this</em> <a href="/about">page</a></p><p>Second</p>']], $data[2] );
        $this->assertSame( ['html', ['text' => '<p><strong>Note:</strong></p><ul><li><strong>One</strong></li></ul>']], $data[3] );
        $this->assertSame( ['image-text', 'file-assets::img/a.jpg'], [$result['elements'][4]['type'] ?? null, $result['elements'][4]['data']['file']['id'] ?? null] );
        $this->assertSame( ['image', 'file-assets::img/b.jpg'], $data[5] );
        $this->assertCount( 6, $data );
    }


    public function testQuoteAndCalloutHtmlLinksAndLabels(): void
    {
        $content = $this->content()->blueprint( ['texts' => [
            'callout.body' => ['type' => 'bard', 'breaks' => true, 'links' => false],
            'callout.text' => ['type' => 'markdown', 'breaks' => false, 'links' => false],
            'quote.quote' => ['type' => 'markdown', 'breaks' => false, 'links' => false],
            'quote.quote_text' => ['type' => 'bard', 'breaks' => true, 'links' => false],
        ]] );

        $result = $content->elements( [
            // HTML without the tags of marks is HTML too, also all text of Bard fields saving HTML
            ['type' => 'callout', 'callout_text' => '<p>Careful</p>'],
            ['type' => 'callout', 'body' => 'Plain &amp; <a href="statamic://entry::about">linked</a>'],
            ['type' => 'quote', 'quote_text' => '<p>Wise</p>', 'cite' => 'A & B'],
            // links to entries in Markdown are resolved
            ['type' => 'callout', 'text' => 'See [x](statamic://entry::about)'],
            ['type' => 'quote', 'quote' => 'See [x](statamic://entry::about)'],
            // the label isn't part of blocks at the start
            ['type' => 'callout', 'text' => "- One\n- Two"],
            ['type' => 'callout', 'text' => "## Title\nText"],
            ['type' => 'callout', 'text' => '*Bold* - not a list'],
        ] );
        $data = $this->data( $result );

        $this->assertSame( ['html', ['text' => '<p><strong>Note:</strong> Careful</p>']], $data[0] );
        $this->assertSame( ['html', ['text' => '<p><strong>Note:</strong> Plain &amp; <a href="/about">linked</a></p>']], $data[1] );
        $this->assertSame( ['html', ['text' => '<blockquote><p>Wise</p><p>-- <em>A &amp; B</em></p></blockquote>']], $data[2] );
        $this->assertSame( ['text', ['text' => '**Note:** See [x](</about>)']], $data[3] );
        $this->assertSame( ['text', ['text' => '> See [x](</about>)']], $data[4] );
        $this->assertSame( ['text', ['text' => "**Note:**\n\n- One\n- Two"]], $data[5] );
        $this->assertSame( ['text', ['text' => "**Note:**\n\n## Title\nText"]], $data[6] );
        $this->assertSame( ['text', ['text' => '**Note:** *Bold* - not a list']], $data[7] );
        $this->assertCount( 8, $data );
    }


    public function testCalloutContentFieldsReferenceDefinitionsAndQuoteCitesWithLines(): void
    {
        $content = $this->content()->blueprint( ['texts' => [
            'callout.text' => ['type' => 'markdown', 'breaks' => false, 'links' => false, 'escape' => false, 'smart' => false, 'antlers' => false],
        ]] );

        $result = $content->elements( [
            // callouts with the text in the "content" field aren't lost
            ['type' => 'callout', 'content' => 'In content'],
            // link reference definitions at the start must start a line
            ['type' => 'callout', 'text' => "[a]: /u

See [x][a]"],
            // the citation with blank lines stays in the quote
            ['type' => 'quote', 'quote' => 'Wise', 'cite' => "A\n\nB"],
        ] );
        $data = $this->data( $result );

        $this->assertSame( ['text', ['text' => '**Note:** In content']], $data[0] ?? null );
        $this->assertSame( ['text', ['text' => "**Note:**\n\n[a]: /u\n\nSee [x][a]"]], $data[1] ?? null );
        $this->assertSame( ['text', ['text' => "> Wise\n>\n> -- *A B*"]], $data[2] ?? null );
    }


    public function testQuoteAndCalloutMarkdownConvertedToHtml(): void
    {
        $content = $this->content()->blueprint( ['texts' => [
            'callout.text' => ['type' => 'markdown', 'breaks' => false, 'links' => false],
            'callout.callout_text' => ['type' => 'textarea', 'breaks' => true, 'links' => false],
            'quote.quote' => ['type' => 'markdown', 'breaks' => false, 'links' => false],
        ]] );

        $result = $content->elements( [
            // inline HTML, images of assets and footnotes are converted to HTML like the text of other Markdown fields
            ['type' => 'callout', 'text' => 'Line<br>next <span>span</span>'],
            ['type' => 'callout', 'text' => '![Alt](statamic://asset::media::img/a.jpg)'],
            ['type' => 'quote', 'quote' => "Text[^1]\n\n[^1]: Note", 'cite' => 'Me'],
            // tags of Textarea fields which aren't the tags of marks are HTML too
            ['type' => 'callout', 'callout_text' => 'Plain <span>span</span>'],
            // the label is escaped and isn't part of tables without leading pipe
            ['type' => 'callout', 'callout_type' => 'a*b', 'text' => "a | b\n--|--\n1 | 2"],
            // the citation isn't part of a list at the end of the quote
            ['type' => 'quote', 'quote' => "- One\n- Two", 'cite' => 'Me'],
        ] );
        $data = $this->data( $result );

        $this->assertSame( ['html', ['text' => '<p><strong>Note:</strong> Line<br />next <span>span</span></p>']], $data[0] );
        $this->assertSame( ['html', ['text' => '<p><strong>Note:</strong></p>']], $data[1] );
        $this->assertSame( ['image', 'file-media::img/a.jpg'], $data[2] );
        $this->assertSame( 'html', $data[3][0] );
        $this->assertStringStartsWith( '<blockquote><p>Text<sup', (string) ( $data[3][1]['text'] ?? '' ) );
        $this->assertStringEndsWith( '<p>-- <em>Me</em></p></blockquote>', (string) ( $data[3][1]['text'] ?? '' ) );
        $this->assertSame( ['html', ['text' => '<p><strong>Note:</strong> Plain <span>span</span></p>']], $data[4] );
        $this->assertSame( ['text', ['text' => "**A\\*b:**\n\na | b\n--|--\n1 | 2"]], $data[5] );
        $this->assertSame( ['text', ['text' => "> - One\n> - Two\n>\n> -- *Me*"]], $data[6] );
        $this->assertCount( 7, $data );
    }


    public function testFieldValuesOfZeroAndMultipleImages(): void
    {
        $result = $this->content()->elements( [
            // texts like "0" are content
            ['type' => 'custom_set', 'body' => '0'],
            // the alt text and caption belong to the first image, the caption is plain text
            ['type' => 'figure', 'image' => ['img/a.jpg', 'img/b.jpg'], 'alt' => 'Alt', 'caption' => 'A *b*'],
        ] );

        $this->assertSame( ['text', ['text' => '0']], $this->data( $result )[0] );
        $this->assertSame( [['assets::img/a.jpg', 'Alt'], ['assets::img/b.jpg', '']], $this->imported );
        $this->assertSame( ['text', 'image-text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'A \\*b\\*', $result['elements'][1]['data']['text'] );
        $this->assertSame( [['text', ['text' => '0']]], $this->data( $this->content()->content( ['body' => '0'] ) ) );
    }


    public function testImageSetCaptionBelongsToFirstImportedImage(): void
    {
        $content = $this->content( asset: fn( string $asset, string $alt = '' ) => str_contains( $asset, 'fail' ) ? null : 'file-' . $asset . '|' . $alt );

        $result = $content->elements( [['type' => 'image', 'image' => ['img/fail.jpg', 'img/a.jpg', 'img/b.jpg'], 'alt' => 'Alt', 'caption' => 'Caption']] );

        $this->assertSame( ['image-text', 'file-assets::img/a.jpg|Alt'], [$result['elements'][0]['type'] ?? null, $result['elements'][0]['data']['file']['id'] ?? null] );
        $this->assertSame( 'Caption', $result['elements'][0]['data']['text'] ?? null );
        $this->assertSame( ['image', 'file-assets::img/b.jpg|'], $this->data( $result )[1] );
        $this->assertCount( 2, $result['elements'] );
    }


    public function testVideoSetOnlyEmbedsVideoPlayers(): void
    {
        $video = fn( string $url ) => $this->content()->elements( [['type' => 'video', 'url' => $url]] )['elements'];
        $text = fn( string $url ) => (string) ( $video( $url )[0]['data']['text'] ?? '' );

        $this->assertStringContainsString( 'src="https://www.youtube-nocookie.com/embed/abcdef"', $text( 'https://www.youtube.com/watch?v=abcdef' ) );
        $this->assertStringContainsString( 'src="https://player.vimeo.com/video/123?dnt=1"', $text( 'https://vimeo.com/123' ) );
        $this->assertStringContainsString( 'src="https://player.vimeo.com/video/123?h=abc&amp;dnt=1#t=75s"', $text( 'https://vimeo.com/123/abc#t=1m15s' ) );
        $this->assertStringContainsString( 'src="https://www.youtube-nocookie.com/embed/abcdef?start=42"', $text( 'https://www.youtube.com/watch?v=abcdef&t=42s' ) );
        $this->assertStringContainsString( 'src="https://customer-abc123.cloudflarestream.com/0123456789abcdef0123456789abcdef/iframe"',
            $text( 'https://customer-abc123.cloudflarestream.com/0123456789abcdef0123456789abcdef/watch' ) );
        $this->assertStringContainsString( 'src="https://iframe.videodelivery.net/0123456789abcdef0123456789abcdef"',
            $text( 'https://watch.videodelivery.net/0123456789abcdef0123456789abcdef' ) );

        // other pages are linked instead of embedded
        $this->assertStringNotContainsString( '<iframe', $text( 'https://example.com/embed/x' ) );
        $this->assertStringContainsString( '<a href="https://example.com/embed/x">https://example.com/embed/x</a>', $text( 'https://example.com/embed/x' ) );

        $this->assertSame( [], $video( 'javascript:alert(1)' ) );
        $this->assertSame( [], $video( '//evil.example/embed' ) );
        $this->assertSame( [], $video( '/embed/video' ) );
    }


    public function testVideoFields(): void
    {
        $content = $this->content()->blueprint( ['videos' => ['hero.clip' => true, 'video.youtube' => true]] );

        $result = $content->elements( [
            ['type' => 'hero', 'title' => 'Hi', 'clip' => 'https://youtu.be/abcdefg?t=1m30s'],
            ['type' => 'video', 'url' => 'https://vimeo.com/123', 'youtube' => 'https://www.youtube.com/watch?v=hijklmn'],
            ['type' => 'feature', 'clip' => 'https://youtu.be/opqrstu'],
        ] );
        $texts = array_map( fn( $el ) => (string) ( $el['data']['text'] ?? $el['data']['title'] ?? '' ), $result['elements'] );

        // Video fields are imported in any set, Video fields of the blueprint are used by video sets first
        $this->assertSame( ['heading', 'html', 'html'], array_column( $result['elements'], 'type' ) );
        $this->assertStringContainsString( 'src="https://www.youtube-nocookie.com/embed/abcdefg?start=90"', $texts[1] );
        $this->assertStringContainsString( 'src="https://www.youtube-nocookie.com/embed/hijklmn"', $texts[2] );
    }


    public function testLinkFields(): void
    {
        $warnings = [];
        $content = new Content( fn( string $asset ) => 'file-' . $asset, fn( string $ref ) => match( $ref ) {
            'entry::about' => '/about', '@child' => '/about/team', 'asset::assets::docs/a.pdf' => 'https://cdn.example.com/docs/a.pdf', default => null,
        }, warn: function( string $key, string $msg ) use ( &$warnings ) {
            $warnings[$key] = $msg;
        } );
        $content->blueprint( ['links' => ['button.link' => true, 'cta.url' => true]] );

        $result = $content->elements( [
            ['type' => 'button', 'label' => 'About *us*', 'link' => 'entry::about'],
            ['type' => 'button', 'button_text' => 'Team', 'link' => '@child'],
            ['type' => 'button', 'label' => 'Docs', 'link' => 'asset::assets::docs/a.pdf'],
            ['type' => 'cta', 'title' => 'Join', 'text' => 'Sign up now', 'url' => 'https://example.com/join'],
            ['type' => 'button', 'label' => 'Gone', 'link' => 'entry::gone'],
            ['type' => 'button', 'label' => 'Bad', 'link' => 'javascript:alert(1)'],
            ['type' => 'button', 'label' => '0', 'link' => 'entry::about'],
        ] );

        // labels are used for the links only, other fields of the set are imported as before
        $this->assertSame( [
            ['text', ['text' => '[About \\*us\\*](</about>)']],
            ['text', ['text' => '[Team](</about/team>)']],
            ['text', ['text' => '[Docs](<https://cdn.example.com/docs/a.pdf>)']],
            ['heading', ['level' => 2, 'title' => 'Join']],
            ['text', ['text' => 'Sign up now']],
            ['text', ['text' => '[https\\://example.com/join](<https://example.com/join>)']],
            ['text', ['text' => '[0](</about>)']],
        ], $this->data( $result ) );
        $this->assertArrayHasKey( 'link:entry::gone', $warnings );
        $this->assertArrayHasKey( 'link:javascript:alert(1)', $warnings );
    }


    public function testLinkLabelsOfSeveralLinks(): void
    {
        $content = $this->content()->blueprint( ['links' => ['buttons.primary_link' => true, 'buttons.secondary' => true, 'buttons.more' => true]] );

        $result = $content->elements( [[
            'type' => 'buttons', 'label' => 'Shared', 'primary_link' => '/start', 'primary_label' => 'Start',
            'secondary' => '/contact', 'secondary_text' => 'Contact', 'more' => '/more',
        ]] );

        // labels are paired by the handles of the Link fields, the common label fields are only used for single links
        $this->assertSame( [
            ['text', ['text' => '[Start](</start>)']],
            ['text', ['text' => '[Contact](</contact>)']],
            ['text', ['text' => '[/more](</more>)']],
        ], $this->data( $result ) );
    }


    public function testLinkFieldsWithoutBlueprint(): void
    {
        $result = $this->content()->elements( [
            ['type' => 'button', 'label' => 'About', 'link' => 'statamic://entry::about'],
            ['type' => 'teaser', 'text' => 'entry::about is no link in a text field', 'target' => 'https://example.com'],
        ] );

        // references only Link fields store are links, URLs need the blueprint because Text fields contain them too
        $this->assertSame( [
            ['text', ['text' => '[About](</about>)']],
            ['text', ['text' => 'entry::about is no link in a text field']],
        ], $this->data( $result ) );
    }


    public function testBardInlineCodeAndNestedCode(): void
    {
        $code = fn( string $text ) => ['type' => 'text', 'text' => $text, 'marks' => [['type' => 'code']]];
        $cell = fn( array $node ) => ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [$node]]]];

        $result = $this->content()->elements( ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [$code( 'x ``y`` z' )]],
            ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Item']]],
                ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => 'echo 1;']]],
            ]]]],
            ['type' => 'blockquote', 'content' => [['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [$cell( $code( 'a|b' ) ), $cell( ['type' => 'text', 'text' => 'c'] )]]]]]],
        ]] );
        $md = (string) ( $this->data( $result )[0][1]['text'] ?? '' );
        $html = Str::markdown( $md );

        // the backticks around code are longer than the ones in the code and pipes in table cells are escaped
        $this->assertStringContainsString( '<code>x ``y`` z</code>', $html );
        $this->assertStringContainsString( "  ```\n  echo 1;\n  ```", $md );
        $this->assertStringContainsString( '<td><code>a|b</code></td>', $html );
        $this->assertStringContainsString( '<td>c</td>', $html );
    }


    public function testListAndArrayFields(): void
    {
        $warnings = [];
        $content = $this->content( $warnings );
        $content->blueprint( ['lists' => ['features.items' => true, 'features.tagged' => true], 'arrays' => [
            'features.facts' => ['labels' => ['size' => 'Size *in* m'], 'headers' => ['', '']],
            'features.sizes' => ['labels' => ['42' => 'Large'], 'headers' => ['Size', 'Name']],
        ]] );

        $result = $content->elements( [[
            'type' => 'features', 'text' => 'Intro', 'items' => ['One', '- Two', ' '], 'tagged' => ['A & B', '<b>Bold</b> <script>x</script>'],
            'facts' => ['size' => '3', 'age' => '2 years', 'empty' => ''],
            'sizes' => [['key' => '42', 'value' => 'Medium'], ['key' => '7', 'value' => 'Small'], ['key' => '9', 'value' => null]],
        ]] );
        $data = $this->data( $result );

        $this->assertSame( ['text', ['text' => 'Intro']], $data[0] );
        $this->assertSame( ['text', ['text' => "- One\n- \\- Two"]], $data[1] );
        // items with HTML tags are converted as sanitized HTML like Statamic templates output them
        $this->assertSame( ['html', ['text' => '<ul><li>A &amp; B</li><li><b>Bold</b> </li></ul>']], $data[2] );
        $this->assertSame( ['table', ['title' => '', 'header' => 'col', 'table' => [['Size \\*in\\* m', '3'], ['age', '2 years']]]], $data[3] );
        // expanded arrays are lists of key/value pairs and the column headers are the first row
        $this->assertSame( ['table', ['title' => '', 'header' => 'row+col', 'table' => [['Size', 'Name'], ['Large', 'Medium'], ['7', 'Small']]]], $data[4] );
        $this->assertSame( [], $warnings );
    }


    public function testBardNestedRulesAndTables(): void
    {
        $text = fn( string $value ) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $value]]];
        $cell = fn( string $type, string $value ) => ['type' => $type, 'content' => [$text( $value )]];
        $table = ['type' => 'table', 'content' => [
            ['type' => 'tableRow', 'content' => [$cell( 'tableHeader', 'Name' ), $cell( 'tableHeader', 'Age' )]],
            ['type' => 'tableRow', 'content' => [$cell( 'tableCell', 'A|B' ), $cell( 'tableCell', '3' )]],
        ]];

        $result = $this->content()->elements( ['type' => 'doc', 'content' => [
            ['type' => 'blockquote', 'content' => [$text( 'Quote' ), ['type' => 'horizontalRule'], $table]],
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [$text( 'Item' ), ['type' => 'horizontalRule']]],
                ['type' => 'listItem', 'content' => [$text( 'Rows' ), ['type' => 'table', 'content' => [
                    ['type' => 'tableRow', 'content' => [$cell( 'tableCell', 'x' ), $cell( 'tableCell', 'y' )]],
                ]]]],
            ]],
        ]] );
        $md = (string) ( $this->data( $result )[0][1]['text'] ?? '' );

        $this->assertSame( "> Quote\n>\n> ***\n>\n> | Name | Age |\n> | --- | --- |\n> | A\\|B | 3 |\n\n"
            . "- Item\n  ***\n- Rows\n\n  |  |  |\n  | --- | --- |\n  | x | y |", $md );

        $html = Str::markdown( $md );
        $this->assertSame( 2, substr_count( $html, '<hr />' ) );
        $this->assertSame( 2, substr_count( $html, '<table>' ) );
        $this->assertStringContainsString( '<th>Name</th>', $html );
        $this->assertStringContainsString( '<td>A|B</td>', $html );
        $this->assertStringContainsString( '<p>Rows</p>', $html );
    }


    public function testVideoSetWithVideoFiles(): void
    {
        $result = $this->content()->elements( [
            ['type' => 'video', 'url' => 'https://example.com/media/clip.mp4?v=1'],
            ['type' => 'video', 'video' => ['media/b.webm']],
            ['type' => 'video', 'url' => 'javascript:alert(1)//a.mp4'],
        ] );

        $this->assertSame( ['video', 'video'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [['https://example.com/media/clip.mp4?v=1', ''], ['assets::media/b.webm', '']], $this->imported );
    }


    public function testMarkdownAndHtml(): void
    {
        $markdown = $this->data( $this->content()->elements( "# Title\n\nText with <strong>bold</strong> and <script>alert(1)</script>" ) );
        $html = $this->data( $this->content()->elements( '<h2>Heading</h2><p>Paragraph <img src="/img/e.jpg" alt="E"></p>' ) );

        $this->assertSame( ['heading', ['level' => 1, 'title' => 'Title']], $markdown[0] );
        // Markdown with inline HTML is sanitized by the HTML converter
        $this->assertStringContainsString( '<strong>bold</strong>', (string) ( $markdown[1][1]['text'] ?? '' ) );
        $this->assertStringNotContainsString( '<script', (string) ( $markdown[1][1]['text'] ?? '' ) );
        $this->assertSame( ['heading', ['level' => 2, 'title' => 'Heading']], $html[0] );
        $this->assertContains( ['/img/e.jpg', 'E'], $this->imported );
    }


    public function testContentOfConfiguredFields(): void
    {
        $warnings = [];
        $content = $this->content( $warnings, fn() => null, ['body', 'blocks'] );
        $result = $content->content( [
            'body' => 'Body text', 'title' => 'Title', 'blocks' => [['type' => 'text', 'text' => 'Block text']],
            'sidebar' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Side']]]],
        ] );
        $texts = (string) json_encode( $result['elements'] );

        $this->assertStringContainsString( 'Body text', $texts );
        $this->assertStringContainsString( 'Block text', $texts );
        $this->assertStringNotContainsString( 'Title', $texts );
        $this->assertStringNotContainsString( 'Side', $texts );
        $this->assertSame( ['field:sidebar'], array_keys( $warnings ) );
    }


    public function testLink(): void
    {
        $content = $this->content();

        $this->assertSame( '/about', $content->link( 'entry::about' ) );
        $this->assertSame( '/about', $content->link( 'statamic://entry::about' ) );
        $this->assertNull( $content->link( 'entry::missing' ) );
        $this->assertSame( 'https://example.com/', $content->link( 'https://example.com/' ) );
        $this->assertSame( 'mailto:a@example.com', $content->link( 'mailto:a@example.com' ) );
        $this->assertSame( '#top', $content->link( '#top' ) );
        $this->assertNull( $content->link( '//evil.example/' ) );
        $this->assertNull( $content->link( 'javascript:alert(1)' ) );
    }


    public function testMeta(): void
    {
        $images = [];
        $meta = new Meta( function( string $asset ) use ( &$images ) {
            $images[] = $asset;
            return 'file-' . $asset;
        } );

        $result = $meta->build( ['og_title' => 'Social', 'og_image' => 'img/og.jpg', 'meta_description' => 'Desc {{ title }}'], 'Title' );

        $this->assertNull( $result['title'] );
        $this->assertArrayNotHasKey( 'meta-tags', $result['meta'] );
        $this->assertSame( 'Social', $result['meta']['social-media']['data']['title'] ?? null );
        $this->assertSame( ['file-assets::img/og.jpg'], $result['fileIds'] );
        $this->assertSame( ['assets::img/og.jpg'], $images );

        $result = $meta->build( ['seo' => ['title' => '@seo:headline', 'canonical_url' => '/relative'], 'headline' => '<b>Headline</b>'], 'Title' );

        $this->assertSame( 'Headline', $result['title'] );
        $this->assertArrayNotHasKey( 'canonical', $result['meta'] );
        $this->assertSame( ['title' => null, 'meta' => [], 'fileIds' => []], $meta->build( ['seo' => false, 'meta_title' => 'X'], 'Title' ) );
    }


    public function testMetaSeoPro(): void
    {
        $warnings = [];
        $meta = new Meta( fn( string $asset ) => 'file-' . $asset, 'assets', function( string $key, string $msg ) use ( &$warnings ) {
            $warnings[$key] = $msg;
        } );

        $result = $meta->build( ['seo' => [
            'title' => 'About', 'site_name' => 'Example', 'site_name_separator' => '-',
            'og_title' => 'Social', 'description' => 'Desc', 'twitter_description' => 'Tweet', 'robots' => ['nofollow', 'noarchive'],
            'robots_noindex' => true,
        ]], 'Title' );

        // the Twitter values are only used for Twitter, the robots toggles are ignored if the robots checkboxes are set
        $this->assertSame( 'About - Example', $result['title'] );
        $this->assertSame( ['Social', 'Desc'], [$result['meta']['social-media']['data']['title'] ?? null, $result['meta']['social-media']['data']['description'] ?? null] );
        $this->assertStringContainsString( 'nofollow', (string) json_encode( $result['meta']['robots'] ?? null ) );
        $this->assertStringNotContainsString( 'noindex', (string) json_encode( $result['meta']['robots'] ?? null ) );
        $this->assertStringContainsString( 'noarchive', $warnings['seo:robots'] ?? '' );

        $result = $meta->build( ['seo' => ['title' => 'About', 'site_name' => 'Example', 'site_name_position' => 'before', 'twitter_title' => 'Tweet', 'image' => 'og.jpg']], 'Title' );

        // the Open Graph title falls back to the SEO title without site name
        $this->assertSame( 'Example | About', $result['title'] );
        $this->assertSame( 'About', $result['meta']['social-media']['data']['title'] ?? null );

        // disabled values don't fall back to the other fields and the site name is used without SEO title
        $result = $meta->build( ['seo' => ['title' => false, 'description' => false, 'site_name' => 'Example'], 'meta_title' => 'Meta', 'meta_description' => 'Meta desc'], 'Title' );
        $this->assertSame( 'Example', $result['title'] );
        $this->assertArrayNotHasKey( 'meta-tags', $result['meta'] );

        $result = $meta->build( ['seo' => ['og_title' => false, 'image' => false], 'og_title' => 'Social', 'og_image' => 'og.jpg'], 'Title' );
        $this->assertNull( $result['meta']['social-media']['data']['title'] ?? null );
        $this->assertSame( [], $result['fileIds'] );

        // the robots checkboxes may contain options with their keys
        $this->assertStringContainsString( 'noindex', (string) json_encode( $meta->build( ['seo' => ['robots' => [['key' => 'noindex']]]], 'Title' )['meta']['robots'] ?? null ) );
        $this->assertSame( 'About', $meta->build( ['seo' => ['title' => 'About', 'site_name' => 'Example', 'site_name_position' => 'none']], 'Title' )['title'] );

        // SEO Pro toggles of the robots directives and disabled SEO
        $warnings = [];
        $result = $meta->build( ['seo' => ['robots_noindex' => true, 'robots_nosnippet' => true, 'json_ld_schema' => '{"@type":"Thing"}']], 'Title' );

        $this->assertStringContainsString( 'noindex', (string) json_encode( $result['meta']['robots'] ?? null ) );
        $this->assertStringContainsString( 'nosnippet', $warnings['seo:robots'] ?? '' );
        $this->assertArrayHasKey( 'seo:json-ld', $warnings );
        $this->assertSame( ['title' => null, 'meta' => [], 'fileIds' => []], $meta->build( ['seo' => ['enabled' => false, 'title' => 'X'], 'meta_title' => 'X'], 'Title' ) );

        // SEO Pro has no Open Graph description and uses the meta description
        $result = $meta->build( ['seo' => ['og_title' => 'Social', 'og_description' => 'Ignored', 'description' => 'Desc']], 'Title' );
        $this->assertSame( 'Desc', $result['meta']['social-media']['data']['description'] ?? null );

        // inherited values referencing empty fields use the section and then the site defaults
        $fallbacks = [['title' => '@seo:headline', 'description' => '@seo:summary'], ['description' => 'Site description', 'image' => 'site.jpg']];
        $result = $meta->build( ['seo' => ['title' => '@seo:empty', 'description' => '@seo:empty', 'image' => '@seo:empty'], 'headline' => 'Headline', 'summary' => ''], 'Title', [], $fallbacks );
        $this->assertSame( 'Headline', $result['title'] );
        $this->assertStringContainsString( 'Site description', (string) json_encode( $result['meta']['meta-tags'] ?? null ) );
        $this->assertSame( ['file-assets::site.jpg'], $result['fileIds'] );

        // the plain text of Bard fields is used for references
        $content = [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Intro']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Bold', 'marks' => [['type' => 'bold']]], ['type' => 'text', 'text' => ' & more']]],
        ];
        $result = $meta->build( ['seo' => ['description' => '@seo:content'], 'content' => $content], 'Title' );
        $this->assertStringContainsString( 'Intro Bold & more', (string) json_encode( $result['meta']['meta-tags'] ?? null, JSON_UNESCAPED_UNICODE ) );

        // the container of the social media image field is taken from the blueprint
        $this->assertSame( ['file-media::og.jpg'], $meta->build( ['og_image' => 'og.jpg'], 'Title', ['og_image' => 'media'] )['fileIds'] );

        // referenced image fields use the container of the referenced field
        $containers = ['hero_image' => 'images'];
        $this->assertSame( ['file-images::pic.jpg'], $meta->build( ['seo' => ['image' => '@seo:hero_image'], 'hero_image' => 'pic.jpg'], 'Title', $containers )['fileIds'] );
        $this->assertSame( ['file-images::pic.jpg'], $meta->build( ['seo' => ['image' => '@seo:empty'], 'hero_image' => 'pic.jpg'], 'Title', $containers, [['image' => '@seo:hero_image']] )['fileIds'] );
        $this->assertSame( ['file-assets::fixed.jpg'], $meta->build( ['seo' => ['image' => 'fixed.jpg']], 'Title', $containers )['fileIds'] );
    }


    public function testReaderCollectionSettings(): void
    {
        $this->collections( [
            'pages' => ['routes' => ['en' => '{parent_uri}/{slug}', 'de' => null], 'structure' => ['root' => true]],
            'news' => ['routes' => null, 'dated' => true, 'future_date_behavior' => 'private'],
            'events' => ['future_date_behavior' => 'private'],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages', 'news', 'events', 'other'] );
        $future = gmdate( 'Y-m-d H:i:s', time() + 3600 );

        $this->assertSame( [true, false, true, true], array_map( fn( $handle ) => $reader->routable( $handle ), ['pages', 'news', 'events', 'other'] ) );
        $this->assertFalse( ( new Reader( DB::connection( 'statamic' ), 'de', ['pages'] ) )->routable( 'pages' ) );
        $this->assertSame( [true, false], [$reader->expectsRoot( 'pages' ), $reader->expectsRoot( 'news' )] );
        $this->assertSame( [true, false], [$reader->isStructured( 'pages' ), $reader->isStructured( 'news' )] );
        $this->assertSame( [true, false], [$reader->hasSettings( 'events' ), $reader->hasSettings( 'other' )] );

        // the date is only used in dated collections
        $this->assertSame( strtotime( $future . ' UTC' ), $reader->access->dateRestriction( (object) ['collection' => 'news', 'date' => $future] )['at'] ?? null );
        $this->assertSame( ['private', 'public'], array_values( array_intersect_key( $reader->access->dateRestriction( (object) ['collection' => 'news', 'date' => $future] ) ?? [], array_flip( ['behavior', 'then'] ) ) ) );
        $this->assertNull( $reader->access->dateRestriction( (object) ['collection' => 'events', 'date' => $future] ) );
        $this->assertTrue( $reader->refresh( 'news', time() ) );
        $this->assertFalse( $reader->refresh( 'events', time() ) );
    }


    public function testReaderSites(): void
    {
        $this->site( 'de', 'de_DE', 'https://example.de/' );
        $this->site( 'ch', 'de_CH', '/ch/', 'gsw' );

        $this->assertSame( [
            'en' => ['lang' => 'en', 'url' => '/'],
            'de' => ['lang' => 'de', 'url' => 'https://example.de/'],
            'ch' => ['lang' => 'gsw', 'url' => '/ch/'],
        ], Reader::sites( DB::connection( 'statamic' ) ) );

        DB::connection( 'statamic' )->getSchemaBuilder()->drop( 'sites' );
        $this->assertNull( Reader::sites( DB::connection( 'statamic' ) ) );
    }


    public function testReaderDataAndTitle(): void
    {
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );

        $this->assertSame( ['title' => 'JSON'], $reader->data( (object) ['data' => '{"title":"JSON"}'] ) );
        $this->assertSame( ['title' => 'Object'], $reader->data( (object) ['data' => (object) ['title' => 'Object']] ) );
        $this->assertSame( 'Title', $reader->title( (object) ['slug' => 'slug'], ['title' => 'Title'] ) );
        $this->assertSame( 'slug', $reader->title( (object) ['slug' => 'slug'], ['title' => ''] ) );
        $this->assertSame( 'Untitled', $reader->title( (object) ['slug' => ''], [] ) );
    }


    public function testReaderMergesDataOfOrigins(): void
    {
        $this->entries( [
            ['id' => 'en', 'slug' => 'about', 'data' => ['title' => 'About', 'body' => 'Text', 'image' => 'a.jpg']],
            ['id' => 'de', 'site' => 'de', 'origin_id' => 'en', 'slug' => 'ueber', 'data' => ['title' => 'Über']],
            ['id' => 'ch', 'site' => 'ch', 'origin_id' => 'de', 'slug' => 'ueber', 'data' => ['body' => 'Text CH']],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );

        $entries = Collection::make( $reader->rows( ['en'] ) );
        $loaded = $reader->withData( $entries )->first() ?? new \stdClass();
        $translations = $reader->translations( $reader->withData( $entries ), ['de', 'ch'] );
        $ch = $reader->withData( Collection::make( [$translations['en']['ch'] ?? new \stdClass()] ) )->first() ?? new \stdClass();

        $this->assertSame( 'en', $loaded->root ?? null );
        $this->assertEqualsCanonicalizing( ['ch', 'de'], array_keys( $translations['en'] ?? [] ) );
        // localized entries inherit the values of their origins along the origin chain
        $this->assertEquals( ['title' => 'Über', 'body' => 'Text CH', 'image' => 'a.jpg'], $reader->data( $ch ) );
    }


    public function testReaderUsesFirstLocalizationById(): void
    {
        // several localizations of the same entry in one site, the rows aren't stored in the order of their IDs
        $this->entries( [
            ['id' => 'en', 'slug' => 'about', 'data' => ['title' => 'About']],
            ['id' => 'z', 'site' => 'de', 'origin_id' => 'en', 'slug' => 'z', 'data' => ['title' => 'Z']],
            ['id' => 'a', 'site' => 'de', 'origin_id' => 'en', 'slug' => 'a', 'data' => ['title' => 'A']],
        ] );
        $reader = fn() => new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );
        $entries = Collection::make( $reader()->rows( ['en'] ) );

        // links, redirects and the imported translations use the same localization
        $this->assertSame( ['a', 'z'], $reader()->localized( ['de'] )->map( fn( $row ) => (string) $row->id )->values()->all() );
        $this->assertSame( ['a', 'z'], array_keys( $reader()->origins() ) );
        $this->assertSame( 'a', $reader()->translations( $entries, ['de'] )['en']['de']->id ?? null );
    }


    public function testReaderBuildsLocalizationsOnceForAllChunks(): void
    {
        $this->entries( [
            ['id' => 'about', 'slug' => 'about', 'data' => ['title' => 'About']],
            ['id' => 'about-z', 'site' => 'de', 'origin_id' => 'about', 'slug' => 'z', 'data' => ['title' => 'Z']],
            ['id' => 'about-a', 'site' => 'de', 'origin_id' => 'about', 'slug' => 'a', 'data' => ['title' => 'A']],
            ['id' => 'docs', 'slug' => 'docs', 'data' => ['title' => 'Docs']],
            ['id' => 'docs-de', 'site' => 'de', 'origin_id' => 'docs', 'slug' => 'dokumentation', 'data' => ['title' => 'Dokumentation']],
        ] );
        $reader = new class( DB::connection( 'statamic' ), 'en', ['pages'] ) extends Reader {
            public int $calls = 0;

            public function origins(): array
            {
                $this->calls++;
                return parent::origins();
            }
        };
        $ids = fn( array $result ) => array_map( fn( $sites ) => array_map( fn( $row ) => (string) $row->id, $sites ), $result );

        // the localizations of all origins are built once and reused for the next chunks
        $this->assertSame( ['about' => ['de' => 'about-a']], $ids( $reader->translations( Collection::make( $reader->rows( ['about'] ) ), ['de'] ) ) );
        $this->assertSame( ['docs' => ['de' => 'docs-de']], $ids( $reader->translations( Collection::make( $reader->rows( ['docs'] ) ), ['de'] ) ) );
        $this->assertSame( ['about' => ['de' => 'about-a']], $ids( $reader->translations( Collection::make( $reader->rows( ['about'] ) ), ['de'] ) ) );
        $this->assertSame( 1, $reader->calls );

        // scanning the localized entries again replaces the origins and the localizations built from them
        $this->entries( [['id' => 'about-0', 'site' => 'de', 'origin_id' => 'about', 'slug' => '0', 'data' => ['title' => '0']]] );
        $reader->localized( ['de'] )->all();

        $this->assertSame( ['about' => ['de' => 'about-0']], $ids( $reader->translations( Collection::make( $reader->rows( ['about'] ) ), ['de'] ) ) );
        $this->assertSame( ['about' => ['de' => 'about-0']], $ids( $reader->translations( Collection::make( $reader->rows( ['about'] ) ), ['de'] ) ) );
        $this->assertSame( 2, $reader->calls );
    }


    public function testReaderLocalizedFields(): void
    {
        $this->entries( [
            ['id' => 'en', 'slug' => 'about', 'data' => ['title' => 'About', 'body' => 'New text', 'image' => 'b.jpg']],
            // localized entries store an outdated copy of the origin data and the fields which are localized
            ['id' => 'de', 'site' => 'de', 'origin_id' => 'en', 'slug' => 'ueber', 'data' => [
                'title' => 'Über', 'body' => 'Old text', 'image' => 'a.jpg', '__localized_fields' => ['title'],
            ]],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'de', ['pages'] );

        $this->assertEquals( ['title' => 'Über', 'body' => 'New text', 'image' => 'b.jpg'], $reader->data( (object) ['id' => 'de', 'collection' => 'pages', 'site' => 'de'] ) );
    }


    public function testReaderMappedColumnsAndDefaults(): void
    {
        $db = DB::connection( 'statamic' );
        $db->getSchemaBuilder()->table( 'entries', fn( $table ) => $table->string( 'summary' )->nullable() );
        $db->getSchemaBuilder()->create( 'addon_settings', function( $table ) {
            $table->string( 'addon' )->primary();
            $table->json( 'settings' )->nullable();
        } );
        $db->table( 'addon_settings' )->insert( ['addon' => 'statamic/seo-pro', 'settings' => json_encode( [
            'site_defaults' => ['site_name' => 'Example', 'title' => '@seo:title', 'description' => 'Site'],
        ] )] );

        $this->collections( ['pages' => ['inject' => ['protect' => 'logged_in', 'layout' => 'wide', 'seo' => ['description' => 'Section']]]] );
        $this->entries( [['id' => 'en', 'slug' => 'about', 'summary' => 'Mapped', 'data' => [
            'title' => 'About', 'layout' => 'narrow', 'seo' => ['title' => 'Own', 'description' => null, 'site_name' => null],
        ]]] );
        $reader = new Reader( $db, 'en', ['pages'] );
        $entry = (object) ['id' => 'en', 'collection' => 'pages', 'site' => 'en'];

        // entry values override the injected values, SEO Pro merges site, section and entry values, inherited NULL values use the defaults
        $this->assertEquals( [
            'protect' => 'logged_in', 'layout' => 'narrow', 'title' => 'About', 'summary' => 'Mapped',
            'seo' => ['site_name' => 'Example', 'title' => 'Own', 'description' => 'Section'],
        ], $reader->data( $entry ) );
        $this->assertEquals( [['description' => 'Section'], ['site_name' => 'Example', 'title' => '@seo:title', 'description' => 'Site']], $reader->seo->fallbacks( $entry ) );
        $this->assertTrue( $reader->seo->stored() );

        // collections disabling SEO only disable it for entries without own SEO values
        $db->table( 'collections' )->where( 'handle', 'pages' )->update( ['settings' => json_encode( ['inject' => ['seo' => false]] )] );
        $reader = new Reader( $db, 'en', ['pages'] );
        $this->assertEquals( ['site_name' => 'Example', 'title' => 'Own', 'description' => 'Site'], $reader->data( $entry )['seo'] ?? null );
        $this->assertEquals( [[], ['site_name' => 'Example', 'title' => '@seo:title', 'description' => 'Site']], $reader->seo->fallbacks( $entry ) );

        $db->table( 'entries' )->where( 'id', 'en' )->update( ['data' => json_encode( ['title' => 'About'] )] );
        $this->assertFalse( ( new Reader( $db, 'en', ['pages'] ) )->data( $entry )['seo'] ?? null );
        $this->assertFalse( ( new Reader( DB::connection( 'testing' ), 'en', ['pages'] ) )->seo->stored() );
    }


    public function testReaderSorted(): void
    {
        $this->collections( [
            'news' => ['dated' => true],
            'people' => [],
            'products' => ['sort_field' => 'price', 'sort_dir' => 'desc'],
            'pages' => ['structure' => ['max_depth' => 3]],
        ] );
        $this->entries( [
            ['id' => 'old', 'collection' => 'news', 'date' => '2020-01-01 10:00:00', 'data' => ['title' => 'A']],
            ['id' => 'new', 'collection' => 'news', 'date' => '2024-01-01 10:00:00', 'data' => ['title' => 'B']],
            ['id' => 'zoe', 'collection' => 'people', 'data' => ['title' => 'Zoe']],
            ['id' => 'ann', 'collection' => 'people', 'data' => ['title' => 'Ann']],
            ['id' => 'cheap', 'collection' => 'products', 'data' => ['title' => 'Cheap', 'price' => 5]],
            ['id' => 'pricey', 'collection' => 'products', 'data' => ['title' => 'Pricey', 'price' => 50]],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['news', 'people', 'products', 'pages', 'other'] );

        // dated collections are sorted by date descending, others by title or their sort settings
        $this->assertSame( ['new', 'old'], $reader->sorted( 'news' ) );
        $this->assertSame( ['ann', 'zoe'], $reader->sorted( 'people' ) );
        $this->assertSame( ['pricey', 'cheap'], $reader->sorted( 'products' ) );
        $this->assertNull( $reader->sorted( 'pages' ) );
        $this->assertNull( $reader->sorted( 'other' ) );
    }


    public function testReaderParentTree(): void
    {
        $this->entries( [
            ['id' => 'home', 'order' => 1, 'data' => []],
            ['id' => 'about', 'order' => 2, 'data' => []],
            ['id' => 'team', 'order' => 3, 'data' => ['parent' => 'about']],
            ['id' => 'loop', 'order' => 4, 'data' => ['parent' => 'loop']],
            ['id' => 'orphan', 'order' => 5, 'data' => ['parent' => 'gone']],
        ] );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );

        $this->assertSame( [
            ['entry' => 'home'],
            ['entry' => 'about', 'children' => [['entry' => 'team']]],
            ['entry' => 'loop'],
            ['entry' => 'orphan'],
        ], $reader->parentTree( 'pages' ) );
        $this->assertSame( [], $reader->parentTree( 'news' ) );
    }


    public function testReaderAssets(): void
    {
        $this->asset( 'assets', 'img/a.jpg', ['title' => 'Title A', 'alt' => 'Alt A'], 'image/jpeg' );
        $this->asset( 'assets', 'img/b.png', ['alt' => 'Alt B'] );
        $this->asset( 'media', 'img/a.jpg' );
        $reader = new Reader( DB::connection( 'statamic' ), 'en', ['pages'] );

        $db = DB::connection( 'statamic' );
        $reader->prefetchAssets( ['assets::img/a.jpg', 'assets::img/b.png', 'media::img/a.jpg', 'assets::img/gone.jpg'] );
        $db->enableQueryLog();

        $this->assertSame( ['name' => 'Title A', 'extension' => 'jpg', 'mime' => 'image/jpeg', 'alt' => 'Alt A'], $reader->asset( 'assets', 'img/a.jpg' ) );
        $this->assertSame( ['name' => 'Alt B', 'extension' => 'png', 'mime' => '', 'alt' => 'Alt B'], $reader->asset( 'assets', 'img/b.png' ) );
        $this->assertSame( ['name' => 'a', 'extension' => 'jpg', 'mime' => '', 'alt' => ''], $reader->asset( 'media', 'img/a.jpg' ) );
        $this->assertNull( $reader->asset( 'assets', 'img/gone.jpg' ) );
        // prefetched assets aren't fetched again
        $this->assertSame( [], $db->getQueryLog() );
        $db->disableQueryLog();
    }


    public function testMarkdownConvertersAreReused(): void
    {
        $spy = new class extends Markdown
        {
            public static int $builds = 0;
            protected static array $converters = [];
            protected static array $gfm = [];

            protected static function converter( bool $escape, bool $breaks, bool $links, bool $smart ): \League\CommonMark\MarkdownConverter
            {
                static::$builds++;
                return parent::converter( $escape, $breaks, $links, $smart );
            }

            protected static function gfmConverter( array $options ): \League\CommonMark\GithubFlavoredMarkdownConverter
            {
                static::$builds++;
                return parent::gfmConverter( $options );
            }
        };

        $settings = ['type' => 'markdown', 'breaks' => true];
        $refs = "Text[^1] and [link][ref]\n\n[^1]: Note\n\n[ref]: https://a.test";
        $html = $spy::html( $refs, $settings );

        for( $i = 0; $i < 5; $i++ )
        {
            // footnotes and link reference definitions of previous documents don't leak into others
            $this->assertSame( "<p>Text[^1] and [link][ref]</p>\n", $spy::html( 'Text[^1] and [link][ref]', $settings ) );
            $this->assertSame( $html, $spy::html( $refs, $settings ) );
            $this->assertSame( "<p>a <sup>b</sup></p>\n", $spy::toHtml( 'a <sup>b</sup>', $settings ) );
            $this->assertSame( "<p>a <sup>b</sup></p>\n", $spy::gfm( 'a <sup>b</sup>' ) );
        }

        // one converter per settings and options, i.e. html(), toHtml() and gfm() without options
        $this->assertSame( 3, $spy::$builds );
        $this->assertSame( Str::markdown( 'a <sup>b</sup> [x][y]' ), Markdown::gfm( 'a <sup>b</sup> [x][y]' ) );
    }


    /**
     * Returns the content converter which records the imported assets and the warnings.
     *
     * @param array<string, string>|null $warnings Warnings by key
     * @param \Closure|null $asset Returns the file ID of the asset or NULL to record the asset and use "file-" and the asset
     * @param array<int, string> $fields Fields whose content is imported
     */
    protected function content( ?array &$warnings = null, ?\Closure $asset = null, array $fields = Content::FIELDS ): Content
    {
        return new Content( $asset ?? function( string $asset, string $alt = '' ) {
            $this->imported[] = [$asset, $alt];
            return 'file-' . $asset;
        }, fn( string $ref ) => $ref === 'entry::about' ? '/about' : null, 'assets', $fields, function( string $key, string $msg ) use ( &$warnings ) {
            $warnings[$key] = $msg;
        } );
    }


    /**
     * Returns the types and data of the elements, image elements with their file ID only.
     *
     * @param array{elements: array<int, array<string, mixed>>} $result Converted content
     * @return array<int, array{0: mixed, 1: mixed}>
     */
    protected function data( array $result ): array
    {
        return array_map( fn( $el ) => [$el['type'] ?? null, ( $el['type'] ?? null ) === 'image' ? $el['data']['file']['id'] ?? null : $el['data'] ?? null], $result['elements'] );
    }
}
