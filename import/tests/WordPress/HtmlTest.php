<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\WordPress;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\WordPress;
use Tests\ImportTestAbstract;


/**
 * Tests for the WordPress block converter.
 */
class HtmlTest extends ImportTestAbstract
{
    public function testWordPressConverterMapsBlocks(): void
    {
        $files = [];
        $wp = new WordPress\Html(
            fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) && $m[1] !== 'none.png' ? 'img:' . $m[1] : null,
            function( string $url ) use ( &$files ) {
                $files[] = $url;
                return 'file:' . $url;
            }
        );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );

        $result = $wp->elements( '<!-- wp:heading --><h2>Title <em>x</em></h2><!-- /wp:heading -->'
            . '<!-- wp:paragraph --><p>Para <strong>bold</strong></p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Second</p><!-- /wp:paragraph -->'
            . '<!-- wp:code --><pre lang="PHP"><code>&lt;?php</code></pre><!-- /wp:code --><!-- wp:separator --><hr/><!-- /wp:separator -->'
            . '<!-- wp:table --><table><caption>Cap</caption><thead><tr><th>A</th></tr></thead><tbody><tr><td><i>1</i></td></tr></tbody></table><!-- /wp:table -->'
            . '<!-- wp:gallery --><figure><img src="a.png"><img src="b.png"></figure><!-- /wp:gallery -->'
            . '<!-- wp:image {"align":"left"} --><figure><img src="c.png"></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>Next</p><!-- /wp:paragraph --><!-- wp:list --><ul><li>one</li></ul><!-- /wp:list -->'
            . '<!-- wp:video --><video src="v.mp4"></video><!-- /wp:video --><!-- wp:audio --><audio src="a.mp3"></audio><!-- /wp:audio -->'
            . '<!-- wp:html --><div class="note">Note <b>text</b></div><!-- /wp:html --><!-- wp:html --><div>html</div><!-- /wp:html --><!--more-->' );

        $this->assertSame( [
            ['heading', ['level' => 2, 'title' => 'Title x']],
            ['text', ['text' => "Para **bold**\n\nSecond"]],
            ['code', ['language' => 'php', 'text' => '<?php']],
            ['text', ['text' => '---']],
            ['table', ['title' => 'Cap', 'header' => 'row', 'table' => [['A'], ['*1*']]]],
            ['slideshow', ['title' => '', 'files' => [Elements::file( 'img:a.png' ), Elements::file( 'img:b.png' )]]],
            ['image-text', ['text' => "Next\n\n- one", 'file' => Elements::file( 'img:c.png' ), 'position' => 'start']],
            ['video', ['file' => Elements::file( 'file:v.mp4' )]],
            ['audio', ['file' => Elements::file( 'file:a.mp3' )]],
            ['text', ['text' => '**Note:** Note **text**']],
            ['html', ['text' => '<div>html</div>']],
        ], $data( $result ) );
        $this->assertSame( ['img:a.png', 'img:b.png', 'img:c.png', 'file:v.mp4', 'file:a.mp3'], $result['fileIds'] );
        $this->assertSame( ['v.mp4', 'a.mp3'], $files );
        $this->assertSame( ['main'], array_values( array_unique( array_column( $result['elements'], 'group' ) ) ) );

        $result = $wp->elements( '<!-- wp:columns --><div><!-- wp:column --><div><p>Left</p></div><!-- /wp:column -->'
            . '<!-- wp:column --><div><!-- wp:image --><figure><img src="d.png"></figure><!-- /wp:image --></div><!-- /wp:column --></div><!-- /wp:columns -->'
            . '<!-- wp:columns --><div><!-- wp:column --><div><!-- wp:heading --><h4>Col</h4><!-- /wp:heading --></div><!-- /wp:column -->'
            . '<!-- wp:column --><div><!-- wp:paragraph --><p>Para</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns -->'
            . '<!-- wp:image {"align":"right"} --><figure><img src="none.png"></figure><!-- /wp:image --><!-- wp:paragraph --><p>Orphan</p><!-- /wp:paragraph -->' );

        $this->assertSame( [
            ['image-text', ['text' => 'Left', 'file' => Elements::file( 'img:d.png' ), 'position' => 'end']],
            ['heading', ['level' => 4, 'title' => 'Col']],
            ['text', ['text' => "Para\n\nOrphan"]],
        ], $data( $result ) );

        // line breaks in headings separate the words
        $result = $wp->elements( '<!-- wp:heading --><h2>Hello<br>World</h2><!-- /wp:heading --><h3>A<br />B</h3>' );

        $this->assertSame( [
            ['heading', ['level' => 2, 'title' => 'Hello World']],
            ['heading', ['level' => 3, 'title' => 'A B']],
        ], $data( $result ) );

        $result = $wp->elements( "<h1>Classic</h1>\r\n<p>First</p>\r\n\r\n<p>Second</p>\n<pre lang=\"Bash\">ls</pre>\n<div class=\"tip\">Tip</div>\n"
            . "<img src=\"e.png\" />\n<p>Inline <a href=\"/\"><img src=\"f.png\"></a> text</p>\n\n<table><tr><td>t</td></tr></table>" );

        $this->assertSame( [
            ['heading', ['level' => 1, 'title' => 'Classic']],
            ['text', ['text' => "First\n\nSecond"]],
            ['code', ['language' => 'bash', 'text' => 'ls']],
            ['text', ['text' => '**Tip:** Tip']],
            ['image', ['file' => Elements::file( 'img:e.png' )]],
            ['text', ['text' => 'Inline']],
            ['image', ['file' => Elements::file( 'img:f.png' )]],
            ['text', ['text' => 'text']],
            ['table', ['title' => '', 'header' => '', 'table' => [['t']]]],
        ], $data( $result ) );

        $this->assertNull( $wp->text( ' ' ) );

        $this->assertSame( 'Intro & more', WordPress\Article::intro( "<p>Intro &amp;\n <b>more</b></p><!--more--><p>Rest</p>" ) );
        $this->assertSame( str_repeat( 'a', 299 ) . '…', WordPress\Article::intro( str_repeat( 'a', 301 ) ) );
        // longer texts end after the last complete word like the excerpts of WordPress
        $this->assertSame( str_repeat( 'a', 290 ) . ' bb…', WordPress\Article::intro( str_repeat( 'a', 290 ) . ' bb cccccccccccc' ) );
        $this->assertSame( str_repeat( 'a', 290 ) . ' bbbbbbbb…', WordPress\Article::intro( str_repeat( 'a', 290 ) . ' bbbbbbbb ccc' ) );
        $this->assertSame( str_repeat( 'a', 300 ), WordPress\Article::intro( str_repeat( 'a', 300 ) ) );

        $article = WordPress\Article::element( 'Intro', 'cover', 'preview' );
        $this->assertSame( ['type' => 'article', 'group' => 'main', 'files' => ['cover'], 'data' => ['text' => 'Intro', 'file' => ['id' => 'cover', 'type' => 'file']]],
            array_diff_key( $article, ['id' => 1] ) );
        $this->assertNotEmpty( $article['id'] );
        $this->assertSame( ['preview'], WordPress\Article::element( 'Intro', null, 'preview' )['files'] );
        $this->assertSame( ['text' => 'Intro'], WordPress\Article::element( 'Intro', null, 'preview' )['data'] );
        $this->assertSame( [], WordPress\Article::element( 'Intro', null )['files'] );
        $this->assertSame( ['elements' => [], 'fileIds' => []], $wp->elements( '' ) );
    }

    public function testAlignedImagesWithCaptionsLinksAndEmbeds(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) && $m[1] !== 'none.png' ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );
        $link = '{"align":"left","linkDestination":"custom"}';

        // the caption of aligned images is kept before the text floating around them
        $result = $wp->elements( '<!-- wp:image {"align":"right"} --><figure><img src="a.png"><figcaption>Caption <em>A</em></figcaption></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>Next</p><!-- /wp:paragraph -->' );
        $this->assertSame( [['image-text', ['text' => "Caption *A*\n\nNext", 'file' => Elements::file( 'img:a.png' ), 'position' => 'end']]], $data( $result ) );

        // the paragraphs floating around linked images don't become the link, only the caption of images without text does
        $result = $wp->elements( '<!-- wp:image ' . $link . ' --><figure><a href="https://shop.example/p"><img src="b.png" alt="Shoe"></a></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>Beside</p><!-- /wp:paragraph -->' );
        $this->assertSame( [['image-text', ['text' => "Beside\n\n[Shoe](https://shop.example/p)", 'file' => Elements::file( 'img:b.png' ), 'position' => 'start']]], $data( $result ) );

        $result = $wp->elements( '<!-- wp:image ' . $link . ' --><figure><a href="https://shop.example/p"><img src="b.png" alt="Shoe"></a><figcaption>Buy</figcaption></figure><!-- /wp:image -->' );
        $this->assertSame( [['image-text', ['text' => '[Buy](https://shop.example/p)', 'file' => Elements::file( 'img:b.png' ), 'position' => 'start']]], $data( $result ) );

        // the alternative text and link of images which can't be imported are kept, the HTML anchor of the image is available
        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure id="shoe"><a href="https://shop.example/p"><img src="none.png" alt="Shoe"></a></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
        $this->assertSame( [['text', ['text' => "[Shoe](https://shop.example/p)\n\nText"]]], $data( $result ) );

        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure id="photo"><img src="c.png"></figure><!-- /wp:image --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->'
            . '<!-- wp:paragraph --><p><a href="#photo">Up</a></p><!-- /wp:paragraph -->' );
        $this->assertSame( 'image-text', $result['elements'][0]['type'] );
        $this->assertStringContainsString( '](#' . $result['elements'][0]['id'] . ')', $result['elements'][0]['data']['text'] );

        // URLs embedded by WordPress aren't text floating around the image
        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure><img src="d.png"></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>Intro</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>https://www.youtube.com/watch?v=abc</p><!-- /wp:paragraph -->' );
        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'Intro', $result['elements'][0]['data']['text'] );
        $this->assertSame( '[https://www.youtube.com/watch?v=abc](https://www.youtube.com/watch?v=abc)', $result['elements'][1]['data']['text'] );
    }


    public function testColumnsWithSeveralImagesKeepAllImages(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div><!-- wp:image --><figure>' . $html . '</figure><!-- /wp:image --></div><!-- /wp:column -->';

        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( '<img src="a.png" alt="A">' ) . $column( '<a href="/x"><img src="b.png" alt="B"></a>' )
            . '<!-- wp:column --><div><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns -->' );

        $this->assertSame( ['img:a.png', 'img:b.png'], $result['fileIds'] );
        $this->assertSame( ['image', 'image', 'text'], array_column( $result['elements'], 'type' ) );
    }


    public function testColumnsWithNestedColumns(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div class="wp-block-column">' . $html . '</div><!-- /wp:column -->';
        $para = fn( string $text ) => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';

        // the inner column end of nested columns doesn't end the outer column
        $result = $wp->elements( '<!-- wp:columns --><div class="wp-block-columns">'
            . $column( '<!-- wp:columns --><div class="wp-block-columns">' . $column( $para( 'A' ) ) . $column( $para( 'B' ) ) . '</div><!-- /wp:columns -->' . $para( 'AFTER' ) )
            . $column( $para( 'Right' ) ) . '</div><!-- /wp:columns -->' );

        $this->assertSame( [['text', ['text' => "A\n\nB\n\nAFTER\n\nRight"]]], array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );

        // empty columns before the image column don't move the image to the end
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( '' ) . $column( '<!-- wp:image --><figure><img src="a.png"></figure><!-- /wp:image -->' )
            . $column( $para( 'Text' ) ) . '</div><!-- /wp:columns -->' );

        $this->assertSame( [['image-text', ['text' => 'Text', 'file' => Elements::file( 'img:a.png' ), 'position' => 'start']]],
            array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );
    }


    public function testColumnsKeepContentWhichIsntText(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div class="wp-block-column">' . $html . '</div><!-- /wp:column -->';
        $image = '<!-- wp:image --><figure><img src="a.png"></figure><!-- /wp:image -->';
        $types = fn( string $html ) => array_column( $wp->elements( '<!-- wp:columns --><div>' . $column( $image ) . $column( $html ) . '</div><!-- /wp:columns -->' )['elements'], 'type' );

        // images with caption, tables, buttons, inline images and shortcodes aren't lost in the text of an image-text element
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( $image )
            . $column( '<!-- wp:image --><figure><img src="b.png"><figcaption>Caption</figcaption></figure><!-- /wp:image -->' ) . '</div><!-- /wp:columns -->' );
        $this->assertSame( ['img:a.png', 'img:b.png'], $result['fileIds'] );

        // the caption of the image isn't lost in the text beside
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( '<!-- wp:image --><figure><img src="b.png"><figcaption>Caption</figcaption></figure><!-- /wp:image -->' )
            . $column( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:columns -->' );
        $this->assertStringContainsString( 'Caption', json_encode( $result['elements'] ) ?: '' );

        $this->assertSame( ['image', 'table'], $types( '<!-- wp:table --><figure><table><tr><td>Cell</td></tr></table></figure><!-- /wp:table -->' ) );
        $this->assertSame( ['image', 'text', 'image'], $types( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- wp:image --><figure><img src="b.png"></figure><!-- /wp:image -->' ) );
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( $image ) . $column( '<!-- wp:paragraph --><p>Inline <img src="b.png"></p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:columns -->' );
        $this->assertSame( ['img:a.png', 'img:b.png'], $result['fileIds'] );
        $this->assertNotContains( 'image-text', $types( '<!-- wp:paragraph --><p>[gallery ids="1"]</p><!-- /wp:paragraph -->' ) );

        // headings, lists and quotes are text
        $this->assertSame( ['image-text'], $types( '<!-- wp:heading --><h3>Title</h3><!-- /wp:heading --><!-- wp:list --><ul><li>One</li></ul><!-- /wp:list -->'
            . '<!-- wp:quote --><blockquote><!-- wp:paragraph --><p>Quote</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote -->' ) );
    }


    public function testColumnsImageTextKeepsAnchorAndLink(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div class="wp-block-column">' . $html . '</div><!-- /wp:column -->';
        $image = '<!-- wp:image {"linkDestination":"custom"} --><figure><a href="https://shop.example/p"><img src="a.png" alt="Shoe"></a></figure><!-- /wp:image -->';
        $link = '<!-- wp:paragraph --><p><a href="#beside">Up</a></p><!-- /wp:paragraph -->';

        // the anchor of the text beside the image refers to the image-text element and the link of the image is kept
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( $image ) . $column( '<!-- wp:paragraph --><p id="beside">Beside</p><!-- /wp:paragraph -->' )
            . '</div><!-- /wp:columns -->' . $link, [], 7 );

        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'beside' ), $id = $result['elements'][0]['id'] );
        $this->assertSame( "Beside\n\n[Shoe](https://shop.example/p)", $result['elements'][0]['data']['text'] );
        $this->assertSame( "[Up](#$id)", $result['elements'][1]['data']['text'] );

        // several anchors in the columns keep their blocks separately because links from other posts only know the ID of one anchor
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( '<!-- wp:image --><figure id="photo"><img src="a.png"></figure><!-- /wp:image -->' )
            . $column( '<!-- wp:paragraph --><p id="beside">Beside</p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:columns -->', [], 7 );

        $this->assertSame( ['image', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [WordPress\Html::anchorId( 7, 'photo' ), WordPress\Html::anchorId( 7, 'beside' )], array_column( $result['elements'], 'id' ) );
    }


    public function testColumnsImportImagesOnce(): void
    {
        $tags = [];
        $wp = new WordPress\Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return null;
        }, fn( string $url ) => null );

        // the image column which can't be imported isn't imported again when the columns are converted separately
        $result = $wp->elements( '<!-- wp:columns --><div><!-- wp:column --><div><!-- wp:image --><figure><img src="none.png" alt="None"></figure><!-- /wp:image --></div><!-- /wp:column -->'
            . '<!-- wp:column --><div><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns -->'
            . '<!-- wp:image --><figure><img src="none.png" alt="None"></figure><!-- /wp:image -->' );

        $this->assertSame( [['text', ['text' => 'Text']]], array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );
        // the same image outside of the columns block is imported again
        $this->assertCount( 2, $tags );
    }


    public function testLinkedImagesWhichCantBeImportedKeepTheirLinkOnce(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );
        $image = '<figure><a href="https://shop.example/p"><img src="none.png" alt="Shoe"></a></figure>';

        $result = $wp->elements( '<!-- wp:image {"align":"left","linkDestination":"custom"} -->' . $image . '<!-- /wp:image -->' );
        $this->assertSame( [['text', ['text' => '[Shoe](https://shop.example/p)']]], $data( $result ) );

        $result = $wp->elements( '<!-- wp:image {"linkDestination":"custom"} -->' . $image . '<!-- /wp:image -->' );
        $this->assertSame( [['text', ['text' => '[Shoe](https://shop.example/p)']]], $data( $result ) );

        // images without alternative text lose the link around them, so the link is added with the URL as text
        $result = $wp->elements( '<!-- wp:image {"linkDestination":"custom"} --><figure><a href="https://shop.example/p"><img src="none.png"></a></figure><!-- /wp:image -->' );
        $this->assertSame( [['text', ['text' => '[https://shop.example/p](https://shop.example/p)']]], $data( $result ) );
    }


    public function testLinkedImageCaptionsUseTheUrlOfTheLink(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $result = $wp->elements( '<!-- wp:image {"linkDestination":"custom"} --><figure><a href="/shop"><img src="a.png" alt="b](/x"></a>'
            . '<figcaption>Caption</figcaption></figure><!-- /wp:image -->' );

        // a link destination within the alternative text isn't the URL of the link
        $this->assertSame( '[Caption](/shop)', $result['elements'][0]['data']['text'] ?? null );
    }


    public function testMediaTagsAreNoCustomElements(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => 'file:' . $url );
        $result = $wp->elements( '<!-- wp:video --><figure><video-js src="https://x.org/player.mp4"></video-js>'
            . '<video controls><source-x src="https://x.org/x.mp4"><source src="https://x.org/b.mp4"></video></figure><!-- /wp:video -->' );

        // custom elements like <video-js> aren't the media tag and <source-x> isn't a source
        $this->assertSame( [['video', ['file' => Elements::file( 'file:https://x.org/b.mp4' )]]], array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );
    }


    public function testQuotedAttributesWithTagsAreConvertible(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $result = $wp->elements( '<!-- wp:paragraph --><p><span title="x > <table>">Text</span> *</p><!-- /wp:paragraph -->' );

        // the tag in the quoted attribute value isn't HTML which must be kept
        $this->assertSame( [['text', ['text' => 'Text \\*']]], array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );
    }


    public function testAlignedImagesKeepAnchorsOfTheTextBeside(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );

        foreach( [null, 7] as $postId )
        {
            // the second block with an HTML anchor ends the image-text element because links from other posts only know the ID of one anchor
            $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure><img src="a.png"></figure><!-- /wp:image -->'
                . '<!-- wp:paragraph --><p id="beside">Beside</p><!-- /wp:paragraph --><!-- wp:list --><ul id="items"><li>One</li></ul><!-- /wp:list -->'
                . '<!-- wp:separator --><hr><!-- /wp:separator --><!-- wp:paragraph --><p><a href="#beside">Text</a> <a href="#items">List</a></p><!-- /wp:paragraph -->', [], $postId );

            [$id, $id2] = array_column( $result['elements'], 'id' );
            $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
            $this->assertSame( 'Beside', $result['elements'][0]['data']['text'] );
            $this->assertSame( "- One\n\n---\n\n[Text](#$id) [List](#$id2)", $result['elements'][1]['data']['text'] );

            if( $postId !== null ) {
                $this->assertSame( [WordPress\Html::anchorId( $postId, 'beside' ), WordPress\Html::anchorId( $postId, 'items' )], [$id, $id2] );
            }
        }

        // the anchor of the image counts too
        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure id="photo"><img src="a.png"></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>Plain</p><!-- /wp:paragraph --><!-- wp:paragraph --><p id="beside">Beside</p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [WordPress\Html::anchorId( 7, 'photo' ), WordPress\Html::anchorId( 7, 'beside' )], array_column( $result['elements'], 'id' ) );
    }


    public function testDataIdIsNoAnchor(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div class="wp-block-column">' . $html . '</div><!-- /wp:column -->';

        // the image of the column has a "data-id" attribute, so the text has the only HTML anchor of the columns
        $result = $wp->elements( '<!-- wp:columns --><div class="wp-block-columns">'
            . $column( '<!-- wp:image {"id":12} --><figure class="wp-block-image" data-id="12"><img src="a.png" data-id="12"></figure><!-- /wp:image -->' )
            . $column( '<!-- wp:paragraph --><p id="beside">Beside</p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:columns -->'
            . '<!-- wp:paragraph --><p data-block-id="x">Next</p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'beside' ), $result['elements'][0]['id'] );
        $this->assertNotSame( WordPress\Html::anchorId( 7, 'x' ), $result['elements'][1]['id'] );
    }


    public function testColumnsKeepAnchorsOfColumns(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $column = fn( string $html, string $attr = '' ) => '<!-- wp:column --><div class="wp-block-column"' . $attr . '>' . $html . '</div><!-- /wp:column -->';
        $image = '<!-- wp:image --><figure><img src="a.png"></figure><!-- /wp:image -->';

        // the anchor of the column refers to the image-text element
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( $image ) . $column( '<!-- wp:paragraph --><p>Beside</p><!-- /wp:paragraph -->', ' id="col"' )
            . '</div><!-- /wp:columns --><!-- wp:paragraph --><p><a href="#col">Up</a></p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'col' ), $id = $result['elements'][0]['id'] );
        $this->assertSame( "[Up](#$id)", $result['elements'][1]['data']['text'] );

        // the anchor of the column and of its first block can't be the ID of the same element, so the next element of the column gets it
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( '<!-- wp:paragraph --><p id="first">A</p><!-- /wp:paragraph -->'
            . '<!-- wp:paragraph --><p>B</p><!-- /wp:paragraph -->', ' id="col"' ) . $column( $image ) . '</div><!-- /wp:columns -->', [], 7 );

        $this->assertSame( ['text', 'text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [WordPress\Html::anchorId( 7, 'first' ), WordPress\Html::anchorId( 7, 'col' )], array_slice( array_column( $result['elements'], 'id' ), 0, 2 ) );
    }


    public function testAnchorOfBlockWithAnchoredFirstBlockResolvesFromOtherPosts(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div class="wp-block-column">' . $html . '</div><!-- /wp:column -->';
        $link = '<!-- wp:paragraph --><p id="links"><a href="#features">F</a> <a href="#intro">I</a></p><!-- /wp:paragraph -->';

        // the first element has the ID of the inner anchor, so the next element of the columns gets the ID of the anchor of the columns
        $result = $wp->elements( '<!-- wp:columns --><div class="wp-block-columns" id="features">'
            . $column( '<!-- wp:heading --><h2 id="intro">Intro</h2><!-- /wp:heading -->' )
            . $column( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:columns -->' . $link, [], 7 );

        [$intro, $features] = [WordPress\Html::anchorId( 7, 'intro' ), WordPress\Html::anchorId( 7, 'features' )];
        $this->assertSame( ['heading', 'text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [$intro, $features], array_slice( array_column( $result['elements'], 'id' ), 0, 2 ) );
        $this->assertSame( "[F](#$features) [I](#$intro)", $result['elements'][2]['data']['text'] );

        // without other element, links within the post point to the element of the inner anchor
        $result = $wp->elements( '<!-- wp:columns --><div class="wp-block-columns" id="features">'
            . $column( '<!-- wp:heading --><h2 id="intro">Intro</h2><!-- /wp:heading -->' ) . '</div><!-- /wp:columns -->' . $link, [], 7 );

        $this->assertSame( [$intro], array_slice( array_column( $result['elements'], 'id' ), 0, 1 ) );
        $this->assertSame( "[F](#$intro) [I](#$intro)", $result['elements'][1]['data']['text'] );
    }


    public function testMediaTextKeepsAnchorsOfInnerBlocks(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $mediaText = fn( string $attr, string $inner, string $class = '' ) => '<!-- wp:media-text --><div class="wp-block-media-text' . $class . '"' . $attr . '>'
            . '<figure class="wp-block-media-text__media"><img src="a.png"></figure><div class="wp-block-media-text__content">' . $inner . '</div></div><!-- /wp:media-text -->';
        $link = '<!-- wp:paragraph --><p id="links"><a href="#text">T</a> <a href="#media">M</a></p><!-- /wp:paragraph -->';

        // one anchor of an inner block refers to the image-text element
        $result = $wp->elements( $mediaText( '', '<!-- wp:paragraph --><p id="text">Text</p><!-- /wp:paragraph -->' ) . $link, [], 7 );

        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'text' ), $id = $result['elements'][0]['id'] );
        $this->assertSame( "[T](#$id) [M](#media)", $result['elements'][1]['data']['text'] );

        // the anchors of the block and of an inner block keep the image and the text separately
        foreach( ['' => ['image', 'text'], ' has-media-on-the-right' => ['text', 'image']] as $class => $types )
        {
            $result = $wp->elements( $mediaText( ' id="media"', '<!-- wp:paragraph --><p id="text">Text</p><!-- /wp:paragraph -->', $class ) . $link, [], 7 );
            $ids = array_column( $result['elements'], 'id', 'type' );

            $this->assertSame( [...$types, 'text'], array_column( $result['elements'], 'type' ) );
            $this->assertSame( [WordPress\Html::anchorId( 7, 'media' ), WordPress\Html::anchorId( 7, 'text' )], [$ids['image'], $result['elements'][array_search( 'text', $types )]['id']] );
        }
    }


    public function testImageTextAnchorsPointToTextElement(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );

        // numbered list items can't be in image-text elements, so the anchor of the list refers to the text element
        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure><img src="a.png"></figure><!-- /wp:image -->'
            . '<!-- wp:list --><ol id="steps"><li value="3">Three</li></ol><!-- /wp:list -->', [], 7 );

        $this->assertSame( ['image', 'html'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'steps' ), $result['elements'][1]['id'] );
        $this->assertNotSame( WordPress\Html::anchorId( 7, 'steps' ), $result['elements'][0]['id'] );
    }


    public function testColumnsWithTextOnBothSidesOfTheImageStaySeparate(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $column = fn( string $html ) => '<!-- wp:column --><div class="wp-block-column">' . $html . '</div><!-- /wp:column -->';

        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( '<!-- wp:paragraph --><p>Left</p><!-- /wp:paragraph -->' )
            . $column( '<!-- wp:image --><figure><img src="a.png"></figure><!-- /wp:image -->' )
            . $column( '<!-- wp:paragraph --><p>Right</p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:columns -->' );

        $this->assertSame( [['text', 'Left'], ['image', null], ['text', 'Right']], array_map( fn( $el ) => [$el['type'], $el['data']['text'] ?? null], $result['elements'] ) );
    }


    public function testAccordionQuestionsKeepAnchorsOfPanels(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $item = fn( string $title, string $panel ) => '<!-- wp:accordion-item --><div class="wp-block-accordion-item"><!-- wp:accordion-heading -->'
            . '<h3 class="wp-block-accordion-heading"><button class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-title">' . $title . '</span>'
            . '</button></h3><!-- /wp:accordion-heading --><!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel">' . $panel
            . '</div><!-- /wp:accordion-panel --></div><!-- /wp:accordion-item -->';

        // the anchors of the panels refer to the questions element instead of the elements of the panels which aren't used
        $result = $wp->elements( '<!-- wp:accordion --><div class="wp-block-accordion">' . $item( 'One?', '<!-- wp:paragraph --><p id="faq-1">Yes</p><!-- /wp:paragraph -->' )
            . $item( 'Two?', '<!-- wp:paragraph --><p id="faq-2">No</p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:accordion -->'
            . '<!-- wp:paragraph --><p><a href="#faq-1">1</a> <a href="#faq-2">2</a></p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( ['questions', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'faq-1' ), $id = $result['elements'][0]['id'] );
        $this->assertSame( "[1](#$id) [2](#$id)", $result['elements'][1]['data']['text'] );

        // links in the answers point to the elements too
        $result = $wp->elements( '<!-- wp:heading --><h2 id="top">Top</h2><!-- /wp:heading --><!-- wp:accordion --><div class="wp-block-accordion">'
            . $item( 'One?', '<!-- wp:paragraph --><p>See <a href="#top">top</a></p><!-- /wp:paragraph -->' ) . '</div><!-- /wp:accordion -->', [], 7 );

        $this->assertSame( ['heading', 'questions'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( 'See [top](#' . WordPress\Html::anchorId( 7, 'top' ) . ')', $result['elements'][1]['data']['items'][0]['text'] );
    }


    public function testAccordionPanelsWhichExpandArentAnswers(): void
    {
        $files = $warnings = [];
        $wp = new WordPress\Html( fn( string $tag ) => 'img:' . $tag, function( string $url ) use ( &$files ) {
            $files[] = $url;
            return null;
        }, function( string $msg ) use ( &$warnings ) {
            $warnings[] = $msg;
        } );
        $item = fn( string $title, string $panel ) => '<!-- wp:accordion-item --><div class="wp-block-accordion-item"><!-- wp:accordion-heading -->'
            . '<h3 class="wp-block-accordion-heading"><button class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-title">' . $title . '</span>'
            . '</button></h3><!-- /wp:accordion-heading --><!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel">' . $panel
            . '</div><!-- /wp:accordion-panel --></div><!-- /wp:accordion-item -->';

        // shortcodes and URLs embedded by WordPress aren't literal answers, also in panels without inner blocks
        foreach( ['<!-- wp:paragraph --><p>https://example.com/video.mp4</p><!-- /wp:paragraph -->', '<p>[audio src="https://example.com/a.mp3"]</p>'] as $panel )
        {
            $files = [];
            $result = $wp->elements( '<!-- wp:accordion --><div class="wp-block-accordion">' . $item( 'One?', '<!-- wp:paragraph --><p>Yes</p><!-- /wp:paragraph -->' )
                . $item( 'Media?', $panel ) . '</div><!-- /wp:accordion -->' );

            $this->assertNotContains( 'questions', array_column( $result['elements'], 'type' ) );
            $this->assertCount( 1, $files );
        }

        // the HTML of panels with inner blocks is only reported once by the inner blocks
        $warnings = [];
        $result = $wp->elements( '<!-- wp:accordion --><div class="wp-block-accordion">' . $item( 'Form?', '<!-- wp:html --><form>Send</form><!-- /wp:html -->' ) . '</div><!-- /wp:accordion -->' );

        $this->assertSame( ['  HTML removed: form'], $warnings );
    }


    public function testEmbedsAndShortcodesKeepAnchorsOfParagraphs(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        [$video, $photos] = [WordPress\Html::anchorId( 7, 'video' ), WordPress\Html::anchorId( 7, 'photos' )];

        // the anchors of paragraphs with URLs embedded by WordPress or shortcodes belong to their elements in Gutenberg and classic content
        foreach( [
            '<!-- wp:paragraph --><p id="video">https://example.com/v</p><!-- /wp:paragraph --><!-- wp:paragraph --><p id="photos">[gallery ids="1,2"]</p><!-- /wp:paragraph -->'
                . '<!-- wp:paragraph --><p><a href="#video">V</a> <a href="#photos">P</a></p><!-- /wp:paragraph -->',
            "<p id=\"video\">https://example.com/v</p>\n\n<p id=\"photos\">[gallery ids=\"1,2\"]</p>\n\n<p><a href=\"#video\">V</a> <a href=\"#photos\">P</a></p>",
        ] as $html )
        {
            $result = $wp->elements( $html, [], 7 );

            $this->assertSame( [$video, $photos], array_slice( array_column( $result['elements'], 'id' ), 0, 2 ) );
            $this->assertStringEndsWith( "[V](#$video) [P](#$photos)", $result['elements'][2]['data']['text'] );
        }
    }


    public function testClassicFloatedImagesKeepAnchorsAndBlocks(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        [$one, $two] = [WordPress\Html::anchorId( 7, 'one' ), WordPress\Html::anchorId( 7, 'two' )];

        // the text with the only anchor is beside the image, the second anchor and tables end the image-text element
        $result = $wp->elements( "<img class=\"alignleft\" src=\"a.png\">\n\nIntro\n\n<p id=\"one\">One</p>\n\n<p id=\"two\">Two</p>\n\n"
            . "<img class=\"alignright\" src=\"a.png\">\n\n<table><tr><td>Cell</td></tr></table>\n\n<p><a href=\"#one\">1</a> <a href=\"#two\">2</a></p>", [], 7 );

        $this->assertSame( ['image-text', 'text', 'image', 'table', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( "Intro\n\nOne", $result['elements'][0]['data']['text'] );
        $this->assertSame( [$one, $two], array_slice( array_column( $result['elements'], 'id' ), 0, 2 ) );
        $this->assertSame( "[1](#$one) [2](#$two)", $result['elements'][4]['data']['text'] );

        // the anchor of the image counts too
        $result = $wp->elements( "<img id=\"one\" class=\"alignleft\" src=\"a.png\">\n\n<p id=\"two\">Two</p>", [], 7 );

        $this->assertSame( ['image', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [$one, $two], array_column( $result['elements'], 'id' ) );
    }


    public function testClassicFloatedImagesKeepLinks(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) && $m[1] !== 'none.png' ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );
        $two = WordPress\Html::anchorId( 7, 'two' );

        // the custom link of the image is added to the text beside it like for aligned image blocks
        $result = $wp->elements( "<a href=\"https://shop.example/p\"><img class=\"alignright\" src=\"a.png\" alt=\"Shoe\"></a>\n\nBeside" );
        $this->assertSame( [['image-text', ['text' => "Beside\n\n[Shoe](https://shop.example/p)", 'file' => Elements::file( 'img:a.png' ), 'position' => 'end']]], $data( $result ) );

        $result = $wp->elements( "<a href=\"https://shop.example/p\"><img class=\"alignleft\" src=\"a.png\" alt=\"Shoe\"></a>" );
        $this->assertSame( [['image', ['file' => Elements::file( 'img:a.png' )]], ['text', ['text' => '[Shoe](https://shop.example/p)']]], $data( $result ) );

        // links to the image file and the attachment page aren't kept like for image blocks
        foreach( ['href="/wp-content/uploads/a-big.png"', 'href="/shoe/" rel="attachment wp-att-5"', 'href="/?attachment_id=5"'] as $href )
        {
            $result = $wp->elements( "<a $href><img class=\"alignleft\" src=\"a.png\" alt=\"Shoe\"></a>\n\nBeside" );
            $this->assertSame( [['image-text', ['text' => 'Beside', 'file' => Elements::file( 'img:a.png' ), 'position' => 'start']]], $data( $result ), $href );
        }

        // images which can't be imported keep their link and the anchor of the following text belongs to the text
        $result = $wp->elements( "<a href=\"https://shop.example/p\"><img class=\"alignleft\" src=\"none.png\" alt=\"Shoe\"></a>\n\n<p id=\"two\">Two</p>\n\n<p><a href=\"#two\">2</a></p>", [], 7 );

        $this->assertSame( ['text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '[Shoe](https://shop.example/p)', $result['elements'][0]['data']['text'] );
        $this->assertSame( $two, $result['elements'][1]['id'] );
        $this->assertSame( "Two\n\n[2](#$two)", $result['elements'][1]['data']['text'] );
    }


    public function testAnchorsOfShortcodesWithoutContentMoveToNextElement(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $photos = WordPress\Html::anchorId( 7, 'photos' );

        // galleries without images, playlists and videos without source have no element for the anchor of their paragraph
        foreach( ['[gallery]', '[playlist ids="1"]', '[video]'] as $shortcode )
        {
            $result = $wp->elements( "<h2>Title</h2>\n\n<p id=\"photos\">$shortcode</p>\n\n<h3>After</h3>\n\n<p><a href=\"#photos\">P</a></p>", [], 7 );

            $this->assertSame( ['heading', 'heading', 'text'], array_column( $result['elements'], 'type' ), $shortcode );
            $this->assertSame( $photos, $result['elements'][1]['id'], $shortcode );
            $this->assertSame( "[P](#$photos)", $result['elements'][2]['data']['text'], $shortcode );
        }

        // at the end of the content, the anchor belongs to the previous element
        $result = $wp->elements( "<p><a href=\"#photos\">P</a></p>\n\n<p id=\"photos\">[gallery]</p>", [], 7 );

        $this->assertSame( [$photos], array_column( $result['elements'], 'id' ) );
        $this->assertSame( "[P](#$photos)", $result['elements'][0]['data']['text'] );
    }


    public function testAnchorsOfBlocksWithoutElementsMoveToNextElement(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => str_contains( $tag, 'none.png' ) ? null : 'img:a.png', fn( string $url ) => null );
        $pic = WordPress\Html::anchorId( 7, 'pic' );

        // images which can't be imported and have no link or alternative text have no element for their anchor
        $result = $wp->elements( '<!-- wp:heading --><h2>Title</h2><!-- /wp:heading -->'
            . '<!-- wp:image --><figure id="pic"><img src="none.png"></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>After <a href="#pic">P</a></p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( ['heading', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( $pic, $result['elements'][1]['id'] );
        $this->assertSame( "After [P](#$pic)", $result['elements'][1]['data']['text'] );

        // classic content, at the end of the content the anchor belongs to the previous element
        $result = $wp->elements( "<p><a href=\"#pic\">P</a></p>\n\n<p id=\"pic\"><img src=\"none.png\"></p>", [], 7 );

        $this->assertSame( [$pic], array_column( $result['elements'], 'id' ) );
        $this->assertSame( "[P](#$pic)", $result['elements'][0]['data']['text'] );

        // classic content before a shortcode, the anchor belongs to the element of the shortcode
        $result = $wp->elements( "<p id=\"pic\"><img src=\"none.png\"></p>\n\n<p>[gallery ids=\"1\"]</p>\n\n<p><a href=\"#pic\">P</a></p>", [], 7 );

        $this->assertSame( $pic, $result['elements'][0]['id'] ?? null );
        $this->assertSame( "[P](#$pic)", end( $result['elements'] )['data']['text'] ?? null );
    }


    public function testCodeLinksToAnchorsAreKept(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $top = WordPress\Html::anchorId( 7, 'top' );

        // links in code samples are examples and don't point to the anchors of the post
        $result = $wp->elements( '<!-- wp:heading --><h2 id="top">Top</h2><!-- /wp:heading -->'
            . '<!-- wp:code --><pre class="wp-block-code"><code>&lt;a href="#top"&gt;Up&lt;/a&gt;</code></pre><!-- /wp:code -->'
            . '<!-- wp:paragraph --><p>Use <code>&lt;a href="#top"&gt;</code> or <a href="#top">this</a></p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( ['heading', 'code', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<a href="#top">Up</a>', $result['elements'][1]['data']['text'] );
        $this->assertStringEndsWith( "a href=\"#top\">` or [this](#$top)", $result['elements'][2]['data']['text'] );
    }


    public function testTableCellsLinkToAnchors(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $intro = WordPress\Html::anchorId( 7, 'intro' );

        $result = $wp->elements( '<!-- wp:heading --><h2 id="intro">Intro</h2><!-- /wp:heading -->'
            . '<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td><a href="#intro">Up</a></td><td><a href="#other">Other</a></td></tr></tbody></table></figure><!-- /wp:table -->', [], 7 );

        $this->assertSame( [["[Up](#$intro)", '[Other](#other)']], $result['elements'][1]['data']['table'] );
    }


    public function testAnchorsOfInnerBlocksCount(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );
        $column = fn( string $html, string $attr = '' ) => '<!-- wp:column --><div class="wp-block-column"' . $attr . '>' . $html . '</div><!-- /wp:column -->';
        $image = '<!-- wp:image --><figure><img src="a.png"></figure><!-- /wp:image -->';
        $quote = fn( string ...$ids ) => '<!-- wp:quote --><blockquote class="wp-block-quote">' . implode( '', array_map( fn( $id ) => '<!-- wp:paragraph --><p id="' . $id . '">'
            . ucfirst( $id ) . '</p><!-- /wp:paragraph -->', $ids ) ) . '</blockquote><!-- /wp:quote -->';

        // the anchor of a paragraph in a quote refers to the element of the quote
        $result = $wp->elements( $quote( 'cite' ) . '<!-- wp:paragraph --><p><a href="#cite">Up</a></p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( WordPress\Html::anchorId( 7, 'cite' ), $id = $result['elements'][0]['id'] );
        $this->assertStringEndsWith( "[Up](#$id)", $result['elements'][0]['data']['text'] );

        // quotes with several anchors aren't merged with the aligned image or the image column
        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure><img src="a.png"></figure><!-- /wp:image -->' . $quote( 'one', 'two' ), [], 7 );
        $this->assertSame( ['image', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'one' ), $result['elements'][1]['id'] );

        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( $image ) . $column( $quote( 'one', 'two' ) ) . '</div><!-- /wp:columns -->', [], 7 );
        $this->assertSame( ['image', 'text'], array_column( $result['elements'], 'type' ) );

        // the anchors of empty columns don't prevent the image-text element
        $result = $wp->elements( '<!-- wp:columns --><div>' . $column( $image ) . $column( $quote( 'one' ) ) . $column( '', ' id="empty"' ) . '</div><!-- /wp:columns -->', [], 7 );
        $this->assertSame( ['image-text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( WordPress\Html::anchorId( 7, 'one' ), $result['elements'][0]['id'] );

        // the anchor of the columns block is the counted one, the anchors of empty columns refer to its element
        $result = $wp->elements( '<!-- wp:columns --><div class="wp-block-columns" id="cols">' . $column( $image ) . $column( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' )
            . $column( '', ' id="empty"' ) . '</div><!-- /wp:columns --><!-- wp:paragraph --><p><a href="#cols">C</a> <a href="#empty">E</a></p><!-- /wp:paragraph -->', [], 7 );
        $id = WordPress\Html::anchorId( 7, 'cols' );

        $this->assertSame( ['image-text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( $id, $result['elements'][0]['id'] );
        $this->assertSame( "[C](#$id) [E](#$id)", $result['elements'][1]['data']['text'] );

        // the anchors of nested blocks and of the content container of media-text blocks keep the image and the text separately
        foreach( [['', $quote( 'one' ) . '<!-- wp:paragraph --><p id="two">Two</p><!-- /wp:paragraph -->'], [' id="content"', $quote( 'one' )]] as [$attr, $inner] )
        {
            $result = $wp->elements( '<!-- wp:media-text --><div class="wp-block-media-text"><figure class="wp-block-media-text__media"><img src="a.png"></figure>'
                . '<div class="wp-block-media-text__content"' . $attr . '>' . $inner . '</div></div><!-- /wp:media-text -->', [], 7 );

            $this->assertSame( 'image', $result['elements'][0]['type'] );
            $this->assertContains( WordPress\Html::anchorId( 7, 'one' ), array_column( $result['elements'], 'id' ) );
        }
    }


    public function testButtonsWithSeveralAnchorsAreSeparate(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $button = fn( string $id ) => '<!-- wp:button --><div class="wp-block-button" id="' . $id . '"><a class="wp-block-button__link" href="https://x.org/' . $id . '">'
            . ucfirst( $id ) . '</a></div><!-- /wp:button -->';

        $result = $wp->elements( '<!-- wp:buttons --><div class="wp-block-buttons">' . $button( 'buy' ) . $button( 'try' ) . '</div><!-- /wp:buttons -->'
            . '<!-- wp:paragraph --><p><a href="#buy">B</a> <a href="#try">T</a></p><!-- /wp:paragraph -->', [], 7 );

        [$buy, $try] = [WordPress\Html::anchorId( 7, 'buy' ), WordPress\Html::anchorId( 7, 'try' )];
        $this->assertSame( ['text', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( [$buy, $try], array_column( $result['elements'], 'id' ) );
        $this->assertStringEndsWith( "[B](#$buy) [T](#$try)", $result['elements'][1]['data']['text'] );
    }


    public function testMediaTextKeepsContentWhichIsntText(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );

        // tables in the cover would be lost in the text of an image-text element
        $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover"><img class="wp-block-cover__image-background" src="a.png"/><div class="wp-block-cover__inner-container">'
            . '<!-- wp:paragraph --><p>Prices</p><!-- /wp:paragraph --><!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>A</td><td>1</td></tr></tbody></table></figure>'
            . '<!-- /wp:table --></div></div><!-- /wp:cover -->' );

        $this->assertSame( ['image', 'text', 'table'], array_column( $result['elements'], 'type' ) );
    }


    public function testMediaTextAndColumnsKeepHtmlOfTextBlocks(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:a.png', fn( string $url ) => null );

        // subscripts of text blocks aren't available in Markdown and would be lost in the text of an image-text element
        $result = $wp->elements( '<!-- wp:media-text --><div class="wp-block-media-text"><figure class="wp-block-media-text__media"><img src="a.png"/></figure>'
            . '<div class="wp-block-media-text__content"><!-- wp:paragraph --><p>H<sub>2</sub>O</p><!-- /wp:paragraph --></div></div><!-- /wp:media-text -->' );

        $this->assertSame( ['image', 'html'], array_column( $result['elements'], 'type' ) );
        $this->assertSame( '<p>H<sub>2</sub>O</p>', $result['elements'][1]['data']['text'] ?? null );

        $result = $wp->elements( '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:image --><figure class="wp-block-image">'
            . '<img src="a.png"/></figure><!-- /wp:image --></div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column"><!-- wp:heading --><h2>m<sup>2</sup></h2>'
            . '<!-- /wp:heading --></div><!-- /wp:column --></div><!-- /wp:columns -->' );

        $this->assertNotContains( 'image-text', array_column( $result['elements'], 'type' ) );

        $result = $wp->elements( '<!-- wp:image {"align":"left"} --><figure><img src="a.png"></figure><!-- /wp:image -->'
            . '<!-- wp:paragraph --><p>H<sub>2</sub>O</p><!-- /wp:paragraph -->' );

        $this->assertSame( ['image', 'html'], array_column( $result['elements'], 'type' ) );

        // pullquotes with citations are text
        $result = $wp->elements( '<!-- wp:media-text --><div class="wp-block-media-text"><figure class="wp-block-media-text__media"><img src="a.png"/></figure>'
            . '<div class="wp-block-media-text__content"><!-- wp:pullquote --><figure class="wp-block-pullquote"><blockquote><p>Q</p><cite>Me</cite></blockquote></figure>'
            . '<!-- /wp:pullquote --></div></div><!-- /wp:media-text -->' );

        $this->assertSame( [['image-text', "> Q\n>\n> — Me"]], array_map( fn( $el ) => [$el['type'], $el['data']['text'] ?? null], $result['elements'] ) );
    }


    public function testTableCellsJoinLines(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );

        // paragraphs and line breaks in cells become spaces, question marks and escaped backslashes are text
        $result = $wp->elements( '<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td><p>Why?</p><p>Because</p></td>'
            . "<td>One\n  two\nthree</td><td><p>C:\\</p><p>D</p></td></tr></tbody></table></figure><!-- /wp:table -->" );

        $this->assertSame( [['Why? Because', 'One two three', 'C:\\\\ D']], $result['elements'][0]['data']['table'] ?? null );
    }


    public function testEscapedBackticksAndHtmlCodeLinksToAnchors(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $top = WordPress\Html::anchorId( 7, 'top' );

        // escaped backticks don't start code spans, so the links between them point to the anchors
        $result = $wp->elements( '<!-- wp:heading --><h2 id="top">Top</h2><!-- /wp:heading -->'
            . '<!-- wp:paragraph --><p>A ` and <a href="#top">up</a> and `</p><!-- /wp:paragraph -->', [], 7 );

        $this->assertSame( "A \\` and [up](#$top) and \\`", $result['elements'][1]['data']['text'] ?? null );

        // links in the code and pre tags of HTML elements are examples
        $result = $wp->elements( '<!-- wp:heading --><h2 id="top">Top</h2><!-- /wp:heading -->'
            . '<!-- wp:html --><div><code>&lt;a href="#top"&gt;</code><pre>&lt;a href="#top"&gt;</pre><a href="#top">up</a></div><!-- /wp:html -->', [], 7 );

        $this->assertSame( 'html', $result['elements'][1]['type'] ?? null );
        $this->assertSame( '<div><code>&lt;a href="#top"&gt;</code><pre>&lt;a href="#top"&gt;</pre><a href="#' . $top . '">up</a></div>', $result['elements'][1]['data']['text'] ?? null );
    }


    public function testCoverBackgroundImageUrlsWithEntities(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );

        // the URLs of background images are encoded in the style attribute and quoted by encoded, plain or no quotes
        foreach( ['&quot;%s&quot;', "'%s'", '%s'] as $quote )
        {
            $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover" style="background-image:url(' . sprintf( $quote, 'https://e.com/a.jpg?w=1&amp;h=2' ) . ')">'
                . '<div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' );

            $this->assertSame( 'img:https://e.com/a.jpg?w=1&amp;h=2', $result['elements'][0]['data']['file']['id'] ?? null, $quote );
        }

        // the "background" shorthand and hexadecimal encoded quotes are used too
        foreach( ['background:url(&#x27;%s&#x27;)', 'background: #000 url(&#x0027;%s&#x0027;) no-repeat'] as $style )
        {
            $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover" style="' . sprintf( $style, 'https://e.com/a.jpg' ) . '">'
                . '<div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' );

            $this->assertSame( 'img:https://e.com/a.jpg', $result['elements'][0]['data']['file']['id'] ?? null, $style );
        }

        // only the background properties of style attributes are background images
        foreach( ['style="--card-background:url(https://e.com/b.jpg)"', 'data-css="background:url(https://e.com/b.jpg)"', "style='mask-image:url(https://e.com/b.jpg)'",
            'data-x=" style=\'background:url(https://e.com/b.jpg)\'"'] as $attr )
        {
            $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover" ' . $attr . '>'
                . '<div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' );

            $this->assertSame( [['text', 'Text']], array_map( fn( $el ) => [$el['type'], $el['data']['text'] ?? null], $result['elements'] ), $attr );
        }

        $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover" style=\'color:red;background:url("https://e.com/c.jpg")\'>'
            . '<div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' );

        $this->assertSame( 'img:https://e.com/c.jpg', $result['elements'][0]['data']['file']['id'] ?? null );
    }


    public function testCoverBackgroundOfImageElementAndOldCovers(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']['file']['id'] ?? null, $el['data']['text'] ?? null], $result['elements'] );

        // fixed backgrounds are in the style of the image background element
        $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover has-parallax"><div role="img" class="wp-block-cover__image-background has-parallax" '
            . 'style="background-image:url(e.jpg)"></div><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' );

        $this->assertSame( [['image-text', 'img:e.jpg', 'Text']], $data( $result ) );

        // covers before WordPress 5.3 have a paragraph with the text and backgrounds in the content aren't the cover image
        $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover has-background-dim" style="background-image:url(d.jpg)">'
            . '<p class="wp-block-cover-text">Title</p></div><!-- /wp:cover -->' );

        $this->assertSame( [['image-text', 'img:d.jpg', 'Title']], $data( $result ) );

        $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover has-background-dim"><p class="wp-block-cover-text">'
            . '<span style="background:url(c.jpg)">Title</span></p></div><!-- /wp:cover -->' );

        $this->assertSame( [['text', null, 'Title']], $data( $result ) );
    }


    public function testTextOfZeroIsContent(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );

        // classic content, paragraphs of quotes and HTML blocks containing "0" aren't removed
        $this->assertSame( "Score:\n\n0\n\nEnd", implode( "\n\n", array_map( fn( $el ) => $el['data']['text'] ?? '', $wp->elements( "Score:\n\n0\n\nEnd" )['elements'] ) ) );
        $this->assertSame( "> A\n>\n> 0", $wp->elements( "<blockquote>A\n\n0</blockquote>" )['elements'][0]['data']['text'] ?? null );
        $html = ( new \Aimeos\Cms\Import\Html( fn( string $tag ) => null ) )->elements( '<p>A</p><img src="x">0' );
        $this->assertSame( ['<p>A</p>', '0'], array_map( fn( $el ) => $el['data']['text'] ?? null, $html['elements'] ) );
    }


    public function testCaptionsOfImagesWhichCantBeImportedArentEscapedTwice(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );

        // the caption is converted to Markdown once, so formatting and literal characters are kept
        $result = $wp->elements( '[caption align="alignleft"]<img src="a.png"> A <strong>bold</strong> and *star* x &lt;b&gt; y[/caption]' );
        $this->assertSame( [['text', ['text' => 'A **bold** and \\*star\\* x \\<b> y']]], array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );
    }


    public function testHtmlIsKeptIfTagsCantBeChecked(): void
    {
        $wp = new class( fn( string $tag ) => null, fn( string $url ) => null ) extends WordPress\Html {
            public function unconvertible( string $html ): bool
            {
                return $this->hasUnconvertibleHtml( $html );
            }
        };

        $limit = ini_get( 'pcre.backtrack_limit' );
        ini_set( 'pcre.backtrack_limit', '1' );

        try {
            // tables can't be converted to Markdown, also if the tags can't be removed
            $result = $wp->unconvertible( '<p>A</p><table><tr><td>B</td></tr></table>' );
        } finally {
            ini_set( 'pcre.backtrack_limit', (string) $limit );
        }

        $this->assertTrue( $result );
    }


    public function testClassicContentKeepsAllImagesIfContainersArentFound(): void
    {
        $warnings = [];
        $wp = new WordPress\Html( fn( string $tag ) => preg_match( '/src="([^"]+)"/', $tag, $m ) ? 'img:' . $m[1] : null, fn( string $url ) => null,
            function( string $msg ) use ( &$warnings ) {
                $warnings[] = $msg;
            }
        );

        // too deeply nested lists exhaust the PCRE limits, the content is split without protecting them instead of losing the images
        $result = $wp->elements( "<p>a</p>\n\n<img src=\"x.jpg\">\n\n" . str_repeat( '<ul><li>x', 5000 ) . str_repeat( '</li></ul>', 5000 ) . "\n\n<p>b</p>\n\n<img src=\"y.jpg\">" );

        $this->assertSame( ['img:x.jpg', 'img:y.jpg'], $result['fileIds'] );
        $this->assertSame( ['text', 'image', 'text', 'image'], array_column( $result['elements'], 'type' ) );
        $this->assertCount( 1, $warnings );
    }


    public function testFormattedPreformattedTextsDontExceedTheBacktrackLimit(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $html = '<pre class="wp-block-preformatted"><b>Bold</b>' . str_repeat( "a<br>\n", 5000 ) . '</pre>';

        $limit = ini_get( 'pcre.backtrack_limit' );
        ini_set( 'pcre.backtrack_limit', '20000' );

        try {
            // the formatting is found without backtracking over the whole text after it
            $result = $wp->elements( '<!-- wp:preformatted -->' . $html . '<!-- /wp:preformatted -->' );
        } finally {
            ini_set( 'pcre.backtrack_limit', (string) $limit );
        }

        $this->assertSame( ['html'], array_column( $result['elements'], 'type' ) );
        // line breaks and encoded tags aren't formatting, tags after comments are
        $this->assertSame( ['code'], array_column( $wp->elements( "<!-- wp:preformatted --><pre>a<br>b <BR/> c &lt;i&gt;</pre><!-- /wp:preformatted -->" )['elements'], 'type' ) );
        $this->assertSame( ['html'], array_column( $wp->elements( "<!-- wp:preformatted --><pre>a <!-- x --> <i>b</i> c</pre><!-- /wp:preformatted -->" )['elements'], 'type' ) );
    }


    public function testVersesTextColumnsAndAudioBlocks(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => 'file:' . $url );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );

        // the indentation of poems is kept
        $this->assertSame( [['text', ['text' => "\u{A0}\u{A0}Roses\\\n\u{A0}\u{A0}\u{A0}\u{A0}are red"]]],
            $data( $wp->elements( "<!-- wp:verse --><pre class=\"wp-block-verse\">\n  Roses<br>    are red \n</pre><!-- /wp:verse -->" ) ) );
        // nested divs don't end the columns
        $this->assertSame( [['html', ['text' => '<div><p>Left</p></div><p>More</p>']], ['text', ['text' => 'Right']]],
            $data( $wp->elements( '<!-- wp:text-columns {"columns":2} --><div class="wp-block-text-columns columns-2"><div class="wp-block-column"><div><p>Left</p></div>'
                . '<p>More</p></div><div class="wp-block-column"><p>Right</p></div></div><!-- /wp:text-columns -->' ) ) );
        // lazy loading attributes aren't the source of the audio
        $this->assertSame( [['audio', ['file' => Elements::file( 'file:a.mp3' )]]],
            $data( $wp->elements( '<!-- wp:audio --><figure class="wp-block-audio"><audio data-src="lazy.mp3" src="a.mp3"></audio></figure><!-- /wp:audio -->' ) ) );
    }


    public function testPreformattedTextsWithCodeTagsAreCode(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $data = fn( array $result ) => array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] );

        // code tags aren't formatting, other tags within them are
        $this->assertSame( [['code', ['language' => '', 'text' => "  a < b\nc"]]],
            $data( $wp->elements( "<!-- wp:preformatted --><pre class=\"wp-block-preformatted\"><code>  a &lt; b\nc</code></pre><!-- /wp:preformatted -->" ) ) );
        $this->assertSame( ['html'], array_column( $wp->elements( "<!-- wp:preformatted --><pre><code>a <b>b</b></code></pre><!-- /wp:preformatted -->" )['elements'], 'type' ) );
    }


    public function testContentsAreKeptIfReplacingFails(): void
    {
        $big = str_repeat( 'text ', 2000 );
        $limit = ini_get( 'pcre.backtrack_limit' );

        // the limit is lowered after the shortcodes and blocks have been found, so only replacing them fails
        $lower = function( $result ) {
            ini_set( 'pcre.backtrack_limit', '10' );
            return $result;
        };

        try {
            $galleries = WordPress\Shortcode::galleries( [1 => '[gallery]' . str_repeat( '[a', 2000 )], fn() => $lower( [] ) );
            ini_set( 'pcre.backtrack_limit', (string) $limit );
            $playlists = WordPress\Shortcode::playlists( [1 => '[playlist]' . str_repeat( '[a', 2000 )], fn() => $lower( [] ) );
            ini_set( 'pcre.backtrack_limit', (string) $limit );
            $reusable = WordPress\Blocks::reusable( [1 => '<!-- wp:block {"ref":10} /--><!-- wp:block {"ref":10' . str_repeat( '}', 3000 )], fn() => $lower( [10 => '<p>B</p>'] ) );

            // shortcodes without closing tag aren't matched as enclosing ones and don't fail, so the gallery is closed
            ini_set( 'pcre.backtrack_limit', '10' );
            $strip = WordPress\Shortcode::strip( '[gallery]' . str_repeat( '[a', 2000 ) . '[/gallery]' );

            ini_set( 'pcre.backtrack_limit', '100' );
            $intro = WordPress\Article::intro( '<p>Intro</p><sup data-fn="1">' . $big );
            $bound = WordPress\Blocks::bound( '<!-- wp:paragraph {"metadata":{"bindings":{}}} --><p>' . $big . '</p>', fn() => [] );
        } finally {
            ini_set( 'pcre.backtrack_limit', (string) $limit );
        }

        $this->assertSame( '[gallery]' . str_repeat( '[a', 2000 ), $galleries[1] );
        $this->assertSame( '[playlist]' . str_repeat( '[a', 2000 ), $playlists[1] );
        // the braces don't make the JSON attributes backtrack catastrophically, so the reusable block is replaced nevertheless
        $this->assertSame( '<p>B</p><!-- wp:block {"ref":10' . str_repeat( '}', 3000 ), $reusable[1] );
        $this->assertSame( '[gallery]' . str_repeat( '[a', 2000 ) . '[/gallery]', $strip );
        $this->assertStringStartsWith( 'Intro text', $intro );
        $this->assertSame( '<!-- wp:paragraph {"metadata":{"bindings":{}}} --><p>' . $big . '</p>', $bound );
    }


    public function testSplitsBlocksWithLargeAttributes(): void
    {
        // large JSON attributes don't exhaust the PCRE stack, so the following blocks are still split
        $html = '<!-- wp:paragraph --><p>A</p><!-- /wp:paragraph -->'
            . '<!-- wp:acf/hero {"data":{"text":"' . str_repeat( 'x', 60000 ) . '"}} /-->'
            . '<!-- wp:paragraph --><p>B</p><!-- /wp:paragraph -->';
        $blocks = WordPress\Blocks::split( $html );

        $this->assertSame( ['paragraph', 'acf/hero', 'paragraph'], array_column( $blocks, 'type' ) );
        $this->assertSame( str_repeat( 'x', 60000 ), $blocks[1]['attrs']['data']['text'] ?? null );
        $this->assertSame( '<p>B</p>', $blocks[2]['html'] );
    }


    public function testEscapesBracketsOfLinkedImageCaptions(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:1', fn( string $url ) => null );
        $block = fn( string $caption ) => '<!-- wp:image {"linkDestination":"custom"} --><figure><a href="https://x.test/"><img src="https://x.test/a.jpg" alt="Alt"></a>'
            . '<figcaption>' . $caption . '</figcaption></figure><!-- /wp:image -->';

        // unbalanced brackets would end the link text early, but not the ones in code spans
        $this->assertSame( '[Size \\] large](https://x.test/)', $wp->elements( $block( 'Size ] large' ) )['elements'][0]['data']['text'] ?? null );
        $this->assertSame( '[Price \\[EUR `a]`](https://x.test/)', $wp->elements( $block( 'Price [EUR <code>a]</code>' ) )['elements'][0]['data']['text'] ?? null );
    }


    public function testCollapsesLineBreaksOfAlternativeTextsInImageLinks(): void
    {
        $block = '<!-- wp:image {"linkDestination":"custom"} --><figure><a href="https://x.test/"><img src="https://x.test/a.jpg" alt="Line one' . "\n\n" . 'Line two"></a>'
            . '<figcaption>Cap</figcaption></figure><!-- /wp:image -->';

        // the caption is the link text and the alternative text isn't added as further links
        $wp = new WordPress\Html( fn( string $tag ) => 'img:1', fn( string $url ) => null );
        $this->assertSame( '[Cap](https://x.test/)', $wp->elements( $block )['elements'][0]['data']['text'] ?? null );

        // images which can't be imported keep one link with the alternative text
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null );
        $this->assertSame( "[Line one Line two](https://x.test/)\n\nCap", $wp->elements( $block )['elements'][0]['data']['text'] ?? null );
    }


    public function testGreaterThanSignsInAttributesDontEndImageAndLinkTags(): void
    {
        $tags = [];
        $wp = new WordPress\Html( function( string $tag ) use ( &$tags ) {
            $tags[] = $tag;
            return 'img:1';
        }, fn( string $url ) => null );
        $data = function( string $html ) use ( $wp, &$tags ) {
            $tags = [];
            return array_map( fn( $el ) => [$el['type'], $el['data']], $wp->elements( $html )['elements'] );
        };
        $file = ['id' => 'img:1', 'type' => 'file'];

        $this->assertSame( [['image-text', ['text' => 'Cap', 'file' => $file]]], $data( '<!-- wp:image {"id":5} --><figure class="wp-block-image">'
            . '<img src="https://x.test/a.jpg" alt="Revenue > costs" class="wp-image-5"/><figcaption>Cap</figcaption></figure><!-- /wp:image -->' ) );
        $this->assertSame( ['<figure class="wp-block-image"><img src="https://x.test/a.jpg" alt="Revenue > costs" class="wp-image-5"/><figcaption>Cap</figcaption></figure>'], $tags );

        $this->assertSame( [['text', ['text' => 'Text']], ['image', ['file' => $file]], ['text', ['text' => 'more']]], $data( '<p>Text <img src="https://x.test/a.jpg" alt="a > b"> more</p>' ) );
        $this->assertSame( ['<img src="https://x.test/a.jpg" alt="a > b">'], $tags );

        // aligned images with links
        $this->assertSame( [['image-text', ['text' => "Text after\n\n[a > b](https://x.test/)", 'file' => $file, 'position' => 'start']]],
            $data( '<p><a href="https://x.test/" title="x > y"><img src="https://x.test/a.jpg" alt="a > b" class="alignleft"></a>Text after</p>' ) );
        $this->assertSame( ['<a href="https://x.test/" title="x > y"><img src="https://x.test/a.jpg" alt="a > b" class="alignleft"></a>'], $tags );

        $this->assertSame( [['image-text', ['text' => 'The caption', 'file' => $file, 'position' => 'end']]],
            $data( '[caption id="x" align="alignright"]<a href="/b" title="1 > 0"><img src="https://x.test/a.jpg" alt="a > b"></a> The caption[/caption]' ) );
        $this->assertSame( ['<a href="/b" title="1 > 0"><img src="https://x.test/a.jpg" alt="a > b"></a>'], $tags );
    }


    public function testLargeClassicTablesArentSplit(): void
    {
        $warnings = [];
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null, function( string $msg ) use ( &$warnings ) {
            $warnings[] = $msg;
        } );

        // the blank lines between the rows of large tables don't split them because the PCRE stack is exhausted
        $result = $wp->elements( "<p>A</p>\n\n<table>" . str_repeat( "<tr><td>x</td></tr>\n\n", 2000 ) . "</table>\n\n<p>B</p>" );

        $this->assertSame( ['text', 'table', 'text'], array_column( $result['elements'], 'type' ) );
        $this->assertCount( 2000, $result['elements'][1]['data']['table'] ?? [] );
        $this->assertSame( [], $warnings );
    }


    public function testInlineImagesShowTheStoredFile(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:1', fn( string $url ) => null, null, fn( string $id ) => '/storage/' . $id . '.png' );
        $text = fn( string $img ) => $wp->elements( '<!-- wp:paragraph --><p>Logo ' . $img . ' here</p><!-- /wp:paragraph -->' )['elements'][0]['data']['text'] ?? '';

        // unquoted sources, "src" in the values of other attributes and lazy loaded images without "src"
        $this->assertSame( '<p>Logo <img src="/storage/img:1.png" width="16" alt="img:1.png" /> here</p>', $text( '<img src=https://x.test/a.png width=16>' ) );
        $this->assertSame( '<p>Logo <img src="/storage/img:1.png" alt="a src=&quot;q&quot;" width="16" /> here</p>',
            $text( '<img alt=\'a src="q"\' src="https://x.test/a.png" width="16">' ) );
        $this->assertSame( '<p>Logo <img src="/storage/img:1.png" width="16" alt="img:1.png" /> here</p>',
            $text( '<img data-src="https://x.test/a.png" data-srcset="https://x.test/a-2x.png 2x" width="16">' ) );

        // a "/" before ">" closes the tag and isn't part of the last unquoted value
        $this->assertSame( '<p>Logo <img src="/storage/img:1.png" width="16" alt="img:1.png" /> here</p>', $text( '<img src=https://x.test/a.png width=16/>' ) );
    }


    public function testInlineImageSizesAndClassesAreAttributes(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:1', fn( string $url ) => null, null, fn( string $id ) => '/storage/' . $id . '.png' );
        $type = fn( string $img ) => $wp->elements( '<!-- wp:paragraph --><p>Logo ' . $img . ' here</p><!-- /wp:paragraph -->' )['elements'][0]['type'] ?? '';

        // whitespace around "=" is allowed and names in the values of other attributes are no attributes
        $this->assertSame( 'html', $type( '<img src="https://x.test/a.png" width = "16">' ) );
        $this->assertSame( 'html', $type( '<img src="https://x.test/a.png" alt="class=alignleft" width="16">' ) );
        $this->assertSame( 'image-text', $type( '<img src="https://x.test/a.png" alt="x width=16" width="500">' ) );
        $this->assertSame( 'image-text', $type( '<img src="https://x.test/a.png" class = "alignleft" width="16">' ) );
    }


    public function testCoverQuotesInUnquotedAttributesDontHideTheBackground(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:' . preg_replace( '/^.*src="([^"]*)".*$/s', '$1', $tag ), fn( string $url ) => null );

        // the quotes of unquoted values like "it's" don't start quoted values hiding the following tags
        $result = $wp->elements( '<!-- wp:cover --><div class="wp-block-cover"><span class="icon" title=it\'s></span>'
            . '<div class="wp-block-cover__image-background" style="background-image:url(https://x.test/b.jpg)"></div>'
            . '<div class="wp-block-cover__inner-container" title=it\'s><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' );

        $this->assertSame( [['image-text', ['text' => 'Text', 'file' => Elements::file( 'img:https://x.test/b.jpg' )]]],
            array_map( fn( $el ) => [$el['type'], $el['data']], $result['elements'] ) );
    }


    public function testImageTextKeepsOtherOccurrencesOfTheImage(): void
    {
        $wp = new WordPress\Html( fn( string $tag ) => 'img:1', fn( string $url ) => null );

        // only the image of the image-text element is removed from the text, the identical image in the list is kept
        $result = $wp->elements( '<!-- wp:paragraph --><p><img src="https://x.test/a.png" width="500"> Text</p>'
            . '<ol><li value="3">x <img src="https://x.test/a.png" width="500"></li></ol><!-- /wp:paragraph -->' );

        $this->assertSame( ['image', 'html'], array_column( $result['elements'], 'type' ) );
        $this->assertStringContainsString( '<img src="https://x.test/a.png"', $result['elements'][1]['data']['text'] ?? '' );
    }


    public function testReusableBlocksUsedInsideThemselvesAreRemoved(): void
    {
        $ref = fn( int $id ) => '<!-- wp:block {"ref":' . $id . '} /-->';
        $blocks = [5 => '<p>x</p>' . $ref( 5 ) . $ref( 5 ) . $ref( 5 ), 6 => '<p>A</p>' . $ref( 7 ), 7 => '<p>B</p>' . $ref( 6 ) . $ref( 8 ), 8 => '<p>C</p>'];
        $fetch = fn( array $ids ) => array_intersect_key( $blocks, array_flip( $ids ) );

        // like WordPress, a block isn't rendered inside of itself, neither directly nor by other blocks
        $this->assertSame( [1 => '<p>x</p>', 2 => '<p>A</p><p>B</p><p>C</p>', 3 => '<p>B</p><p>A</p><p>C</p><p>C</p>'],
            WordPress\Blocks::reusable( [1 => $ref( 5 ), 2 => $ref( 6 ), 3 => $ref( 7 ) . $ref( 8 )], $fetch ) );
    }


    public function testReusableBlocksUsedSeveralTimesByOtherBlocksAreLimited(): void
    {
        $ref = fn( int $id ) => '<!-- wp:block {"ref":' . $id . '} /-->';
        $blocks = [10 => '<!-- wp:paragraph --><p>xxxxxxxxxxxxxxxxxxxx</p><!-- /wp:paragraph -->'];

        for( $id = 1; $id <= 9; $id++ ) {
            $blocks[$id] = str_repeat( $ref( $id + 1 ), 4 );
        }

        $fetch = fn( array $ids ) => array_intersect_key( $blocks, array_flip( $ids ) );

        // blocks used several times by other blocks would grow exponentially, so the inserted blocks are limited per post
        $result = WordPress\Blocks::reusable( [1 => $ref( 1 ), 2 => $ref( 9 )], $fetch );

        $this->assertLessThan( 5 * 1024 * 1024, strlen( $result[1] ) );
        $this->assertMatchesRegularExpression( '/<!-- wp:block \{"ref":\d+,"cmsTooLarge":true\} \/-->$/', $result[1] );
        // the limit applies to each post separately and small posts are replaced completely
        $this->assertSame( str_repeat( $blocks[10], 4 ), $result[2] );

        // the converter reports the skipped blocks as too large instead of missing
        $warnings = [];
        $wp = new WordPress\Html( fn( string $tag ) => null, fn( string $url ) => null, function( string $msg ) use ( &$warnings ) { $warnings[] = $msg; } );
        $wp->elements( '<!-- wp:block {"ref":11,"cmsTooLarge":true} /-->' );

        $this->assertSame( ['  Reusable block 11 skipped because the reusable blocks of the post are too large'], $warnings );
    }


    public function testReusableBlocksWithOverridesAreNotProcessedAfterTheLimit(): void
    {
        $para = '<!-- wp:paragraph {"metadata":{"name":"t","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>Hello world</p><!-- /wp:paragraph -->';
        $ref = '<!-- wp:block {"ref":2,"content":{"t":{"content":"Hi"}}} /-->';
        $blocks = [1 => str_repeat( $ref, 300 ), 2 => str_repeat( $para, (int) ( 1024 * 1024 / strlen( $para ) ) )];
        $fetch = fn( array $ids ) => array_intersect_key( $blocks, array_flip( $ids ) );

        // the overrides of the references after the limit would scan the whole large block for each reference again
        $start = microtime( true );
        $result = WordPress\Blocks::reusable( [1 => '<!-- wp:block {"ref":1} /-->'], $fetch );

        $this->assertLessThan( 3, microtime( true ) - $start );
        $this->assertLessThan( 5 * 1024 * 1024, strlen( $result[1] ) );
        // the inserted blocks still use the overrides and the other references are kept for the converter
        $this->assertSame( 297, substr_count( $result[1], '"cmsTooLarge":true' ) );
        $this->assertStringContainsString( '<p>Hi</p>', $result[1] );
        $this->assertStringNotContainsString( 'Hello world', $result[1] );
    }


    public function testUnclosedAndNestedBlocksAreSplitInLinearTime(): void
    {
        // unclosed block comments don't scan the rest of the content for their closing comment again
        $start = microtime( true );
        $result = WordPress\Blocks::split( '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph -->' . str_repeat( '<!-- wp:p -->x', 10000 ) );

        $this->assertLessThan( 2, microtime( true ) - $start );
        $this->assertCount( 10001, $result );
        $this->assertSame( ['type' => 'paragraph', 'attrs' => [], 'html' => '<p>a</p>'], $result[0] );
        $this->assertSame( ['type' => null, 'attrs' => [], 'html' => 'x'], $result[10000] );

        // nested groups aren't split again for each level, the blocks are parsed recursively which exceeds the nesting limit of Xdebug
        ini_set( 'xdebug.max_nesting_level', '10000' );
        $start = microtime( true );
        $html = str_repeat( '<!-- wp:group --><div>', 6000 ) . '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph -->' . str_repeat( '</div><!-- /wp:group -->', 6000 );
        $result = WordPress\Blocks::split( $html );

        $this->assertLessThan( 2, microtime( true ) - $start );
        $this->assertSame( [['type' => 'paragraph', 'attrs' => [], 'html' => '<p>a</p>']], $result );
    }


    public function testUnclosedShortcodesAreMatchedInLinearTime(): void
    {
        // enclosing shortcodes without closing tag don't scan the rest of the content for their closing tag again
        $start = microtime( true );
        $result = WordPress\Shortcode::strip( 'a' . str_repeat( '[gallery]', 80000 ) . '[caption]b[/caption]' );

        $this->assertLessThan( 2, microtime( true ) - $start );
        $this->assertSame( 'a', $result );

        $start = microtime( true );
        $result = WordPress\Shortcode::galleryIds( str_repeat( '[gallery]', 80000 ) . '[gallery ids="1"]' );

        $this->assertLessThan( 2, microtime( true ) - $start );
        $this->assertSame( [1], $result );
    }
}
