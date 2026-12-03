<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Import\Drupal;
use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Html;
use Aimeos\Cms\Import\Tags;


/**
 * Tests for the shared HTML parser of the importers.
 */
class HtmlTest extends ImportTestAbstract
{
    public function testSharedHtmlParserPreservesElementMapping(): void
    {
        $tags = [];
        $html = new Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return 'file-1';
        } );
        $result = $html->elements( "<h2>Heading</h2><p>Body</p><img src=\"image.jpg\" />\r\n\r\n<pre class=\"language-PHP\"><code>&lt;?php</code></pre>" );

        $this->assertSame( ['heading', 'html', 'image', 'code'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['file-1'], $result['fileIds'] );
        $this->assertSame( ['<img src="image.jpg" />'], $tags );
        $this->assertSame( ['language' => 'php', 'text' => '<?php'], $result['elements'][3]['data'] );

        foreach( ['<img src="image.jpg">', '<img src="image.jpg" />', '<IMG SRC="image.jpg" alt="Image">'] as $code ) {
            $this->assertSame( ['image'], array_column( $html->elements( $code )['elements'], 'type' ), $code );
        }

        $this->assertSame( ['image', 'html'], array_column( $html->elements( '<p><img src="image.jpg"> Text</p>' )['elements'], 'type' ) );
        $this->assertSame( ['html'], array_column( $html->elements( '<p>Text <imgx src="image.jpg"></p>' )['elements'], 'type' ) );
        // the same image tags are found everywhere, other tags starting with "img" aren't images
        $tags = [];
        $this->assertNotContains( 'image', array_column( $html->elements( '<imgx src="image.jpg">' )['elements'], 'type' ) );
        $this->assertSame( ['html'], array_column( $html->elements( '<p><a href="/"><imgx src="image.jpg"></a> Text</p>' )['elements'], 'type' ) );
        $this->assertSame( [], $tags );
        $this->assertSame( ['image'], array_column( $html->elements( "<IMG\nsrc=\"image.jpg\">" )['elements'], 'type' ) );
        $this->assertSame( ['html', 'image', 'html'], array_column( $html->elements( '<p>Text <img> more</p>' )['elements'], 'type' ) );
        $this->assertSame( ["<IMG\nsrc=\"image.jpg\">", '<img>'], $tags );
        $this->assertNull( $html->text( '<p> </p>' ) );
        $this->assertSame( '<p>Text</p>', $html->text( ' <p>Text</p> ' )['elements'][0]['data']['text'] ?? null );
    }



    public function testSharedHtmlParserImportsImagesInFiguresAndKeepsFailedOnes(): void
    {
        $tags = [];
        $html = new Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return str_contains( $tag, 'fail' ) ? null : 'file-1';
        } );

        // unlinked images after the caption are found, the caption becomes the Markdown text
        $result = $html->elements( '<figure><figcaption>Cap <b>bold</b></figcaption><img src="x.jpg"></figure>' );
        $this->assertSame( ['image-text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['text' => 'Cap **bold**', 'file' => Elements::file( 'file-1' )], $result['elements'][0]['data'] );
        $this->assertSame( ['<img src="x.jpg">'], $tags );

        // captions after the image are kept too, image-text elements have no link, so the link target is lost
        $result = $html->elements( '<figure><img src="x.jpg"><figcaption>Cap</figcaption></figure><figure><a href="big.jpg"><img src="x.jpg"></a><figcaption>Big</figcaption></figure>' );
        $this->assertSame( ['Cap', 'Big'], array_map( fn( $el ) => $el['data']['text'] ?? null, $result['elements'] ) );

        // images of a figure which can't be imported are removed, the caption is kept
        $result = $html->elements( '<figure><figcaption>Cap</figcaption><img src="fail.jpg"></figure>' );
        $this->assertSame( ['html'], array_column( $result['elements'], 'type' ) );
        $this->assertStringNotContainsString( '<img', $result['elements'][0]['data']['text'] );
        $this->assertStringContainsString( 'Cap', $result['elements'][0]['data']['text'] );

        // images which can't be imported are tried once and the link is kept with the alternative text
        $tags = [];
        $result = $html->elements( '<a href="https://x.org/"><img src="fail.jpg" alt="A &amp; B"></a>' );
        $this->assertSame( ['<a href="https://x.org/"><img src="fail.jpg" alt="A &amp; B"></a>'], $tags );
        $this->assertSame( ['html'], array_column( $result['elements'], 'type' ) );
        $this->assertStringContainsString( '<a href="https://x.org/">A &amp; B</a>', $result['elements'][0]['data']['text'] );

        // links without alternative text and bare images which can't be imported are removed
        $tags = [];
        $this->assertSame( [], $html->elements( '<a href="/"><img src="fail.jpg"></a><img src="fail.jpg">' )['elements'] );
        $this->assertCount( 2, $tags );
        $this->assertSame( [], $html->elements( '<p><img src="fail.jpg"></p>' )['elements'] );
        $result = $html->elements( '<figure><figcaption>Cap</figcaption><a href="/x"><img src="fail.jpg" alt="Alt"></a></figure>' );
        $this->assertStringContainsString( '<a href="/x">Alt</a>', $result['elements'][0]['data']['text'] ?? '' );

        // links around text and the image keep their closing tag
        $result = $html->elements( '<figure><a href="/x">Text <img src="x.jpg"></a></figure>' );
        $this->assertSame( ['text' => '[Text](/x)', 'file' => Elements::file( 'file-1' )], $result['elements'][0]['data'] );

        // the remaining HTML of the image-text element is converted to Markdown, so no raw HTML is left
        $result = $html->elements( '<figure><figcaption><script>alert(1)</script><i>Cap</i></figcaption><img src="x.jpg"></figure>' );
        $this->assertStringNotContainsString( '<', $result['elements'][0]['data']['text'] );
    }



    public function testSharedHtmlParserKeepsContentOfFigures(): void
    {
        $tags = [];
        $html = new Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return str_contains( $tag, 'fail' ) ? null : 'file-1';
        } );

        // figures starting with the image keep their text like the ones starting with the caption, further images follow
        $result = $html->elements( '<figure><img src="x.jpg"><p>Text</p><img src="b.jpg"><figcaption>Cap</figcaption></figure>' );
        $this->assertSame( ['image-text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( "Text\n\nCap", $result['elements'][0]['data']['text'] ?? null );
        $this->assertSame( ['<img src="x.jpg">', '<img src="b.jpg">'], $tags );
        $result = $html->elements( '<figure><figcaption>Cap</figcaption><img src="x.jpg"><p>Text</p></figure>' );
        $this->assertSame( "Cap\n\nText", $result['elements'][0]['data']['text'] ?? null );

        // figures with only the image and the caption are still images with the caption as text
        $result = $html->elements( '<figure class="f"> <a href="/big.jpg"> <img src="x.jpg"> </a> <figcaption>Cap</figcaption> </figure>' );
        $this->assertSame( ['image-text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'Cap', $result['elements'][0]['data']['text'] ?? null );
        $this->assertSame( ['image'], array_column( $html->elements( '<figure><img src="x.jpg"></figure>' )['elements'], 'type' ) );

        // block structure like tables is kept as HTML after the image instead of being converted to Markdown
        $result = $html->elements( '<figure><table><tr><td><img src="x.jpg"></td><td>A</td></tr></table><figcaption>Cap</figcaption></figure>' );
        $this->assertSame( ['image', 'html'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['file-1'], $result['fileIds'] );
        $text = $result['elements'][1]['data']['text'] ?? '';
        $this->assertStringContainsString( '<td>A</td>', $text );
        $this->assertStringContainsString( '<p>Cap</p>', $text );
        $this->assertStringNotContainsString( '<img', $text );
        $result = $html->elements( '<figure><img src="x.jpg"><blockquote><p>Quote</p></blockquote><img src="b.jpg"></figure>' );
        $this->assertSame( ['image', 'html', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<blockquote><p>Quote</p></blockquote>', $result['elements'][1]['data']['text'] ?? null );

        // the link text of failed linked images isn't glued to the caption
        $result = $html->elements( '<figure><a href="/x"><img src="fail.jpg" alt="Al"></a><figcaption>Cap</figcaption></figure>' );
        $this->assertSame( ['html'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<p><a href="/x">Al</a></p><p>Cap</p>', $result['elements'][0]['data']['text'] ?? null );
        $result = $html->elements( '<figure><figcaption>Cap</figcaption><img src="fail.jpg"><p>Text</p></figure>' );
        $this->assertSame( '<p>Cap</p><p>Text</p>', $result['elements'][0]['data']['text'] ?? null );

        // further images of figures whose first image fails are imported as images after the text instead of being
        // hotlinked, links containing only them are removed from the text, links with text are kept
        $tags = [];
        $result = $html->elements( '<figure><img src="fail.jpg"><p>Hi</p><img src="b.jpg"><p><a href="/y"><img src="c.jpg"></a> <a href="/z">Z <img src="d.jpg"></a></p></figure>' );
        $this->assertSame( ['<img src="fail.jpg">', '<img src="b.jpg">', '<a href="/y"><img src="c.jpg"></a>', '<img src="d.jpg">'], $tags );
        $this->assertSame( ['html', 'image', 'image', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertStringNotContainsString( '<img', $result['elements'][0]['data']['text'] ?? '<img' );
        $this->assertSame( '<p>Hi</p><p> <a href="/z">Z </a></p>', $result['elements'][0]['data']['text'] ?? null );

        // further linked images in the text of image-text elements don't leave empty Markdown links
        $result = $html->elements( '<figure><img src="a.jpg"><p>Text <a href="/y"><img src="b.jpg"></a> after</p></figure>' );
        $this->assertSame( ['image-text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'Text  after', $result['elements'][0]['data']['text'] ?? null );

        // only the figure tags are removed, the divs inside are kept for the HTML element
        $result = $html->elements( '<figure><div class="wrap"><img src="fail.jpg"><p>Hi</p></div><figcaption>Cap</figcaption></figure>' );
        $this->assertSame( '<div class="wrap"><p>Hi</p></div><p>Cap</p>', $result['elements'][0]['data']['text'] ?? null );
        $result = $html->elements( '<figure><div><img src="x.jpg"><table><tr><td>A</td></tr></table></div></figure>' );
        $this->assertSame( ['image', 'html'], array_column( $result['elements'], 'type' ) );
        $this->assertStringStartsWith( '<div><table>', $result['elements'][1]['data']['text'] ?? '' );
        $result = $html->elements( '<figure><div class="wrap"><img src="x.jpg"><p>Text</p></div></figure>' );
        $this->assertSame( 'Text', $result['elements'][0]['data']['text'] ?? null );
    }



    public function testSharedHtmlParserImportsAllImagesOfFigures(): void
    {
        $tags = [];
        $html = new Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return str_contains( $tag, 'fail' ) ? null : 'file-' . count( $tags );
        } );

        // all images of figures are imported, the further ones become images after the first image with the caption
        $result = $html->elements( '<figure><img src="a.jpg"><img src="b.jpg"><figcaption>Two</figcaption></figure>' );
        $this->assertSame( ['<img src="a.jpg">', '<img src="b.jpg">'], $tags );
        $this->assertSame( ['image-text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['text' => 'Two', 'file' => Elements::file( 'file-1' )], $result['elements'][0]['data'] );
        $this->assertSame( Elements::file( 'file-2' ), $result['elements'][1]['data']['file'] ?? null );
        $this->assertSame( ['file-1', 'file-2'], $result['fileIds'] );

        // further images which can't be imported are dropped
        $tags = [];
        $result = $html->elements( '<figure><img src="a.jpg"><img src="fail.jpg"><figcaption>Two</figcaption></figure>' );
        $this->assertSame( ['<img src="a.jpg">', '<img src="fail.jpg">'], $tags );
        $this->assertSame( ['image-text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( ['file-1'], $result['fileIds'] );

        // if the first image fails, the caption is kept as text followed by the further images
        $tags = [];
        $result = $html->elements( '<figure><img src="fail.jpg"><img src="b.jpg"><figcaption>Two</figcaption></figure>' );
        $this->assertSame( ['html', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<p>Two</p>', $result['elements'][0]['data']['text'] ?? null );
        $this->assertSame( ['file-2'], $result['fileIds'] );
    }



    public function testSharedHtmlParserKeepsListsAndTablesWithImages(): void
    {
        $tags = [];
        $html = new Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return str_contains( $tag, 'fail' ) ? null : 'file-' . count( $tags );
        } );
        $data = fn( array $result ) => array_map( fn( $element ) => [$element['type'], $element['data']['text'] ?? $element['data']['file']['id'] ?? ''], $result['elements'] );

        // lists like the custom fields of Joomla articles stay intact, their images become image elements after them
        $result = $html->elements( '<p>Intro</p><ul class="fields"><li><strong>Author: </strong>Ann</li><li><strong>Photo: </strong><a href="/big"><img src="images/a.jpg"></a></li>'
            . '<li><strong>Year: </strong>2020</li></ul><p>Outro</p>' );
        $this->assertSame( [
            ['html', '<p>Intro</p>'],
            ['html', '<ul class="fields"><li><strong>Author: </strong>Ann</li><li><strong>Photo: </strong></li><li><strong>Year: </strong>2020</li></ul>'],
            ['image', 'file-1'],
            ['html', '<p>Outro</p>'],
        ], $data( $result ) );
        $this->assertSame( ['file-1'], $result['fileIds'] );
        $this->assertSame( ['<a href="/big"><img src="images/a.jpg"></a>'], $tags );

        // nested lists and tables are matched as a whole, images which can't be imported are dropped
        $tags = [];
        $result = $html->elements( "<table><tr><td><ul><li><img src=\"b.jpg\"></li></ul></td>\n\n<td><img src=\"fail.jpg\"></td></tr></table>" );
        $this->assertSame( [['html', "<table><tr><td><ul><li></li></ul></td>\n\n<td></td></tr></table>"], ['image', 'file-1']], $data( $result ) );
        // lists without images aren't split at blank lines and stay part of the text around them
        $this->assertSame( [['html', "<p>A</p><ul><li>B</li>\n\n<li>C</li></ul>"]], $data( $html->elements( "<p>A</p><ul><li>B</li>\n\n<li>C</li></ul>" ) ) );
    }



    public function testSharedHtmlParserRemovesNestedEmptyTagsAtStartAndEnd(): void
    {
        $html = new Html( fn( string $tag ) => 'file-1' );

        $this->assertNull( $html->text( '<div class="row"><div class="col"></div></div>' ) );
        $this->assertNull( $html->text( '<p><span></span></p><p><strong> </strong></p>' ) );
        // empty inline tags with attributes may be icons, so they are kept
        $this->assertSame( '<p><span class="x"></span></p>', $html->text( '<p><span class="x"></span></p><p><strong> </strong></p>' )['elements'][0]['data']['text'] ?? null );
        $this->assertSame( '<p>Text</p>', $html->text( '<div><p><em></em></p></div><p>Text</p><p><b></b></p>' )['elements'][0]['data']['text'] ?? null );
        $this->assertSame( '<div><p>Text</p></div>', $html->text( '<div><p><span></span>Text</p><p></p></div>' )['elements'][0]['data']['text'] ?? null );
        // empty paragraphs between the content are kept as spacers, links with targets too
        $this->assertSame( '<p>A</p><p></p><p>B</p>', $html->text( '<p>A</p><p></p><p>B</p>' )['elements'][0]['data']['text'] ?? null );
        $this->assertSame( '<p><a href="/x"></a></p>', $html->text( '<p><a href="/x"></a></p>' )['elements'][0]['data']['text'] ?? null );

        // the text before an image in a paragraph of a container doesn't keep the empty paragraph of the image
        $drupal = new Drupal\Html( fn( string $tag ) => 'image-1', fn() => null, fn() => null, fn() => null );
        $result = $drupal->elements( '<div class="text"><p>Intro</p><p><img src="a.jpg"></p></div>' );
        $this->assertSame( ['html', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<div class="text"><p>Intro</p></div>', $result['elements'][0]['data']['text'] );
    }



    public function testSharedHtmlParserUnwrapsFiguresWithoutImagesAndNestedFigures(): void
    {
        $html = new Html( fn( string $tag ) => 'file-1' );
        $data = fn( array $result ) => array_map( fn( $element ) => [$element['type'], $element['data']['text'] ?? $element['data']['file']['id'] ?? ''], $result['elements'] );

        // captions of figures without images are paragraphs after their content
        $this->assertSame( [['html', '<table><tr><td>A</td></tr></table><p>Cap</p>']],
            $data( $html->elements( '<figure class="table"><table><tr><td>A</td></tr></table><figcaption>Cap</figcaption></figure>' ) ) );
        // the figures nested in other figures are kept, the caption of the outer figure becomes a paragraph
        $this->assertSame( [['image-text', 'A'], ['image', 'file-1'], ['html', '<p>Gallery</p>']], $data( $html->elements(
            '<figure class="gallery"><figure><img src="a.jpg"><figcaption>A</figcaption></figure><figure><img src="b.jpg"></figure><figcaption>Gallery</figcaption></figure>' ) ) );

        // embedded media of figures with images are kept with the image and the caption as paragraph after them
        $drupal = new Drupal\Html( fn( string $tag ) => 'image-1', fn() => null, fn() => null, fn( string $type, string $src ) => 'video-1' );
        $this->assertSame( [['image', 'image-1'], ['video', 'video-1'], ['html', '<p>Cap</p>']],
            $data( $drupal->elements( '<figure><img src="a.jpg"><video src="/a.mp4"></video><figcaption>Cap</figcaption></figure>' ) ) );
        // the captions of nested media figures are paragraphs after their media
        $this->assertSame( [['video', 'video-1'], ['html', '<p>In</p>'], ['html', '<p>Out</p>']],
            $data( $drupal->elements( '<figure class="outer"><figure><video src="/a.mp4"></video><figcaption>In</figcaption></figure><figcaption>Out</figcaption></figure>' ) ) );
    }


    public function testSharedHtmlParserUnwrapsDeeplyNestedFiguresAtOnce(): void
    {
        $html = new Html( fn( string $tag ) => 'file-1' );
        $data = fn( array $result ) => array_map( fn( $element ) => [$element['type'], $element['data']['text'] ?? $element['data']['file']['id'] ?? ''], $result['elements'] );

        // the figures nested deeper than FIGURE_DEPTH are unwrapped at once instead of scanning the remaining HTML for each level
        $start = microtime( true );
        $result = $html->elements( str_repeat( '<figure>', 2000 ) . '<img src="a.jpg">' . str_repeat( '</figure>', 2000 ) );

        $this->assertLessThan( 5, microtime( true ) - $start );
        $this->assertSame( [['image', 'file-1']], $data( $result ) );

        // the captions of the deeply nested figures are paragraphs too, but in one block with the content
        $result = $html->elements( str_repeat( '<figure><figcaption>C</figcaption>', 40 ) . '<p>T</p>' . str_repeat( '</figure>', 40 ) );
        $this->assertSame( [...array_fill( 0, 32, ['html', '<p>C</p>'] ), ['html', str_repeat( '<p>C</p>', 8 ) . '<p>T</p>']], $data( $result ) );
    }



    public function testSharedHtmlParserIgnoresPlaceholderCharactersAndCleansCodeAndHeadings(): void
    {
        $html = new Html( fn( string $tag ) => 'file-1' );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );

        // control characters like the placeholders of lists and tables aren't text
        $this->assertSame( [['html', ['text' => '<p>A 5 B</p>']], ['html', ['text' => '<ul><li>C</li></ul>']]],
            $data( $html->elements( "<p>A \x025\x02 B</p>\n\n<ul><li>\x01C\x01</li></ul>" ) ) );
        // line breaks in code are kept
        $this->assertSame( [['code', ['language' => '', 'text' => "a\nb\nc"]]], $data( $html->elements( '<pre><code>a<br>b<BR />c</code></pre>' ) ) );
        // languages with other characters than letters and digits aren't cut off
        foreach( ['objective-c', 'c++', 'c#'] as $lang ) {
            $this->assertSame( [['code', ['language' => $lang, 'text' => 'x']]], $data( $html->elements( '<pre class="language-' . $lang . '"><code>x</code></pre>' ) ) );
        }
        // only whole classes are languages, not the end of other classes
        $this->assertSame( [['code', ['language' => '', 'text' => 'x']]], $data( $html->elements( '<pre class="no-language-js"><code>x</code></pre>' ) ) );
        // line breaks and indentation of the HTML aren't part of the heading
        $this->assertSame( [['heading', ['level' => 2, 'title' => 'A long title']]], $data( $html->elements( "<h2>\n  A long\n  <b>title</b>\n</h2>" ) ) );
        // line breaks in headings separate the words
        $this->assertSame( [['heading', ['level' => 2, 'title' => 'Hello World']]], $data( $html->elements( '<h2>Hello<br>World</h2>' ) ) );
    }


    public function testHtmlUnquotedAttributeValuesContainEqualsSigns(): void
    {
        // like in browsers, unquoted values only end at whitespace or ">" but a "/" before ">" closes the tag
        $this->assertSame( ['src' => 'photo.jpg?w=300&h=2', 'alt' => 'x'], Tags::source( '<img src=photo.jpg?w=300&h=2 alt=x>' ) );
        $this->assertSame( 'a.jpg', Tags::attribute( '<img src=a.jpg/>', 'src' ) );
        $this->assertSame( '20', Tags::attribute( '<img src=a.jpg width=20/>', 'width' ) );
        $this->assertSame( '/x/y', Tags::attribute( '<a href=/x/y/>', 'href' ) );
        $this->assertSame( '<img src=a.jpg/>', Tags::remove( '<img src=a.jpg width=20/>', ['width'] ) );
    }


    public function testHtmlSourceReturnsSourceAndAlt(): void
    {
        $this->assertSame( ['src' => 'a.png', 'alt' => 'Alt'], Tags::source( '<IMG SRC="a.png" alt="Alt">' ) );
        $this->assertSame( ['src' => 'b.png', 'alt' => ''], Tags::source( "<img src='b.png'>" ) );
        // unquoted attribute values are allowed in HTML
        $this->assertSame( ['src' => 'c.png', 'alt' => 'C&amp;D'], Tags::source( '<img src=c.png alt=C&amp;D>' ) );
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img data-src=real.png src = "placeholder.gif">' ) );
        $this->assertSame( '', Tags::attribute( '<img alt src="a.png">', 'alt' ) );
        $this->assertNull( Tags::source( '<img alt="x">' ) );
        // the real sources of lazy loaded images are preferred to the placeholder in "src"
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img data-src="real.png" src="placeholder.gif">' ) );
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img src="placeholder.gif" data-lazy-src="real.png">' ) );
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img data-original="real.png" src="placeholder.gif">' ) );
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img src="" data-src="real.png">' ) );
        $this->assertSame( ['src' => 'lazy.png', 'alt' => ''], Tags::source( '<img data-src="lazy.png">' ) );
        // empty lazy load attributes use "src" and "src=" isn't matched within other attribute values
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img data-src=" " src="real.png">' ) );
        // placeholders with data: URIs in the lazy load attributes are skipped, the ones in "src" are returned as last resort
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img data-src="data:image/gif;base64,R0lG" src="real.png">' ) );
        $this->assertSame( ['src' => 'lazy.png', 'alt' => ''], Tags::source( '<img data-src=" DATA:image/gif;base64,R0lG" data-original="lazy.png" src="data:image/gif;base64,R0lG">' ) );
        $this->assertSame( ['src' => 'data:image/png;base64,AAAA', 'alt' => ''], Tags::source( '<img data-src="data:image/gif;base64,R0lG" src="data:image/png;base64,AAAA">' ) );
        $this->assertNull( Tags::source( '<img data-src="data:image/gif;base64,R0lG">' ) );
        $this->assertSame( ['src' => 'real.png', 'alt' => ''], Tags::source( '<img title="x src=y.png" src="real.png">' ) );
        $this->assertNull( Tags::source( '<img src="" data-src="">' ) );
        // spaces around the equal sign are allowed like in HTML and the values keep their HTML entities
        $this->assertSame( ['src' => 'c.png?a=1&amp;b=2', 'alt' => 'A &amp; B'], Tags::source( '<img src = "c.png?a=1&amp;b=2" alt =\'A &amp; B\'>' ) );
        $this->assertNull( Tags::source( '<img src="">' ) );
    }


    public function testHtmlTextRemovesEmptyTagsInLinearTime(): void
    {
        $html = new Html( fn( string $tag ) => 'file-1' );

        // runs of empty tags at the start aren't removed one by one, scanning the whole block again each time,
        // so four times the tags take about four times as long instead of 16 times, independent of the speed of the machine
        $time = function( int $num ) use ( $html, &$result ): float {
            $start = microtime( true );
            $result = $html->text( str_repeat( '<span></span>', $num ) . 'x' );
            return microtime( true ) - $start;
        };

        $this->assertLessThan( 8 * $time( 10000 ), $time( 40000 ) );
        $this->assertSame( 'x', $result['elements'][0]['data']['text'] ?? null );

        // nested empty tags are removed at the start and the end, the whitespace before the ones at the start too
        $result = $html->text( '<div class="a"> <p> <b></b> </p> <span></span> x <i></i> <p><em> </em></p> </div>' );
        $this->assertSame( '<div class="a"> x   </div>', $result['elements'][0]['data']['text'] ?? null );
        $this->assertNull( $html->text( '<div><p><span></span></p> <b> </b></div>' ) );
    }
}
