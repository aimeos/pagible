<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\Drupal;

use Aimeos\Cms\Import\Drupal;
use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Tags;
use Tests\ImportTestAbstract;


/**
 * Tests for the Drupal HTML parser.
 */
class HtmlTest extends ImportTestAbstract
{
    public function testAlignmentUsesWholeClassNamesAndFloatStyles(): void
    {
        // alignment values and classes ending in alignment classes
        foreach( ['left', 'img align-left', 'alignleft', 'media-wysiwyg-align-left', 'pull-left', 'float-left', 'text-left'] as $class ) {
            $this->assertSame( 'left', Drupal\Html::alignment( $class, '' ), $class );
        }

        // classes which only contain the direction don't align, the float style does with spaces around the colon too
        foreach( ['border-left', 'col-left-sidebar', 'left-col', 'lefty', 'margin-left'] as $class ) {
            $this->assertSame( '', Drupal\Html::alignment( $class, '' ), $class );
        }

        $this->assertSame( 'right', Drupal\Html::alignment( 'border-left', 'margin-left: 0; float : right' ) );
        $this->assertSame( 'left', Drupal\Html::alignment( '', 'FLOAT:left' ) );
        $this->assertSame( '', Drupal\Html::alignment( '', 'margin-left: 1em' ) );

        $html = new Drupal\Html( fn( string $tag ) => 'image-1', fn() => null, fn() => null, fn() => null );
        $result = $html->elements( '<img src="a.jpg" class="border-left"><p>Text</p><img src="b.jpg" style="float : right"><p>Next</p>' );

        $this->assertSame( ['image', 'html', 'image-text'], array_column( $result['elements'], 'type' ) );
    }


    public function testDrupalHtmlParserUsesHandlers(): void
    {
        $calls = [];
        $html = new Drupal\Html(
            fn( string $tag ) => 'image-1',
            function( string $tag ) use ( &$calls ) {
                $calls[] = ['embed', $tag];
                return ['elements' => [Elements::create( 'file', ['file' => Elements::file( 'file-1' )] )], 'fileIds' => ['file-1']];
            },
            function( string $url, string $text ) use ( &$calls ) {
                $calls[] = ['link', $url, $text];
                return $url === 'https://example.com/doc.pdf' ? Elements::imageContent( 'file-2' ) : null;
            },
            function( string $type, string $src ) use ( &$calls ) {
                $calls[] = ['media', $type, $src];
                return 'file-3';
            }
        );

        $result = $html->elements( '<drupal-media data-entity-uuid="u1"></drupal-media><p><a href="https://example.com/doc.pdf">Doc &amp; more</a></p>'
            . "\n\n" . '<p><a href="https://example.com/page">Page</a></p><video controls><source src="/movie.mp4"></video>'
            . '<audio src="data:audio/mp3"></audio><iframe src="javascript:alert(1)"></iframe>' );

        $this->assertSame( ['file', 'image', 'html', 'video'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['file-1', 'file-2', 'file-3'], $result['fileIds'] );
        $this->assertSame( [
            ['embed', '<drupal-media data-entity-uuid="u1">'],
            ['link', 'https://example.com/doc.pdf', 'Doc & more'],
            ['link', 'https://example.com/page', 'Page'],
            ['media', 'video', '/movie.mp4'],
        ], $calls );
        $this->assertSame( ['audio' => true, 'iframe' => true], $html->removed() );
        $this->assertSame( [], $html->removed() );

        $result = $html->elements( '<p><img src="a.jpg" data-align="right" data-caption="&lt;em&gt;Cap&lt;/em&gt;"></p><img src="b.jpg" class="align-left"><p>Next</p>' );

        $this->assertSame( ['image-text', 'image-text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['text' => '*Cap*', 'file' => Elements::file( 'image-1' ), 'position' => 'end'], $result['elements'][0]['data'] );
        $this->assertSame( ['text' => 'Next', 'file' => Elements::file( 'image-1' ), 'position' => 'start'], $result['elements'][1]['data'] );

        // only the float of the style aligns the image, other properties don't make it an image-text element
        $result = $html->elements( '<img src="a.jpg" style="margin-left: 10px"><p>Next</p><img src="b.jpg" style="margin: 0; float: right"><p>Beside</p>' );
        $this->assertSame( ['image', 'html', 'image-text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'end', $result['elements'][2]['data']['position'] ?? null );

        // the caption of images which can't be imported is kept as text
        $failed = new Drupal\Html( fn( string $tag ) => null, fn() => null, fn() => null, fn() => null );
        $result = $failed->elements( '<img src="a.jpg" alt="A" data-caption="&lt;em&gt;Cap&lt;/em&gt;">' );

        $this->assertSame( ['html'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<em>Cap</em>', $result['elements'][0]['data']['text'] );
        $this->assertSame( [], $result['fileIds'] );

        $this->assertSame( 'https://www.youtube.com/watch?v=abc-1', Drupal\Html::streamUrl( 'youtube://v/abc-1' ) );
        $this->assertSame( 'https://vimeo.com/42', Drupal\Html::streamUrl( 'vimeo://v/42' ) );
        $this->assertSame( 'https://example.com/v', Drupal\Html::streamUrl( 'oembed://https%3A//example.com/v' ) );
        $this->assertSame( '', Drupal\Html::streamUrl( 'public://video.mp4' ) );
        $this->assertSame( 'a & b', Tags::decodedAttribute( '<img alt="a &amp; b">', 'alt' ) );
        $this->assertSame( '', Tags::decodedAttribute( '<img data-alt="x">', 'alt' ) );
        $this->assertSame( 'a &amp; b', Tags::attribute( '<img alt="a &amp; b">', 'alt' ) );

        // the iframe source is decoded only once, "&amp;amp;" is the encoded "&amp;" of the URL
        $iframe = $html->elements( '<iframe src="https://example.com/map?a=1&amp;amp;b=2" title="A &amp;amp; B"></iframe>' );
        $this->assertSame( '<iframe src="https://example.com/map?a=1&amp;amp;b=2" title="A &amp;amp; B" loading="lazy" allow="fullscreen; picture-in-picture" allowfullscreen></iframe>',
            $iframe['elements'][0]['data']['text'] ?? null );
    }


    public function testAutopLikeDrupal(): void
    {
        $filters = ( new \ReflectionClass( Drupal\Filters::class ) )->newInstanceWithoutConstructor();
        $autop = \Closure::bind( fn( string $text ) => $this->autop( $text ), $filters, Drupal\Filters::class );

        // the content of pre tags and comments isn't changed, block tags aren't wrapped in paragraphs
        $this->assertSame( "<pre>line1\n\nline2</pre>", $autop( "<pre>line1\n\nline2</pre>" ) );
        $this->assertSame( "<!-- note --><p>\nText</p>\n", $autop( "<!-- note -->\n\nText" ) );
        $this->assertSame( "<table>\n<tr>\n<td>A</td>\n</tr>\n</table>\n", $autop( "<table>\n<tr>\n<td>A</td>\n\n</tr>\n</table>" ) );
        $this->assertSame( "<div>\nA</p>\n<p>B\n</div>\n", $autop( "<div>\nA\n\nB\n</div>" ) );
        $this->assertSame( "<p>Text <em>x</em></p>\n<h2>T</h2>\n<p>more<br />\nlines &amp; more</p>\n", $autop( "Text <em>x</em>\n\n<h2>T</h2>\nmore\nlines & more" ) );
        $this->assertSame( "<script>a\n\nb</script><p>\nAfter</p>\n", $autop( "<script>a\n\nb</script>\n\nAfter" ) );
    }


    public function testRegexFailuresKeepTheText(): void
    {
        $warnings = [];
        $warn = function( string $msg ) use ( &$warnings ) {
            $warnings[] = $msg;
        };
        $filters = ( new \ReflectionClass( Drupal\Filters::class ) )->newInstanceWithoutConstructor();
        $content = ( new \ReflectionClass( Drupal\Content::class ) )->newInstanceWithoutConstructor();
        ( new \ReflectionProperty( Drupal\Filters::class, 'warn' ) )->setValue( $filters, $warn );
        ( new \ReflectionProperty( Drupal\Content::class, 'warn' ) )->setValue( $content, $warn );
        ( new \ReflectionProperty( Drupal\Content::class, 'site' ) )->setValue( $content, new Drupal\Site( 'https://example.com/sites/default/files', 'example.com' ) );
        $linkify = \Closure::bind( fn( string $text ) => $this->linkify( $text ), $filters, Drupal\Filters::class );
        $paragraphs = \Closure::bind( fn( string $html, string $base ) => $this->fileParagraphs( $html, $base ), $content, Drupal\Content::class );
        $autop = \Closure::bind( fn( string $text ) => $this->autop( $text ), $filters, Drupal\Filters::class );
        $linkifyHtml = \Closure::bind( fn( string $html ) => $this->linkifyHtml( $html ), $filters, Drupal\Filters::class );

        $text = 'Visit www.example.com or mail info@example.com';
        $html = '<p><a href="https://example.com/sites/default/files/a.pdf">A</a></p>';
        $blocks = "First\n \nSecond";
        $markup = '<p>Visit www.example.com</p>';
        $ini = ['pcre.jit' => ini_get( 'pcre.jit' ), 'pcre.backtrack_limit' => ini_get( 'pcre.backtrack_limit' )];

        try
        {
            ini_set( 'pcre.jit', '0' );
            ini_set( 'pcre.backtrack_limit', '1' );

            // the text is kept unchanged instead of being lost if the regular expression fails
            $linked = $linkify( $text );
            $separated = $paragraphs( $html, 'https://example.com' );
            $wrapped = $autop( $blocks );
            $linkedHtml = $linkifyHtml( $markup );
        }
        finally
        {
            foreach( $ini as $name => $value ) {
                ini_set( $name, (string) $value );
            }
        }

        $this->assertSame( $text, $linked );
        $this->assertSame( $html, $separated );
        $this->assertSame( $blocks, $wrapped );
        $this->assertSame( $markup, $linkedHtml );
        $this->assertCount( 4, $warnings );
        $this->assertStringContainsString( 'Failed to convert the URLs to links', $warnings[0] );
        $this->assertStringContainsString( 'Failed to separate the file links', $warnings[1] );
        $this->assertStringContainsString( 'Failed to add the paragraphs', $warnings[2] );
        $this->assertStringContainsString( 'Failed to convert the URLs to links', $warnings[3] );
    }
}
