<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Embeds;
use Aimeos\Cms\Import\Html as BaseHtml;
use Aimeos\Cms\Import\Tags;
use Aimeos\Cms\Import\Markdown;


/**
 * Converts the content of WordPress posts into Pagible content elements.
 *
 * Gutenberg block comments are used as type hints, classic content is split at headings,
 * preformatted texts, notices, images and empty lines. Texts which can be converted to
 * Markdown become text elements, all others are kept as HTML.
 *
 * @phpstan-import-type ContentElements from Elements
 */
class Html extends BaseHtml
{
    /** Regular expression for URLs on their own line or in their own paragraph which WordPress embeds like WP_Embed::autoembed() */
    /** Background image URL in a style attribute value like "background-image:url(&quot;a.jpg&quot;)", encoded for the attribute and quoted by encoded or plain quotes or not at all */
    public const BACKGROUND = '/(?<![\w-])background(?:-image)?\s*:[^;"\'>]*?\burl\(\s*'
        . '(?|&quot;(.*?)&quot;|&#(?:0*39|x0*27);(.*?)&#(?:0*39|x0*27);|&apos;(.*?)&apos;|"([^"]*)"|\'([^\']*)\'|([^"\'()\s]+))\s*\)/i';

    private const AUTOEMBED = '/(?|^[ \t]*(https?:\/\/[^\s<>"]+)[ \t]*$|<p(?: [^>]*)?>\s*(https?:\/\/[^\s<>"]+)\s*<\/p>)/im';
    /** Block tags around which wpautop() doesn't add line breaks */
    private const AUTOP_BLOCKS = 'table|thead|tfoot|caption|col|colgroup|tbody|tr|td|th|div|dl|dd|dt|ul|ol|li|pre|form|map|area|blockquote|address|style|p|h[1-6]|hr|fieldset|legend|section|article|aside|hgroup|header|footer|nav|figure|figcaption|details|menu|summary';
    /** Tags removed by the HTML sanitizer whose content is lost, e.g. forms and scripts of Custom HTML blocks */
    private const REMOVED_TAGS = 'script|style|form|input|select|textarea|button|object|embed|svg|canvas|noscript';
    /** Maximum width in pixels of images shown within the text like icons */
    private const INLINE_WIDTH = 150;
    /** Names of the services of social links without label like block_core_social_link_services(), others are "Share Icon" */
    private const SOCIAL_NAMES = [
        'fivehundredpx' => '500px', 'amazon' => 'Amazon', 'bandcamp' => 'Bandcamp', 'behance' => 'Behance', 'bluesky' => 'Bluesky',
        'chain' => 'Link', 'codepen' => 'CodePen', 'deviantart' => 'DeviantArt', 'discord' => 'Discord', 'dribbble' => 'Dribbble',
        'dropbox' => 'Dropbox', 'etsy' => 'Etsy', 'facebook' => 'Facebook', 'feed' => 'RSS Feed', 'flickr' => 'Flickr',
        'foursquare' => 'Foursquare', 'goodreads' => 'Goodreads', 'google' => 'Google', 'github' => 'GitHub', 'gravatar' => 'Gravatar',
        'instagram' => 'Instagram', 'lastfm' => 'Last.fm', 'linkedin' => 'LinkedIn', 'mail' => 'Mail', 'mastodon' => 'Mastodon',
        'meetup' => 'Meetup', 'medium' => 'Medium', 'patreon' => 'Patreon', 'pinterest' => 'Pinterest', 'pocket' => 'Pocket',
        'reddit' => 'Reddit', 'share' => 'Share Icon', 'skype' => 'Skype', 'snapchat' => 'Snapchat', 'soundcloud' => 'SoundCloud',
        'spotify' => 'Spotify', 'telegram' => 'Telegram', 'threads' => 'Threads', 'tiktok' => 'TikTok', 'tumblr' => 'Tumblr',
        'twitch' => 'Twitch', 'twitter' => 'Twitter', 'vimeo' => 'Vimeo', 'vk' => 'VK', 'wordpress' => 'WordPress',
        'whatsapp' => 'WhatsApp', 'x' => 'X', 'yelp' => 'Yelp', 'youtube' => 'YouTube',
    ];

    /** @var array<string, string> Footnotes of the current post by their ID in the order of their numbers */
    protected array $footnotes = [];
    /** TRUE if the footnotes of the current post have been added by the footnotes block */
    protected bool $footnotesAdded = false;
    /** @var array<string, string> IDs of the elements by the HTML anchors of the blocks in the current post */
    protected array $anchors = [];
    /** ID of the current post for the element IDs of the blocks with HTML anchors, random IDs are used if NULL */
    protected int|string|null $postId = null;
    /** TRUE if the current post is classic content, whose single newlines are line breaks like by wpautop() */
    protected bool $classic = false;
    /** @var array<string, string|null> File IDs of the image tags already imported while converting the columns block */
    protected array $imported = [];

    /**
     * Initializes the converter.
     *
     * @param \Closure(string): ?string $image Imports the image of the HTML tag and returns the file ID
     * @param \Closure(string, string): ?string $file Imports the audio, video or other file of the URL with the name (empty for the file name of the URL) and returns the file ID
     * @param (\Closure(string): void)|null $warn Shows a warning, e.g. if processing the HTML failed, ignored if NULL
     * @param (\Closure(string): ?string)|null $src Returns the URL of the stored file by its ID for images shown within the text, they aren't imported if NULL
     */
    public function __construct( \Closure $image, protected \Closure $file, ?\Closure $warn = null, protected ?\Closure $src = null )
    {
        parent::__construct( $image, $warn );
    }


    /**
     * Converts the WordPress post content into Pagible content elements.
     *
     * @param array<string, string> $footnotes HTML texts of the footnotes by their ID from the "footnotes" post meta
     * @param int|string|null $postId ID of the post for the element IDs of blocks with HTML anchors, see anchorId()
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}
     */
    public function elements( string $html, array $footnotes = [], int|string|null $postId = null ): array
    {
        $this->postId = $postId;
        $html = Blocks::normalize( $html );
        $html = $this->noTeaser( $html );
        // the "more" tag can contain the text of the link like "<!--more Read on-->", see get_extended()
        $html = $this->result( preg_replace( '/<!--more(.*?)?-->|<!--noteaser-->/', '', $html ), $html );
        $html = str_replace( "\r\n", "\n", $html );
        // the parts of posts split into several pages are shown one after another
        $html = str_replace( '<!--nextpage-->', "\n\n", $html );
        $html = $this->footnoteRefs( $html, $footnotes );
        $this->anchors = [];
        $this->unknownShortcodes( $html );

        // Detect Gutenberg content and use block comments as type hints
        $this->classic = !Blocks::has( $html );
        $results = $this->classic ? $this->htmlBlocks( $html ) : $this->gutenbergBlocks( $html );
        $this->classic = false;

        $result = Elements::merge( ...$results );

        // footnotes are shown at the end if the post has no footnotes block
        if( !$this->footnotesAdded && ( $notes = $this->footnotesBlock() ) ) {
            array_push( $result['elements'], ...$notes['elements'] );
        }

        return ['elements' => $this->anchorLinks( $this->mergeConsecutiveText( $result['elements'] ) ), 'fileIds' => $result['fileIds']];
    }


    /**
     * Warns about the shortcodes of plugins and themes, which are kept as text because only the ones of WordPress core are converted.
     *
     * Shortcodes are recognized by their attributes like "[contact-form-7 id="5"]" or by their closing tag like
     * "[/su_button]", so texts in brackets like "[sic]" aren't reported.
     */
    protected function unknownShortcodes( string $html ): void
    {
        if( !$this->warn || !str_contains( $html, '[' ) ) {
            return;
        }

        preg_match_all( '/(?<!\[)\[([a-z][\w-]*)\s[^\[\]]*=[^\[\]]*\]|\[\/([a-z][\w-]*)\]/i', $html, $matches );
        $names = array_diff( array_unique( array_filter( [...$matches[1], ...$matches[2]] ) ), Shortcode::TAGS );

        if( $names ) {
            $this->warn( '  Shortcodes kept as text: ' . implode( ', ', $names ) );
        }
    }


    /**
     * Imports the image of the HTML tag unless it has already been imported while converting the columns block.
     *
     * @return string|null File ID or NULL if the image can't be imported
     */
    #[\Override]
    protected function image( string $tag ): ?string
    {
        if( $this->imported && ( $key = $this->imageKey( $tag ) ) !== null && array_key_exists( $key, $this->imported ) ) {
            return $this->imported[$key];
        }

        return parent::image( $tag );
    }


    /**
     * Returns the first image tag of the HTML as key for the images imported while converting the columns block.
     */
    protected function imageKey( string $html ): ?string
    {
        return preg_match( self::IMAGE_PATTERN, $html, $match ) ? $match[0] : null;
    }


    /**
     * Remembers the element ID of a block with an HTML anchor like "<h2 id="intro">" for links like "#intro".
     *
     * Links from other posts to the anchor know the element ID from anchorId() in advance, so the element gets
     * this ID if the post ID is known. An element can carry only one ID, so blocks are only merged into one
     * element if they contain one HTML anchor at most. If the element already has the ID of another anchor,
     * e.g. of the first inner block of a columns block which has an HTML anchor too, the next element of the
     * block without anchor gets the ID instead, so links to the anchor point to a position a bit further down.
     * Pagible has no empty element which could carry only the ID in front of the block. If all elements of the
     * block already have the IDs of other anchors, links within the post point to the element but links from
     * other posts point to the start of the page.
     *
     * Blocks without own anchor use the anchor of their first inner block like a paragraph in a quote. The
     * other inner anchors which weren't added by the inner blocks themselves point to the same element.
     *
     * @param array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null $result Content of the block
     * @param int $index Index of the element of the block the anchor belongs to, e.g. of the text after an image element
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null Content with the element ID
     */
    protected function anchor( string $html, ?array $result, int $index = 0 ): ?array
    {
        if( !$result || !is_string( $id = $result['elements'][$index]['id'] ?? null )
            || !( $anchors = array_filter( $this->anchors( $html ), fn( $anchor ) => !isset( $this->anchors[$anchor] ) ) ) )
        {
            return $result;
        }

        $anchor = array_shift( $anchors );

        if( $this->postId !== null )
        {
            foreach( array_slice( $result['elements'], $index, null, true ) as $idx => $element )
            {
                if( is_string( $element['id'] ?? null ) && !in_array( $element['id'], $this->anchors, true ) )
                {
                    $result['elements'][$idx]['id'] = $id = self::anchorId( $this->postId, $anchor );
                    break;
                }
            }
        }

        $this->anchors[$anchor] = $id;

        // links from other posts to the other anchors point to the start of the page
        foreach( $anchors as $alias ) {
            $this->anchors[$alias] = $id;
        }

        return $result;
    }


    /**
     * Returns the index of the element containing the text of an image-text element or of an image followed by text.
     *
     * @param array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>} $result Content from imageText()
     */
    protected function textIndex( array $result ): int
    {
        return ( $result['elements'][0]['type'] ?? null ) === 'image' && isset( $result['elements'][1] ) ? 1 : 0;
    }


    /**
     * Returns the decoded HTML anchor of the block like "intro" for "<h2 id="intro">".
     */
    protected function htmlAnchor( string $html ): ?string
    {
        // attributes like "data-id" aren't anchors
        return preg_match( '/^<[a-z][a-z0-9]*\s(?:[^>]*?\s)?id=["\']([^"\']+)["\']/i', ltrim( $html ), $m ) ? Tags::decode( $m[1] ) : null;
    }


    /**
     * Returns the decoded HTML anchors of the blocks and of their inner blocks in the order of the HTML.
     *
     * Inline tags like the links of footnote references aren't blocks, so only their anchors in the opening tags
     * of the blocks count like in htmlAnchor().
     *
     * @return array<int, string> List of unique anchors
     */
    protected function anchors( string ...$html ): array
    {
        $anchors = [];

        foreach( $html as $part )
        {
            if( ( $anchor = $this->htmlAnchor( $part ) ) !== null ) {
                $anchors[] = $anchor;
            }

            preg_match_all( '/<(?:' . self::AUTOP_BLOCKS . ')\s(?:[^>]*?\s)?id=["\']([^"\']+)["\']/i', $part, $matches );

            foreach( $matches[1] as $anchor ) {
                $anchors[] = Tags::decode( $anchor );
            }
        }

        return array_values( array_unique( $anchors ) );
    }


    /**
     * Returns the number of HTML anchors of the blocks and of their inner blocks.
     *
     * Blocks are only merged into one element if they contain one HTML anchor at most, see anchor().
     */
    protected function anchorCount( string ...$html ): int
    {
        return count( $this->anchors( ...$html ) );
    }


    /**
     * Returns the element ID of the block with the HTML anchor in the post.
     *
     * The ID has the format of Utils::uid() and is the same for each import, so links from other posts like
     * "/my-post/#intro" point to the element regardless of the order the posts are imported in.
     *
     * @param int|string $postId ID of the post containing the block
     * @param string $anchor Decoded HTML anchor of the block like "intro"
     * @return string Element ID
     */
    public static function anchorId( int|string $postId, string $anchor ): string
    {
        return Elements::stableId( md5( $postId . '#' . $anchor, true ) );
    }


    /**
     * Replaces the links to the HTML anchors of the post by links to the elements, which have their ID as anchor.
     *
     * @param array<int, array<string, mixed>> $elements Content elements of the post
     * @return array<int, array<string, mixed>> Content elements with replaced links
     */
    protected function anchorLinks( array $elements ): array
    {
        if( !$this->anchors ) {
            return $elements;
        }

        // links in the code spans and code blocks of Markdown texts and in the code and pre tags of HTML are examples,
        // which are kept like the code elements
        $replace = fn( string $text, string $code ) => !str_contains( $text, '#' ) ? $text : $this->result( preg_replace_callback( '/(?<code>' . $code . ')|(?<link>\]\(|\bhref=["\'])#(?<anchor>[^)\s"\'<>]+)/', function( $m ) {
            return ( $m['code'] ?? '' ) !== '' ? $m[0] : $m['link'] . '#' . ( $this->anchors[rawurldecode( Tags::decode( $m['anchor'] ) )] ?? $m['anchor'] );
        }, $text ), $text );

        // all texts of the elements like the answers of the questions elements from accordions and the table cells contain links
        foreach( $elements as $idx => $el )
        {
            if( is_array( $el['data'] ?? null ) && ( $el['type'] ?? '' ) !== 'code' )
            {
                // escaped backticks don't start code spans
                $code = ( $el['type'] ?? '' ) !== 'html'
                    ? '(?<![\\\\`])(?<ticks>`+)(?!`)[\s\S]*?(?<!`)\k<ticks>(?!`)'
                    : '<(?<tag>code|pre)\b[^>]*>[\s\S]*?<\/\k<tag>\s*>';

                array_walk_recursive( $el['data'], function( &$value ) use ( $replace, $code ) {
                    $value = is_string( $value ) ? $replace( $value, $code ) : $value;
                } );
                $elements[$idx]['data'] = $el['data'];
            }
        }

        return $elements;
    }


    /**
     * Converts the Gutenberg blocks into content.
     *
     * @return array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null>
     */
    protected function gutenbergBlocks( string $html ): array
    {
        $results = $pending = [];
        $entries = Blocks::split( $html );
        $count = count( $entries );

        for( $i = 0; $i < $count; $i++ )
        {
            $entry = $entries[$i];

            if( $entry['type'] === 'footnotes' )
            {
                $results[] = $this->footnotesBlock();
                continue;
            }

            // reusable blocks are replaced by their content before, see Blocks::reusable()
            if( $entry['type'] === 'block' && !empty( $entry['attrs']['cmsTooLarge'] ) )
            {
                $this->warn( '  Reusable block ' . json_encode( $entry['attrs']['ref'] ?? null ) . ' skipped because the reusable blocks of the post are too large' );
                continue;
            }

            if( $entry['type'] === 'block' )
            {
                $this->warn( '  Reusable block ' . json_encode( $entry['attrs']['ref'] ?? null ) . ' not found, unpublished or password protected, skipped' );
                continue;
            }

            // other self-closing blocks are dynamic blocks rendered by WordPress like the latest posts, the query loop
            // and comments blocks show the posts and comments by their dynamic inner blocks, so their content isn't used
            if( $entry['type'] !== null && ( $entry['html'] === '' || in_array( $entry['type'], ['query', 'comments', 'terms-query'], true ) ) )
            {
                $this->warn( '  Dynamic block ' . $entry['type'] . ' skipped' );
                continue;
            }

            $block = Blocks::strip( $entry['html'] );
            if( $block === '' ) {
                continue;
            }

            // aligned images and the following paragraph, list and quote blocks floating around them are image-text elements
            $align = $entry['attrs']['align'] ?? '';
            if( $entry['type'] === 'image' && ( $align === 'left' || $align === 'right' ) )
            {
                // the remaining HTML of images which can't be imported is kept like by parseStandaloneImageBlock()
                if( !( $fileId = $this->image( $block ) ) )
                {
                    $image = preg_match( self::LINKED_IMAGE_PATTERN, $block, $match ) ? $match[0] : '';
                    $this->addBlock( $results, $pending, $block, $this->imageLink( $this->unimported( $block, $image ), $block, $entry['attrs'] ) );
                    continue;
                }

                $textParts = [];
                $anchors = $this->anchorCount( $block );

                // blocks with shortcodes, URLs embedded by WordPress or HTML like "<sub>" aren't text and end the image-text element
                // like a second block with an HTML anchor, because links from other posts only know the ID of one anchor
                while( $i + 1 < $count && in_array( $entries[$i + 1]['type'], ['paragraph', 'list', 'quote', 'pullquote'] )
                    && $this->columnText( $entries[$i + 1]['type'], $nextBlock = Blocks::strip( $entries[$i + 1]['html'] ) )
                    && $anchors + ( $nextAnchors = $this->anchorCount( $nextBlock ) ) <= 1 )
                {
                    $i++;
                    $anchors += $nextAnchors;

                    if( $nextBlock !== '' ) {
                        $textParts[] = $nextBlock;
                    }
                }

                // the caption is the first paragraph and only becomes the link of the image if there's no other text
                $caption = preg_match( '/<figcaption\b[^>]*>(.*?)<\/figcaption>/is', $block, $match ) && trim( $match[1] ) !== '' ? '<p>' . trim( $match[1] ) . '</p>' : '';
                $html = implode( "\n", array_filter( [$caption, ...$textParts], fn( $part ) => $part !== '' ) );
                $result = $this->anchor( $block, $this->imageLink( $this->imageText( $fileId, $html, $align === 'left' ? 'start' : 'end' ), $block, $entry['attrs'], $textParts === [] ) );

                // links to the HTML anchors of the text blocks point to the image-text element or the text element containing them
                foreach( $textParts as $textPart ) {
                    $result = $result ? $this->anchor( $textPart, $result, $this->textIndex( $result ) ) : null;
                }

                $results[] = $result;
                continue;
            }

            // WordPress expands shortcodes and embeds URLs in the whole content, not only in classic content and shortcode blocks
            // the HTML anchor of the block like "<p id="video">https://youtu.be/…</p>" belongs to its first element
            if( in_array( $entry['type'], [null, 'shortcode', 'paragraph', 'html'], true ) && $this->expands( $block ) )
            {
                $this->addBlock( $results, $pending, $block, Elements::merge( ...$this->htmlBlocks( $block ) ) );
                continue;
            }

            $this->addBlock( $results, $pending, $block, $this->gutenbergBlock( $entry, $block ) );
        }

        return $this->pendingAnchors( $results, $pending );
    }


    /**
     * Converts a single Gutenberg block by its block type.
     *
     * Columns, cover, media-text, social links, playlist, details and accordion blocks are parsed with their
     * inner block comments to keep the types of the inner blocks, all others without the block comments.
     *
     * @param array{type: string|null, attrs: array<mixed>, html: string} $entry Block entry from Blocks::split()
     * @param string $block Block HTML without the block comments
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function gutenbergBlock( array $entry, string $block ): ?array
    {
        $type = str_starts_with( (string) $entry['type'], 'core-embed/' ) ? 'embed' : $entry['type'];

        return match( $type ) {
            // decorative and layout-only blocks
            'spacer', 'column', 'group', 'more' => null,
            // separators are horizontal lines like in classic content
            'separator' => $this->text( '<hr>' ),
            'heading' => $this->parseHeadingBlock( $block ) ?? $this->text( $block ),
            'code' => $this->parseCodeBlock( $block ) ?? $this->text( $block ),
            // SyntaxHighlighter blocks have the language only in the block attributes
            'syntaxhighlighter/code' => $this->parseCodeBlock( $block, is_string( $l = $entry['attrs']['language'] ?? null ) ? $l : null ) ?? $this->text( $block ),
            // preformatted texts with formatting like bold text are kept as HTML, plain ones keep their spacing as code,
            // the text before the first tag other than line breaks and code is skipped without backtracking
            'preformatted' => preg_match( '/^<pre\b[^>]*+>(?=.*<\/pre>$)(?:[^<]++|<(?![a-z])|<(?:br|code)\b)*+<(?!(?:br|code)\b)[a-z][^>]*+>(?=.*<\/pre>$)/is', $block ) ? parent::text( $block ) : $this->parseCodeBlock( $block ) ?? $this->text( $block ),
            'details' => $this->parseDetailsBlock( $entry['html'] ) ?? $this->parseDetailsBlock( $block ) ?? $this->text( $block ),
            'image' => $this->imageLink( $this->parseStandaloneImageBlock( $block ) ?? $this->parseImageTextBlock( $block ), $block, $entry['attrs'] ),
            'gallery' => $this->parseGalleryBlock( $block ) ?? $this->parseStandaloneImageBlock( $block ),
            'columns' => $this->parseColumnsBlock( $entry['html'] ),
            'cover', 'media-text' => $this->parseMediaTextBlock( $entry['html'] ),
            'buttons', 'button' => $this->parseButtonsBlock( $block ),
            'file' => $this->parseFileBlock( $block, $entry['attrs'] ) ?? $this->text( $block ),
            'table' => $this->parseTableBlock( $block ) ?? $this->text( $block ),
            'video', 'embed' => $this->parseEmbedBlock( $block ),
            'audio' => $this->parseAudioBlock( $block ),
            // poems and lyrics keep their line breaks but aren't code like preformatted texts
            'verse' => $this->text( $this->verse( $block ) ),
            // the figure of pullquotes only wraps the quote
            'pullquote' => $this->textImages( $this->result( preg_replace( '/^<figure\b[^>]*>(.*)<\/figure>$/is', '$1', $block ), $block ) ),
            'paragraph', 'list', 'quote', 'freeform' => $this->textImages( $block ),
            'social-links' => $this->parseSocialLinksBlock( $entry['html'] ),
            'playlist' => $this->parsePlaylistBlock( $entry['html'] ) ?? $this->parseBlock( $block ),
            'accordion' => $this->parseAccordionBlock( $entry['html'] ) ?? $this->parseBlock( $block ),
            'text-columns' => $this->parseTextColumnsBlock( $block ) ?? $this->parseBlock( $block ),
            'math' => $this->parseMathBlock( $block ) ?? $this->parseBlock( $block ),
            // unknown blocks are detected by their HTML like classic content
            default => $this->parseBlock( $block ),
        };
    }


    /**
     * Converts classic content into content, the shortcodes of WordPress core are converted separately.
     *
     * @return array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null>
     */
    protected function htmlBlocks( string $html ): array
    {
        $results = $pending = [];
        $offset = 0;
        $text = '';

        foreach( Shortcode::matches( $html ) ?? [] as $m )
        {
            $before = substr( $html, $offset, $m[0][1] - $offset );
            $offset = $m[0][1] + strlen( $m[0][0] );

            // escaped shortcodes like "[[gallery]]" are shown as text without the outer brackets
            if( $m[1][0] === '[' && $m[6][0] === ']' )
            {
                $text .= $before . substr( $m[0][0], 1, -1 );
                continue;
            }

            // the HTML anchor of the paragraph containing the shortcode like "<p id="photos">[gallery]</p>" belongs to its element
            $open = preg_match( '/<p\b[^>]*>\s*$/i', $before, $tag ) ? $tag[0] : '';

            $results = $this->classicPart( $results, $pending, $text . substr( $before, 0, strlen( $before ) - strlen( $open ) ) );
            $results[] = $this->anchor( $open, $this->shortcode( $m[2][0], Shortcode::attributes( $m[3][0] ), $m[5][0] ?? '' ) );
            $text = '';

            // shortcodes without content like galleries without images leave their anchor to the following element
            if( array_diff( $this->anchors( $open ), array_keys( $this->anchors ) ) ) {
                $pending[count( $results ) - 1] = $open;
            }
        }

        $results = $this->classicPart( $results, $pending, $text . substr( $html, $offset ) );

        return $this->pendingAnchors( $results, $pending );
    }


    /**
     * Adds the content of classic content between two shortcodes and the HTML anchors of its blocks without elements.
     *
     * @param array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> $results Content of the previous blocks
     * @param array<int, string> $pending Opening tags or blocks with HTML anchors by position of the blocks without elements
     * @param string $html Classic content without shortcodes
     * @return array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> Content of all blocks
     */
    protected function classicPart( array $results, array &$pending, string $html ): array
    {
        $found = [];
        $offset = count( $results );

        foreach( $this->classicBlocks( $html, $found ) as $result ) {
            $results[] = $result;
        }

        foreach( $found as $pos => $block ) {
            $pending[$offset + $pos] = $block;
        }

        return $results;
    }


    /**
     * Adds the content of a block and remembers its HTML anchors if they aren't the ID of an element, see pendingAnchor().
     *
     * Blocks without elements like images which can't be imported and have no link or alternative text would
     * lose their anchor otherwise.
     *
     * @param array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> $results Content of the previous blocks
     * @param array<int, string> $pending Blocks with HTML anchors by position of the blocks without elements
     * @param string $html Block HTML with the HTML anchor
     * @param array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null $result Content of the block
     */
    protected function addBlock( array &$results, array &$pending, string $html, ?array $result ): void
    {
        $results[] = $this->anchor( $html, $result );

        if( array_diff( $this->anchors( $html ), array_keys( $this->anchors ) ) ) {
            $pending[count( $results ) - 1] = $html;
        }
    }


    /**
     * Adds the HTML anchors of the blocks without elements to the next or previous elements, see pendingAnchor().
     *
     * @param array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> $results Content of the blocks
     * @param array<int, string> $pending Blocks with HTML anchors by position of the blocks without elements
     * @return array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> Content with the element IDs
     */
    protected function pendingAnchors( array $results, array $pending ): array
    {
        foreach( $pending as $pos => $html ) {
            $results = $this->pendingAnchor( $results, $pos, $html );
        }

        return $results;
    }


    /**
     * Adds the HTML anchor of a block without elements to the next element or to the previous one at the end of the content.
     *
     * The anchor becomes the ID of the element if it has none of another anchor, see anchor().
     *
     * @param array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> $results Content of the blocks
     * @param int $pos Position of the block without elements in the results
     * @param string $html Opening tag of the block with the HTML anchor
     * @return array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null> Content with the element ID
     */
    protected function pendingAnchor( array $results, int $pos, string $html ): array
    {
        for( $idx = $pos + 1; $idx < count( $results ); $idx++ )
        {
            if( !empty( $results[$idx]['elements'] ) ) {
                $results[$idx] = $this->anchor( $html, $results[$idx] );
                return $results;
            }
        }

        for( $idx = $pos - 1; $idx >= 0; $idx-- )
        {
            if( !empty( $results[$idx]['elements'] ) ) {
                $results[$idx] = $this->anchor( $html, $results[$idx], count( $results[$idx]['elements'] ) - 1 );
                return $results;
            }
        }

        return $results;
    }


    /**
     * Converts the HTML blocks of classic content without shortcodes into content.
     *
     * @param array<int, string>|null $pending Returns the blocks with HTML anchors by position of the blocks without elements
     *  instead of adding their anchors to the next or previous elements, e.g. if more content follows
     * @param-out ($pending is null ? null : array<int, string>) $pending
     * @return array<int, array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null>
     */
    protected function classicBlocks( string $html, ?array &$pending = null ): array
    {
        $results = $found = [];
        // blocks like "0" are content too
        $blocks = array_values( array_filter( array_map( 'trim', $this->splitIntoBlocks( $html ) ), fn( $block ) => $block !== '' ) );
        $count = count( $blocks );

        for( $i = 0; $i < $count; $i++ )
        {
            $block = $blocks[$i];

            // images floated by the "alignleft" or "alignright" class are shown next to the following texts like aligned image blocks
            if( preg_match( '/^(?:' . Tags::LINK_TAG . '\s*)?<img\b' . Markdown::ATTR . '*?\sclass\s*=\s*["\'][^"\']*\balign(left|right)\b' . Markdown::ATTRS . '>(?:\s*<\/a>)?$/is', $block, $align ) )
            {
                $attrs = ['linkDestination' => $this->linkDestination( $block )];

                // like aligned image blocks, the link and the anchor of images which can't be imported are kept
                // and the following texts stay separate elements
                if( !( $fileId = $this->image( $block ) ) )
                {
                    $image = preg_match( self::LINKED_IMAGE_PATTERN, $block, $match ) ? $match[0] : '';
                    $this->addBlock( $results, $found, $block, $this->imageLink( $this->unimported( $block, $image ), $block, $attrs ) );
                    continue;
                }

                $textParts = [];
                $anchors = $this->anchorCount( $block );

                // like aligned image blocks, only texts which can be converted to Markdown without a second HTML anchor follow the image,
                // others like headings, tables, notices, details, iframes, images or embedded URLs would lose their content in the text
                while( $i + 1 < $count && !preg_match( self::AUTOEMBED, $blocks[$i + 1] )
                    && !$this->hasUnconvertibleHtml( $nextBlock = $this->autop( $blocks[$i + 1] ) )
                    && $anchors + ( $nextAnchors = $this->anchorCount( $nextBlock ) ) <= 1 )
                {
                    $i++;
                    $anchors += $nextAnchors;
                    $textParts[] = $nextBlock;
                }

                $position = strtolower( $align[1] ) === 'left' ? 'start' : 'end';
                $result = $this->anchor( $block, $this->imageLink( $this->imageText( $fileId, implode( "\n\n", $textParts ), $position ), $block, $attrs, false ) );

                // links to the HTML anchors of the text blocks point to the image-text element or the text element containing them
                foreach( $textParts as $textPart ) {
                    $result = $result ? $this->anchor( $textPart, $result, $this->textIndex( $result ) ) : null;
                }

                $results[] = $result;
                continue;
            }

            // details convert their content like classic content themselves
            if( preg_match( '/^<details\b/i', $block ) )
            {
                $this->addBlock( $results, $found, $block, $this->parseDetailsBlock( $block ) ?? $this->parseBlock( $this->autop( $block ) ) );
                continue;
            }

            if( preg_match( '/^<(?:pre|h[1-6])\b/i', $block ) )
            {
                $this->addBlock( $results, $found, $block, $this->parseBlock( $block ) );
                continue;
            }

            // URLs on their own line or in their own paragraph are embedded by WordPress, the URL is captured by the pattern
            // and the HTML anchor of the paragraph like "<p id="video">https://youtu.be/…</p>" belongs to the embedded URL
            preg_match_all( self::AUTOEMBED, $block, $embeds );

            foreach( preg_split( self::AUTOEMBED, $block, -1, PREG_SPLIT_DELIM_CAPTURE ) ?: [$block] as $idx => $part )
            {
                if( $idx % 2 ) {
                    $this->addBlock( $results, $found, $embeds[0][intdiv( $idx, 2 )] ?? '', $this->embed( $part ) );
                } elseif( ( $part = trim( $part ) ) !== '' ) {
                    // notices split their text into paragraphs at blank lines themselves
                    $notice = preg_match( '/^<div class="(?:tip|note|caution)">/i', $part );
                    $this->addBlock( $results, $found, $part, $this->parseBlock( $notice ? $part : $this->autop( $part ) ) );
                }
            }
        }

        if( $pending !== null )
        {
            $pending = $found;
            return $results;
        }

        return $this->pendingAnchors( $results, $found );
    }


    /**
     * Removes the teaser before the "more" tag which isn't shown on the page of the post like get_the_content().
     *
     * WordPress hides the teaser if the content contains "<!--noteaser-->", e.g. from the "Hide the excerpt on the
     * full content page" setting of the more block, and the "more" tag is on the first page of paginated posts.
     */
    protected function noTeaser( string $html ): string
    {
        if( !str_contains( $html, '<!--noteaser-->' ) ) {
            return $html;
        }

        $first = explode( '<!--nextpage-->', $html, 2 )[0];

        if( !preg_match( '/<!--more(.*?)?-->/', $first, $m, PREG_OFFSET_CAPTURE ) ) {
            return $html;
        }

        return substr( $html, $m[0][1] + strlen( $m[0][0] ) );
    }


    /**
     * Adds line breaks for the single newlines of classic content like wpautop(), except next to block tags.
     *
     * The URLs on their own line are embedded before like WordPress does, so the line breaks don't hide them.
     */
    protected function autop( string $html ): string
    {
        if( !$this->classic || !str_contains( $html, "\n" ) ) {
            return $html;
        }

        // newlines in tags only separate attributes
        $html = $this->result( preg_replace_callback( '/<[^>]*>/s', fn( $m ) => str_replace( "\n", ' ', $m[0] ), $html ), $html );
        $html = $this->result( preg_replace( '/(?:<br\s*\/?>)?[ \t]*\n\s*/i', '<br>', trim( $html ) ), $html );

        return $this->result( preg_replace( [
            '#(</?(?:' . self::AUTOP_BLOCKS . ')\b[^>]*>)<br>#i',
            '#<br>(</?(?:' . self::AUTOP_BLOCKS . ')\b[^>]*>)#i',
        ], '$1', $html ), $html );
    }


    /**
     * Converts a text block into a text element with Markdown or an HTML element.
     *
     * If the HTML can be fully converted to Markdown, the "text" element is used,
     * otherwise the "html" element.
     *
     * @return ContentElements|null
     */
    #[\Override]
    public function text( string $block ): ?array
    {
        // texts like "0" are content
        if( ( $block = trim( $block ) ) === '' ) {
            return null;
        }

        $block = $this->citations( $this->reversedLists( $block ) );

        // the HTML is only converted to Markdown if it's convertible
        if( !$this->hasUnconvertibleHtml( $block ) && ( $markdown = Markdown::fromHtml( $block ) ) !== '' ) {
            return Elements::content( Elements::create( 'text', ['text' => $markdown] ) );
        }

        // forms, scripts and other tags are removed when sanitizing the HTML
        if( $this->warn && preg_match_all( '/<(' . self::REMOVED_TAGS . ')\b/i', $block, $m ) ) {
            $this->warn( '  HTML removed: ' . implode( ', ', array_unique( array_map( 'strtolower', $m[1] ) ) ) );
        }

        // HTML without content after sanitizing like "<!--nextpage-->" isn't added as empty element
        return parent::text( $block );
    }


    /**
     * Adds the citation of quotes and pullquotes as last paragraph, because the <cite> tag can't be converted to Markdown.
     */
    protected function citations( string $html ): string
    {
        if( !str_contains( $html, '<cite' ) ) {
            return $html;
        }

        $html = $this->result( preg_replace_callback( '/<cite\b[^>]*>(.*?)<\/cite>(\s*<\/blockquote>)/is', function( $m ) {
            return ( trim( strip_tags( $m[1] ) ) !== '' ? '<p>— ' . trim( $m[1] ) . '</p>' : '' ) . $m[2];
        }, $html ), $html );

        // other citations like the titles of works are shown in italics like by the browsers
        return $this->result( preg_replace( '/<cite\b[^>]*>(.*?)<\/cite>/is', '<em>$1</em>', $html ), $html );
    }


    /**
     * Numbers the items of reversed lists, because the "reversed" attribute is removed when sanitizing the HTML.
     */
    protected function reversedLists( string $html ): string
    {
        if( !preg_match( '/<ol\b[^>]*\sreversed\b/i', $html ) ) {
            return $html;
        }

        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors( true );
        $loaded = $doc->loadHTML( '<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );

        if( !$loaded || !( $root = $doc->getElementsByTagName( 'div' )->item( 0 ) ) ) {
            return $html;
        }

        foreach( iterator_to_array( $doc->getElementsByTagName( 'ol' ) ) as $list )
        {
            if( !$list->hasAttribute( 'reversed' ) ) {
                continue;
            }

            $items = array_filter( iterator_to_array( $list->childNodes ), fn( $node ) => $node instanceof \DOMElement && strtolower( $node->tagName ) === 'li' );
            $number = $list->hasAttribute( 'start' ) ? (int) $list->getAttribute( 'start' ) : count( $items );

            foreach( $items as $item ) {
                $item->setAttribute( 'value', (string) $number-- );
            }

            $list->removeAttribute( 'reversed' );
        }

        $result = '';
        foreach( $root->childNodes as $node ) {
            $result .= $doc->saveHTML( $node );
        }

        return $result;
    }


    /**
     * Cleans a code block by removing HTML tags and decoding entities.
     */
    protected function cleanCodeBlock( string $code ): string
    {
        $code = html_entity_decode( $this->codeText( $code ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        // the indentation of the first line is kept, only empty lines at the start and end are removed
        return rtrim( $this->result( preg_replace( '/^(?:[ \t]*\n)+/', '', $code ), $code ) );
    }


    /**
     * Checks if HTML contains tags that cannot be fully converted to markdown.
     *
     * Simple inline formatting (bold, italic, links, code, paragraphs, line breaks,
     * lists, blockquotes) is convertible. Anything else (tables, divs, figures,
     * iframes, etc.) is not.
     */
    protected function hasUnconvertibleHtml( string $html ): bool
    {
        // superscript and subscript like "m<sup>2</sup>" aren't available in Markdown, only the footnote numbers like "<sup>[1]</sup>" are kept
        $convertible = 'p|br|strong|b|em|i|a|code|ul|ol|li|blockquote|span|del|s|mark|abbr|hr';
        // a ">" in quoted attribute values like title="1 > 0" doesn't end the tag
        $stripped = preg_replace( ['/<sup>\[\d+\]<\/sup>/', '/<\/?(' . $convertible . ')(\s' . Markdown::ATTRS . ')?\/?>/i'], '', $html );

        // the HTML is kept if the tags can't be checked, Markdown can't use the numbers of list items, e.g. of reversed lists
        return $stripped === null || (bool) preg_match( '/<[a-z][a-z0-9]*[\s>\/]/i', $stripped ) || (bool) preg_match( '/<li\b[^>]*\svalue=/i', $html )
            // Markdown lists can't use letters and roman numbers
            || (bool) preg_match( '/<ol\b[^>]*(?:\stype=["\']?[aAiI]\b|\sstyle=["\'][^"\']*list-style(?:-type)?:\s*(?:lower|upper)-(?:alpha|latin|roman|greek))/i', $html );
    }


    /**
     * Creates an image-text element from an imported image and HTML text.
     *
     * Falls back to an image element without text or to a text element without image.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}
     */
    protected function imageText( ?string $fileId, string $html, ?string $position = null ): array
    {
        $html = $this->result( preg_replace( '/<(figure|div|figcaption)[^>]*>|<\/(figure|div|figcaption)>/i', '', $html ), $html );
        // headings like the ones of covers are bold paragraphs because image-text elements have no title
        $html = $this->result( preg_replace( '/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/is', '<p><strong>$1</strong></p>', $html ), $html );
        // like the other texts, citations are marked and reversed lists count down
        $html = $this->citations( $this->reversedLists( $html ) );

        // numbered list items can't be converted to Markdown, so the image and the HTML text are separate elements
        if( preg_match( '/<li\b[^>]*\svalue=/i', $html ) ) {
            return Elements::merge( $fileId ? Elements::fileContent( 'image', $fileId ) : Elements::content(), $this->text( $html ) );
        }

        $text = Markdown::fromHtml( $html );

        if( $fileId && $text !== '' )
        {
            $data = ['text' => $text, 'file' => Elements::file( $fileId )];

            return [
                'elements' => [Elements::create( 'image-text', $position ? $data + ['position' => $position] : $data )],
                'fileIds' => [$fileId],
            ];
        }

        if( $fileId ) {
            return Elements::fileContent( 'image', $fileId );
        }

        // the text is already Markdown and would be escaped again by text()
        return $text !== '' ? Elements::content( Elements::create( 'text', ['text' => $text] ) ) : Elements::content();
    }


    /**
     * Replaces the footnote references of the post content by their numbers in brackets like "[1]".
     *
     * WordPress numbers the footnotes in the order of their references, the anchors of the references
     * aren't available in Pagible texts. The footnotes are remembered for footnotesBlock().
     *
     * @param array<string, string> $footnotes HTML texts of the footnotes by their ID
     */
    protected function footnoteRefs( string $html, array $footnotes ): string
    {
        $numbers = [];
        $this->footnotesAdded = false;

        if( str_contains( $html, 'data-fn' ) )
        {
            $html = $this->result( preg_replace_callback( '/<sup\b[^>]*\bdata-fn=["\']([^"\']+)["\'][^>]*>.*?<\/sup>/is', function( $m ) use ( &$numbers ) {
                return '<sup>[' . ( $numbers[$m[1]] ??= count( $numbers ) + 1 ) . ']</sup>';
            }, $html ), $html );
        }

        // footnotes without reference are shown after the referenced ones
        $this->footnotes = array_filter( array_replace( array_fill_keys( array_map( 'strval', array_keys( $numbers ) ), '' ), $footnotes ), fn( $text ) => trim( $text ) !== '' );

        return $html;
    }


    /**
     * Converts the footnotes of the post into a text element with a numbered list.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function footnotesBlock(): ?array
    {
        if( $this->footnotesAdded || !$this->footnotes ) {
            return null;
        }

        $this->footnotesAdded = true;
        return $this->text( '<ol>' . implode( '', array_map( fn( $text ) => '<li>' . $text . '</li>', $this->footnotes ) ) . '</ol>' );
    }


    /**
     * Merges consecutive text elements (same type) into a single element.
     *
     * Consecutive "text" elements are joined with double newline (markdown).
     * Consecutive "html" elements are concatenated directly.
     *
     * @param array<int, array<string, mixed>> $elements
     * @return array<int, array<string, mixed>>
     */
    protected function mergeConsecutiveText( array $elements ): array
    {
        $merged = [];

        foreach( $elements as $el )
        {
            $prev = end( $merged );

            // elements with HTML anchors are kept separately, so links point to the start of their text
            if( $prev && $prev['type'] === $el['type']
                && in_array( $el['type'], ['text', 'html'] )
                && isset( $prev['data']['text'] ) && isset( $el['data']['text'] )
                && !in_array( $el['id'] ?? null, $this->anchors, true ) )
            {
                $sep = $el['type'] === 'text' ? "\n\n" : '';
                $merged[count( $merged ) - 1]['data']['text'] .= $sep . $el['data']['text'];
            }
            else
            {
                $merged[] = $el;
            }
        }

        return $merged;
    }


    /**
     * Parses an accordion block into a questions element with the titles of the headings and the texts of the panels.
     *
     * Accordions whose panels contain more than text like images are converted like other blocks.
     *
     * @return ContentElements|null
     */
    protected function parseAccordionBlock( string $block ): ?array
    {
        $pattern = '/<!--\s*wp:accordion-item(?:\s+' . Blocks::ATTRS . ')?\s*-->(.*?)<!--\s*\/wp:accordion-item\s*-->/is';

        if( !preg_match_all( $pattern, $block, $matches ) ) {
            return null;
        }

        $items = $panels = $results = [];

        foreach( $matches[1] as $item )
        {
            $title = preg_match( '/<span\b[^>]*\bwp-block-accordion-heading__toggle-title\b[^>]*>(.*?)<\/span>/is', $item, $m )
                ? trim( Tags::decode( strip_tags( $m[1] ) ) ) : '';
            $panel = preg_match( '/<!--\s*wp:accordion-panel(?:\s+' . Blocks::ATTRS . ')?\s*-->(.*?)<!--\s*\/wp:accordion-panel\s*-->/is', $item, $m )
                ? $this->result( preg_replace( '/^\s*<div\b[^>]*>(.*)<\/div>\s*$/is', '$1', $m[1] ), $m[1] ) : '';
            $text = null;

            // the text is only converted while the panel can still be an answer, shortcodes and URLs embedded by WordPress aren't text
            if( $items !== null && $title !== '' && !$this->expands( $stripped = Blocks::strip( $panel ) ) )
            {
                // texts with HTML aren't answers and panels with inner blocks are converted by their blocks below, which report the warnings
                $warn = $this->warn;
                $this->warn = Blocks::has( $panel ) ? null : $warn;

                try {
                    $text = $this->text( $stripped );
                } finally {
                    $this->warn = $warn;
                }
            }

            // questions need a title and an answer which is a text
            if( $items !== null && count( $text['elements'] ?? [] ) === 1 && ( $text['elements'][0]['type'] ?? null ) === 'text' ) {
                $items[] = ['title' => $title, 'text' => $text['elements'][0]['data']['text'] ?? ''];
            } else {
                $items = null;
            }

            $panels[] = [$title, $panel, $text];
        }

        // the HTML anchors of the panels refer to the questions element, see anchor()
        if( $items !== null ) {
            return Elements::content( Elements::create( 'questions', ['title' => '', 'items' => $items] ) );
        }

        // other items are converted like details blocks with the bold title followed by the inner blocks of the panel,
        // only now because the inner blocks add their HTML anchors and the elements must not be dropped afterwards
        foreach( $panels as [$title, $panel, $text] )
        {
            $title = $title !== '' ? $this->text( $this->label( htmlspecialchars( $title, ENT_QUOTES ) ) ) : null;
            $results[] = Elements::merge( $title, ...match( true ) {
                Blocks::has( $panel ) => $this->gutenbergBlocks( $panel ),
                $text !== null => [$text],
                // panels without inner blocks are converted like classic content if they weren't converted to text before
                default => $this->expands( $stripped = Blocks::strip( $panel ) ) ? $this->htmlBlocks( $stripped ) : [$this->text( $stripped )],
            } );
        }

        return ( $merged = Elements::merge( ...$results ) )['elements'] ? $merged : null;
    }


    /**
     * Parses a deprecated text columns block, whose columns contain HTML without inner blocks, into text.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function parseTextColumnsBlock( string $block ): ?array
    {
        // nested divs within the columns are balanced, so their end doesn't end the column
        $div = '(?<div><div\b[^>]*+>(?:[^<]++|<(?!\/?div\b)|(?&div))*+<\/div>)';
        if( !preg_match_all( '/<div\b[^>]*\bclass="[^"]*\bwp-block-column\b[^"]*"[^>]*>((?:[^<]++|<(?!\/?div\b)|' . $div . ')*+)<\/div>/is', $block, $matches ) ) {
            return null;
        }

        return ( $merged = Elements::merge( ...array_map( fn( $html ) => $this->text( $html ), $matches[1] ) ) )['elements'] ? $merged : null;
    }


    /**
     * Parses a math block into a code element with the LaTeX source of the formula, which can't be shown as formula.
     *
     * @return ContentElements|null
     */
    protected function parseMathBlock( string $block ): ?array
    {
        if( !preg_match( '/<annotation\b[^>]*\bencoding=["\']application\/x-tex["\'][^>]*>(.*?)<\/annotation>/is', $block, $m )
            || ( $latex = trim( Tags::decode( $m[1] ) ) ) === '' )
        {
            return null;
        }

        $this->warn( '  Math formula kept as LaTeX code: ' . $latex );

        return Elements::content( Elements::create( 'code', ['language' => 'latex', 'text' => $latex] ) );
    }


    /**
     * Parses an audio block into an audio element followed by the caption as text.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    protected function parseAudioBlock( string $block ): ?array
    {
        if( $caption = $this->figcaption( $block ) ) {
            return ( $merged = Elements::merge( $this->parseAudioBlock( $block ), $caption ) )['elements'] ? $merged : null;
        }

        if( ( $url = $this->mediaSource( $block, 'audio' ) ) === '' ) {
            return null;
        }

        // files which can't be imported like relative URLs become links like in mediaShortcode()
        return ( $fileId = ( $this->file )( Tags::decode( $url ), '' ) ) ? Elements::fileContent( 'audio', $fileId ) : $this->link( $url );
    }


    /**
     * Returns the source URL of the audio or video tag or of its first <source> tag.
     *
     * Only the "src" attribute is used, not the ones ending in "src" like "data-src" of lazy loading plugins or
     * text like "src=x" within the values of other attributes.
     *
     * @param string $block HTML with the media tag like '<video src="a.mp4"></video>'
     * @param string $name Name of the media tag, i.e. "audio" or "video"
     * @return string URL with HTML entities or an empty string if there's none
     */
    protected function mediaSource( string $block, string $name ): string
    {
        // custom elements like <video-js> aren't media tags
        if( !preg_match( '/<' . $name . '(?=[\s>\/])' . Markdown::ATTRS . '>/i', $block, $tag, PREG_OFFSET_CAPTURE ) ) {
            return '';
        }

        if( ( $url = trim( Tags::attribute( $tag[0][0], 'src' ) ) ) !== '' ) {
            return $url;
        }

        // only the <source> tags within the media tag
        $content = preg_split( '/<\/' . $name . '(?=[\s>\/])/i', substr( $block, $tag[0][1] + strlen( $tag[0][0] ) ), 2 )[0] ?? '';
        preg_match_all( '/<source(?=[\s>\/])' . Markdown::ATTRS . '>/i', $content, $sources );

        foreach( $sources[0] as $source )
        {
            if( ( $url = trim( Tags::attribute( $source, 'src' ) ) ) !== '' ) {
                return $url;
            }
        }

        return '';
    }


    /**
     * Detects the type of a classic content or unknown Gutenberg block by its HTML.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    #[\Override]
    protected function parseBlock( string $block ): ?array
    {
        // iframes like the ones in Custom HTML blocks are removed when sanitizing the HTML
        if( preg_match( '/<iframe\b/i', $block ) ) {
            return $this->iframes( $block );
        }

        return $this->parseHeadingBlock( $block ) ?? $this->parseCodeBlock( $block )
            ?? $this->parseStandaloneImageBlock( $block ) ?? $this->parseNoticeBlock( $block )
            ?? ( preg_match( '/^<table\b[^>]*>.*<\/table>$/is', $block ) ? $this->parseTableBlock( $block ) : null )
            ?? $this->textImages( $block );
    }


    /**
     * Converts a text block which may contain images.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function textImages( string $block ): ?array
    {
        if( preg_match( self::IMAGE_PATTERN, $block ) ) {
            return $this->inlineImages( $block ) ?? $this->parseImageTextBlock( $block );
        }

        return $this->text( $block );
    }


    /**
     * Keeps a text with small images shown within the text like icons as HTML.
     *
     * The inline images of the block editor and small images of classic content without alignment and size
     * class are shown within the text by WordPress. Pagible elements can't contain images, so the images are
     * imported as files and the HTML refers to the URLs of the stored files. Images which can't be imported
     * keep their URL.
     *
     * @return ContentElements|null HTML element or NULL if the images aren't inline images or there's no text
     */
    protected function inlineImages( string $block ): ?array
    {
        preg_match_all( self::IMAGE_PATTERN, $block, $matches );

        foreach( $matches[0] as $tag )
        {
            // the width of the style is used by the browsers instead of the width attribute
            $width = preg_match( '/(?<![\w-])width\s*:\s*(\d+(?:\.\d+)?)px/i', Tags::decodedAttribute( $tag, 'style' ), $m )
                || preg_match( '/^\s*(\d+)/', Tags::attribute( $tag, 'width' ), $m ) ? (float) $m[1] : 0;

            if( preg_match( '/\b(?:align[a-z]+|size-[a-z0-9_-]+)\b/i', Tags::attribute( $tag, 'class' ) ) || $width <= 0 || $width > self::INLINE_WIDTH ) {
                return null;
            }
        }

        if( !$matches[0] || trim( html_entity_decode( strip_tags( $block ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), " \t\n\r\0\x0B\u{a0}" ) === '' ) {
            return null;
        }

        $urls = $fileIds = [];
        $html = $this->result( preg_replace_callback( self::IMAGE_PATTERN, function( $m ) use ( &$urls, &$fileIds ) {
            // the other sizes of the image aren't imported, the stored file is shown in all sizes
            $tag = Tags::remove( $m[0], ['srcset', 'sizes'] );
            $fileId = $this->src ? ( $this->image )( $tag ) : null;

            if( ( $url = $fileId !== null ? ( $this->src )( $fileId ) : null ) !== null ) {
                $fileIds[] = $fileId;
            } elseif( ( $url = Tags::decodedSource( $tag )['src'] ?? null ) === null ) {
                return $tag;
            }

            $urls[] = $url;

            // lazy loaded images contain their source in other attributes and not in "src", so they would be removed without source
            // a "/" closing the tag directly after an unquoted value like in <img width=20/> would become part of the value
            $tag = Tags::remove( $tag, ['src', 'data-src', 'data-lazy-src', 'data-original', 'data-srcset', 'data-lazy-srcset', 'data-sizes'] );
            return '<img src="' . Tags::encode( $url ) . '"' . preg_replace( '#/>$#', ' />', substr( $tag, 4 ) );
        }, $block ), $block );

        if( $urls ) {
            $this->warn( '  Inline images kept as HTML: ' . implode( ', ', array_unique( $urls ) ) );
        }

        // the "reversed" attribute is removed when sanitizing the HTML, so the items are numbered before
        return ( $content = parent::text( $this->reversedLists( $html ) ) ) ? Elements::merge( $content, ['elements' => [], 'fileIds' => $fileIds] ) : null;
    }


    /**
     * Converts the iframes of the HTML into HTML elements, the other HTML is converted separately.
     *
     * The iframes of YouTube and Vimeo players are kept as iframes because their videos can't be shown by video elements.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    protected function iframes( string $html ): ?array
    {
        $results = [];
        $parts = preg_split( '/(<iframe\b[^>]*>(?:.*?<\/iframe>)?)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE ) ?: [$html];

        foreach( $parts as $idx => $part )
        {
            if( $idx % 2 )
            {
                $results[] = $this->iframe( preg_match( '/^<iframe\b[^>]*>/i', $part, $m ) ? $m[0] : $part );
            }
            elseif( trim( strip_tags( $part, '<img><video><audio><table>' ) ) !== '' || preg_match( '/<(?:' . self::REMOVED_TAGS . ')\b/i', $part ) )
            {
                $results[] = $this->parseBlock( trim( $part ) );
            }
        }

        return ( $merged = Elements::merge( ...$results ) )['elements'] ? $merged : null;
    }


    /**
     * Warns about iframes removed because their URL isn't a web URL.
     *
     * @param string $tag Opening iframe tag
     */
    #[\Override]
    protected function iframeRemoved( string $tag ): void
    {
        $this->warn( '  Iframe removed: ' . Tags::decodedAttribute( $tag, 'src' ) );
    }


    /**
     * Converts the <pre> tag of a verse block into a paragraph with line breaks.
     */
    protected function verse( string $block ): string
    {
        if( !preg_match( '/^<pre\b[^>]*>(.*)<\/pre>$/is', $block, $m ) ) {
            return $block;
        }

        // the indentation of the lines is kept as non-breaking spaces, only empty lines at the start and end are removed
        $lines = array_map( 'rtrim', preg_split( '/<br\s*\/?>|\n/i', $m[1] ) ?: [] );
        $lines = array_map( fn( $line ) => $this->result( preg_replace_callback( '/^[ \t]+/', fn( $s ) => str_repeat( '&nbsp;', strlen( str_replace( "\t", '    ', $s[0] ) ) ), $line ), $line ), $lines );

        while( $lines && trim( (string) end( $lines ) ) === '' ) {
            array_pop( $lines );
        }

        while( $lines && trim( $lines[0] ) === '' ) {
            array_shift( $lines );
        }

        return '<p>' . implode( '<br>', $lines ) . '</p>';
    }


    /**
     * Parses a heading into a heading element and warns about the links in the heading, which are removed.
     *
     * @return ContentElements|null
     */
    #[\Override]
    protected function parseHeadingBlock( string $block ): ?array
    {
        $result = parent::parseHeadingBlock( $block );

        if( $result && $this->warn && preg_match_all( '/<a\b[^>]*\bhref=["\']([^"\']+)["\']/i', $block, $m ) ) {
            $this->warn( '  Links removed from heading "' . ( $result['elements'][0]['data']['title'] ?? '' ) . '": ' . implode( ', ', array_map( [Tags::class, 'decode'], $m[1] ) ) );
        }

        return $result;
    }


    /**
     * Parses a buttons block into a text with the links of the buttons, each in its own paragraph.
     *
     * Like WordPress, buttons without content except comments aren't shown.
     *
     * @return ContentElements|null
     */
    protected function parseButtonsBlock( string $block ): ?array
    {
        // the HTML anchor of a button is in the div wrapping the link
        if( !preg_match_all( '/(?:<div\b[^>]*>\s*)?<a\b[^>]*>(.*?)<\/a>/is', $block, $m ) ) {
            return null;
        }

        $links = array_filter( $m[0], fn( $link, $idx ) => preg_replace( '/<!--.*?-->/s', '', $m[1][$idx] ) !== '', ARRAY_FILTER_USE_BOTH );
        $text = fn( string $link ) => '<p>' . strip_tags( $link, '<a><strong><b><em><i>' ) . '</p>';

        if( !$links ) {
            return ['elements' => [], 'fileIds' => []];
        }

        // several buttons with HTML anchors are separate elements because links from other posts only know the ID of one anchor
        if( $this->anchorCount( $block ) <= 1 ) {
            return $this->text( implode( '', array_map( $text, $links ) ) );
        }

        return Elements::merge( ...array_map( fn( $link ) => $this->anchor( $link, $this->text( $text( $link ) ) ), $links ) );
    }


    /**
     * Parses a <pre> tag into a code element.
     *
     * The language is taken from the "language" attribute of SyntaxHighlighter blocks, the "language-*" class
     * of Prism and highlight.js, the "brush" class of SyntaxHighlighter or the "lang" attribute of WP-Syntax.
     *
     * @param string|null $language Language from the attributes of the block, NULL to use the HTML
     * @return ContentElements|null
     */
    #[\Override]
    protected function parseCodeBlock( string $block, ?string $language = null ): ?array
    {
        if( !preg_match( '/^<pre[^>]*>(.*?)<\/pre>$/is', $block, $m ) ) {
            return null;
        }

        if( $language === null || ( $language = $this->codeLanguage( $language ) ) === '' )
        {
            $language = '';

            foreach( [
                '/<(?:pre|code)\b[^>]*(?<![\w:-])class=["\'](?:[^"\']*\s)?language-([\w+#.-]+)/i',
                '/<(?:pre|code)\b[^>]*(?<![\w:-])class=["\'](?:[^"\']*\s)?brush:\s*([\w+#.-]+)/i',
                '/<pre\b[^>]*(?<![\w:-])lang=["\']?([\w+#.-]+)/i',
            ] as $pattern )
            {
                if( preg_match( $pattern, $block, $lang ) && ( $language = $this->codeLanguage( $lang[1] ) ) !== '' ) {
                    break;
                }
            }
        }

        return Elements::content( Elements::create( 'code', [
            'language' => $language,
            'text' => $this->cleanCodeBlock( $m[1] ),
        ] ) );
    }


    /**
     * Returns the language of the code in lower case.
     *
     * Languages of texts with a region like "en-US" in the "lang" attribute aren't languages of code.
     *
     * @return string Language of the code or an empty string if it isn't valid
     */
    protected function codeLanguage( string $language ): string
    {
        $language = strtolower( trim( $language ) );
        return preg_match( '/^[\w+#.-]+$/', $language ) && !preg_match( '/^[a-z]{2,3}[-_][a-z]{2,4}$/', $language ) ? $language : '';
    }


    /**
     * Parses a wp:columns block into an image-text element if it contains
     * one image column and one text column, otherwise processes inner content.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function parseColumnsBlock( string $block ): ?array
    {
        // the columns are split by their block comments because columns can contain nested columns blocks
        $columns = array_column( array_filter( Blocks::split( $block ), fn( $entry ) => $entry['type'] === 'column' ), 'html' );

        if( !$columns ) {
            return null;
        }

        // Unwrap the column div but keep the block comments so the inner block types survive, the column divs keep their HTML anchors
        $wrappers = array_map( fn( $colContent ) => preg_match( '/^<div[^>]*>/i', ltrim( $colContent ), $m ) ? $m[0] : '', $columns );
        $columns = array_map( fn( $colContent ) => $this->result( preg_replace( '/^<div[^>]*>(.*)<\/div>$/is', '$1', $colContent ), $colContent ), $columns );

        // images imported for the image-text element are only remembered for the fallback
        $imported = $this->imported;

        if( $result = $this->columnsImageText( $block, $columns, $wrappers ) ) {
            return $result;
        }

        // Fallback: process all column content as individual blocks
        $results = [];

        try
        {
            // the inner blocks are converted like the top level blocks, so dynamic blocks are reported too
            foreach( $columns as $idx => $colContent ) {
                $results[] = $this->anchor( $wrappers[$idx], Elements::merge( ...$this->gutenbergBlocks( $colContent ) ) );
            }
        }
        finally
        {
            $this->imported = $imported;
        }

        return ( $merged = Elements::merge( ...$results ) )['elements'] ? $merged : null;
    }


    /**
     * Converts the columns into an image-text element if one column contains only an image and the others only text.
     *
     * Columns with other blocks like images with caption, tables, embeds or buttons would lose their content in the
     * text of the image-text element. The columns can contain only one block with an HTML anchor because links from
     * other posts only know the element ID of one anchor, see anchor().
     *
     * @param string $block HTML of the columns block with the block comments of the columns
     * @param array<int, string> $columns HTML of the columns without their wrapping div but with the block comments
     * @param array<int, string> $wrappers Opening tags of the wrapping divs of the columns, which can have HTML anchors
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null Image-text element or NULL
     */
    protected function columnsImageText( string $block, array $columns, array $wrappers ): ?array
    {
        $image = null;
        $attrs = [];
        $position = 'start';
        $textParts = [];
        $textBefore = 0;
        // the opening tag of the columns block only, the inner blocks are counted separately
        $anchored = [preg_match( '/^\s*<[^>]*>/', $block, $m ) ? $m[0] : ''];

        foreach( $columns as $idx => $colContent )
        {
            // empty columns and their HTML anchors don't count
            if( ( $entries = Blocks::split( $colContent ) ) === [] ) {
                continue;
            }

            $anchored[] = $wrappers[$idx] ?? '';

            if( count( $entries ) === 1 && $this->columnImage( $entries[0]['type'], $html = Blocks::strip( $entries[0]['html'] ) ) )
            {
                // the images of several image columns would be lost in the text
                if( $image !== null ) {
                    return null;
                }

                $image = $html;
                $attrs = $entries[0]['attrs'];
                // Image after text = end position, image before text = start position
                $position = $textParts ? 'end' : 'start';
                $textBefore = count( $textParts );
                continue;
            }

            foreach( $entries as $entry )
            {
                if( !$this->columnText( $entry['type'], $html = Blocks::strip( $entry['html'] ) ) ) {
                    return null;
                }

                $textParts[] = $html;
            }
        }

        // text columns on both sides of the image would lose their order in the text of the image-text element
        if( $image === null || $textParts === [] || $this->anchorCount( ...$anchored, ...[$image], ...$textParts ) > 1
            || $textBefore > 0 && count( $textParts ) > $textBefore )
        {
            return null;
        }

        $result = $this->imageText( $fileId = $this->image( $image ), implode( "\n", $textParts ), $position );

        if( ( $result['elements'][0]['type'] ?? null ) !== 'image-text' )
        {
            // the image isn't imported a second time by the fallback, which would also repeat the warnings
            if( ( $key = $this->imageKey( $image ) ) !== null ) {
                $this->imported[$key] = $fileId;
            }

            return null;
        }

        // links to the HTML anchors of the columns block, its columns, the image and the text blocks point to the image-text element
        // containing them, the anchors of empty columns are only added afterwards so the counted anchor becomes the element ID
        foreach( [...$anchored, $image, ...$textParts, ...$wrappers] as $html ) {
            $result = $this->anchor( $html, $result );
        }

        return $this->imageLink( $result, $image, $attrs, false );
    }


    /**
     * Tests if the block of a column is an image without caption, optionally with a link.
     *
     * @param string|null $type Block type or NULL for HTML without block comments
     * @param string $html HTML of the block without the block comments
     */
    protected function columnImage( ?string $type, string $html ): bool
    {
        if( $type === 'image' ) {
            return preg_match( self::IMAGE_PATTERN, $html ) && !preg_match( '/<figcaption\b[^>]*>\s*\S.*?<\/figcaption>/is', $html );
        }

        return $type === null && preg_match( '/^\s*(?:' . Tags::LINK_TAG . '\s*)?' . Tags::IMAGE_TAG . '(?:\s*<\/a>)?\s*$/is', strip_tags( $html, '<img><a>' ) );
    }


    /**
     * Tests if the block of a column contains only text which can be the text of an image-text element.
     *
     * Blocks with shortcodes, URLs embedded by WordPress or images would lose them in the text, also text blocks
     * with HTML like "<sub>" which isn't available in Markdown.
     *
     * @param string|null $type Block type or NULL for HTML without block comments
     * @param string $html HTML of the block without the block comments
     */
    protected function columnText( ?string $type, string $html ): bool
    {
        if( $this->expands( $html ) || preg_match( self::IMAGE_PATTERN, $html )
            || $type !== null && !in_array( $type, ['paragraph', 'list', 'quote', 'pullquote', 'heading'], true ) )
        {
            return false;
        }

        // the figures of pullquotes are removed, headings become bold paragraphs and citations are marked in image-text elements, see imageText()
        $html = $this->result( preg_replace( '/<(\/?)h[1-6]\b[^>]*>/i', '<$1p>', $html ), $html );
        $html = $type !== null ? $this->result( preg_replace( '/<\/?(?:figure|div|figcaption)\b[^>]*>/i', '', $html ), $html ) : $html;

        return !$this->hasUnconvertibleHtml( $this->citations( $html ) );
    }


    /**
     * Parses a social links block into a list of links, the URLs are only in the attributes of the inner blocks.
     *
     * Links without label show the name of the service like in WordPress.
     *
     * @return ContentElements|null
     */
    protected function parseSocialLinksBlock( string $block ): ?array
    {
        preg_match_all( '/<!--\s*wp:social-link\s+(' . Blocks::ATTRS . ')\s*\/-->/is', $block, $matches );
        $items = [];

        foreach( $matches[1] as $json )
        {
            $attrs = (array) json_decode( $json, true );

            if( !is_string( $url = $attrs['url'] ?? null ) || ( $url = trim( $url ) ) === '' ) {
                continue;
            }

            // like render_block_core_social_link(), emails get "mailto:" and URLs without scheme "https://"
            if( filter_var( $url, FILTER_VALIDATE_EMAIL ) ) {
                $url = 'mailto:' . $url;
            } elseif( !parse_url( $url, PHP_URL_SCHEME ) && !str_starts_with( $url, '//' ) && !str_starts_with( $url, '#' ) ) {
                $url = 'https://' . $url;
            }

            $label = is_string( $attrs['label'] ?? null ) && trim( $attrs['label'] ) !== '' ? trim( $attrs['label'] )
                : self::SOCIAL_NAMES[is_string( $attrs['service'] ?? null ) ? $attrs['service'] : ''] ?? 'Share Icon';
            $items[] = '<li><a href="' . htmlspecialchars( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . '">'
                . htmlspecialchars( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . '</a></li>';
        }

        return $items ? $this->text( '<ul>' . implode( '', $items ) . '</ul>' ) : null;
    }


    /**
     * Parses a details block into a text with the bold summary and the elements of the hidden content.
     *
     * The <details> and <summary> tags aren't available in Pagible texts, so the content is always visible.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    protected function parseDetailsBlock( string $block ): ?array
    {
        if( !preg_match( '/^<details\b[^>]*>\s*<summary\b[^>]*>(.*?)<\/summary>(.*)<\/details>$/is', $block, $m ) ) {
            return null;
        }

        $summary = trim( strip_tags( $m[1], '<strong><b><em><i><a><code>' ) );
        $summary = $summary !== '' ? $this->text( $this->label( $summary ) ) : null;

        // the content of details blocks are inner blocks, the ones of classic content HTML
        $content = Blocks::has( $m[2] ) ? $this->gutenbergBlocks( $m[2] ) : $this->classicBlocks( $m[2] );

        return ( $merged = Elements::merge( $summary, ...$content ) )['elements'] ? $merged : null;
    }


    /**
     * Parses a playlist block into an audio element for each track with a source followed by the caption as text.
     *
     * The tracks are self-closing inner blocks which contain their data in the block attributes only.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function parsePlaylistBlock( string $block ): ?array
    {
        $results = [];

        foreach( Blocks::split( $block ) as $entry )
        {
            // WordPress skips tracks without source URL
            if( $entry['type'] !== 'playlist-track' || !is_string( $src = $entry['attrs']['src'] ?? null ) || trim( $src ) === '' ) {
                continue;
            }

            $name = implode( ' - ', array_filter( [$entry['attrs']['title'] ?? '', $entry['attrs']['artist'] ?? ''], fn( $v ) => is_string( $v ) && trim( $v ) !== '' ) );

            if( $fileId = ( $this->file )( trim( $src ), $name ) ) {
                $results[] = Elements::fileContent( 'audio', $fileId );
            }
        }

        if( !$results ) {
            return null;
        }

        $results[] = $this->figcaption( $block );

        return ( $merged = Elements::merge( ...$results ) )['elements'] ? $merged : null;
    }


    /**
     * Parses a video or embed block into a video element followed by the caption as text.
     *
     * Embeds of other services than YouTube and Vimeo become links to the embedded content.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function parseEmbedBlock( string $block ): ?array
    {
        $caption = $this->figcaption( $block );

        // the URL of embeds is the text content of the wrapper, the URL of videos the source of the video tag
        $result = $this->parseVideoBlock( $block ) ?? ( preg_match( '/https?:\/\/[^\s<>"]+/i', strip_tags( $block ), $url )
            ? $this->embed( $url[0] ) : $this->text( $block ) );

        return ( $merged = Elements::merge( $result, $caption ) )['elements'] ? $merged : null;
    }


    /**
     * Removes the caption of the figure from the block and returns it as text.
     *
     * @param string $block Block HTML, the figcaption is removed from it
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    private function figcaption( string &$block ): ?array
    {
        if( !preg_match( '/<figcaption[^>]*>(.*?)<\/figcaption>/is', $block, $m ) ) {
            return null;
        }

        $block = str_replace( $m[0], '', $block );
        return $this->text( '<p>' . trim( $m[1] ) . '</p>' );
    }


    /**
     * Returns the label as bold paragraph, used for the titles of panels and tabs.
     */
    private function label( string $html ): string
    {
        return '<p><strong>' . $html . '</strong></p>';
    }


    /**
     * Parses a gallery block into a slideshow element with multiple images.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    protected function parseGalleryBlock( string $block ): ?array
    {
        // the caption of the gallery becomes the title, the captions of the single images aren't available
        $caption = '';
        if( preg_match( '/<figcaption\b[^>]*\bclass=["\'][^"\']*\bblocks-gallery-caption\b[^>]*>(.*?)<\/figcaption>/is', $block, $m ) )
        {
            $caption = trim( $m[1] );
            $block = str_replace( $m[0], '', $block );
        }

        if( !preg_match_all( self::IMAGE_PATTERN, $block, $matches ) ) {
            return null;
        }

        $fileIds = array_values( array_filter( array_map( fn( $tag ) => $this->image( $tag ), $matches[0] ) ) );

        // galleries with one image are shown as image with the caption of the gallery
        if( count( $fileIds ) < 2 ) {
            return $fileIds ? $this->imageText( $fileIds[0], $caption ) : null;
        }

        return [
            'elements' => [Elements::create( 'slideshow', [
                'title' => trim( Tags::decode( strip_tags( $caption ) ) ),
                'files' => array_map( fn( $id ) => Elements::file( $id ), $fileIds ),
            ] )],
            'fileIds' => $fileIds,
        ];
    }


    /**
     * Parses a file block into a file element, the link text is used as name of the file.
     *
     * @param array<mixed> $attrs Attributes of the file block with the URL of the file in "href"
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    protected function parseFileBlock( string $block, array $attrs = [] ): ?array
    {
        $url = is_string( $attrs['href'] ?? null ) ? $attrs['href']
            : ( preg_match( '/<a\b[^>]*\bhref=["\']([^"\']+)["\']/i', $block, $m ) ? Tags::decode( $m[1] ) : '' );

        if( trim( $url ) === '' ) {
            return null;
        }

        // the first link shows the file name unless the block only has the download button
        $name = preg_match( '/<a\b([^>]*)>(.*?)<\/a>/is', $block, $m ) && !str_contains( $m[1], 'wp-block-file__button' )
            ? trim( Tags::decode( strip_tags( $m[2] ) ) ) : '';

        return ( $fileId = ( $this->file )( trim( $url ), $name ) ) ? Elements::fileContent( 'file', $fileId ) : null;
    }


    /**
     * Parses a text block containing an inline image into an image-text element.
     *
     * The text is converted to Markdown, texts without image are skipped.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}
     */
    #[\Override]
    protected function parseImageTextBlock( string $html ): array
    {
        if( !preg_match( '/(?:' . Tags::LINK_TAG . '\s*)?' . Tags::IMAGE_TAG . '(?:\s*<\/a>)?/i', $html, $imgMatch ) ) {
            return Elements::content();
        }

        return $this->imageText( $this->image( $imgMatch[0] ), $this->replaceFirst( $html, $imgMatch[0], '' ) );
    }


    /**
     * Parses a cover or media-text block into an image-text element or the video and the inner blocks.
     *
     * Covers can have a background image, video, color or gradient. The image of media-text blocks is on the
     * right side if the block has the "has-media-on-the-right" class. Inner blocks keep their block comments.
     * Blocks with several HTML anchors keep the image and the inner blocks as separate elements, see anchor().
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function parseMediaTextBlock( string $block ): ?array
    {
        $block = trim( $block );
        $inner = '';

        // the inner blocks are in the content container, the media of media-text blocks can follow it
        if( preg_match( '/<div\b[^>]*\bclass=["\'][^"\']*\bwp-block-(?:cover__inner-container|media-text__content)\b[^>]*>(.*)<\/div>\s*'
            . '(?:<figure\b[^<]*+(?:<(?!\/figure>)[^<]*+)*+<\/figure>\s*)?<\/div>$/is', $block, $m, PREG_OFFSET_CAPTURE ) )
        {
            $inner = trim( $m[1][0] );
            $block = substr_replace( $block, '', $m[1][1], strlen( $m[1][0] ) );
        }
        elseif( preg_match( '/<p\b[^>]*\bclass=["\'][^"\']*\bwp-block-cover(?:-image)?-text\b[^>]*>.*?<\/p>/is', $block, $m, PREG_OFFSET_CAPTURE ) )
        {
            // covers before WordPress 5.3 have no inner blocks but a paragraph with the text
            $inner = $m[0][0];
            $block = substr_replace( $block, '', $m[0][1], strlen( $m[0][0] ) );
        }

        $position = null;
        if( preg_match( '/\bwp-block-media-text\b/', $block ) ) {
            $position = preg_match( '/\bhas-media-on-the-right\b/', $block ) ? 'end' : 'start';
        }

        // covers before WordPress 5.7 have their image as CSS background of the cover and newer ones with a fixed or
        // repeated background of the image background element, also in the "background" shorthand, the URL is encoded
        // for the style attribute and quoted by encoded or plain quotes or not at all. Only the properties in the style
        // attributes of these tags are used, not of the content, other attributes, text or custom properties like "--background"
        $style = '';
        preg_match_all( '/<[a-z][a-z0-9-]*+' . Markdown::ATTRS . '>/i', $block, $tags );

        foreach( $tags[0] as $idx => $tag )
        {
            if( $idx === 0 || preg_match( '/\bwp-block-cover__image-background\b/', Tags::attribute( $tag, 'class' ) ) ) {
                $style .= ';' . Tags::attribute( $tag, 'style' );
            }
        }

        if( !preg_match( '/(?:' . Tags::LINK_TAG . '\s*)?' . Tags::IMAGE_TAG . '(?:\s*<\/a>)?/i', $block, $img ) && preg_match( self::BACKGROUND, $style, $bg ) )
        {
            $img = ['<img src="' . str_replace( '"', '&quot;', trim( $bg[1] ) ) . '">'];
        }

        if( !empty( $img ) )
        {
            // the HTML anchors of the block and its containers are added by the caller, see anchor()
            $entries = array_filter( Blocks::split( $inner ), fn( $entry ) => Blocks::strip( $entry['html'] ) !== '' );
            $parts = array_map( fn( $entry ) => Blocks::strip( $entry['html'] ), $entries );
            $text = array_filter( $entries, fn( $entry ) => !$this->columnText( $entry['type'], Blocks::strip( $entry['html'] ) ) ) === [];
            $fileId = $this->image( $img[0] );

            // the image-text element can carry the ID of one HTML anchor only and inner blocks like tables would be lost
            // in its text, otherwise the image and the inner blocks are separate elements
            if( $text && $this->anchorCount( $block, ...$parts ) <= 1 )
            {
                $result = $this->imageText( $fileId, Blocks::strip( $inner ), $position );

                // links to the HTML anchor of an inner block point to the element containing its text
                foreach( $parts as $part ) {
                    $result = $this->anchor( $part, $result, $this->textIndex( $result ) ) ?? $result;
                }

                return $result;
            }

            $media = $fileId ? Elements::fileContent( 'image', $fileId ) : null;
            $content = Blocks::has( $inner ) ? $this->gutenbergBlocks( $inner ) : $this->classicBlocks( $inner );

            return ( $merged = Elements::merge( ...( $position === 'end' ? [...$content, $media] : [$media, ...$content] ) ) )['elements'] ? $merged : null;
        }

        $content = Blocks::has( $inner ) ? $this->gutenbergBlocks( $inner ) : $this->classicBlocks( $inner );
        return ( $merged = Elements::merge( $this->parseVideoBlock( $block ), ...$content ) )['elements'] ? $merged : null;
    }


    /**
     * Adds the custom link of an image block, which isn't available for images, as text.
     *
     * Links to the image file or the attachment page are skipped, the caption of an image-text element
     * becomes the link if it's a single line, otherwise the link is added after the text.
     *
     * @param array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null $result Content of the image block
     * @param array<mixed> $attrs Attributes of the image block with the "linkDestination"
     * @param bool $caption TRUE if the text of the image-text element is the caption, FALSE if it's other text
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null Content with the link
     */
    protected function imageLink( ?array $result, string $html, array $attrs, bool $caption = true ): ?array
    {
        if( !$result || ( $attrs['linkDestination'] ?? '' ) !== 'custom'
            || !preg_match( '/(<a\b' . Markdown::ATTRS . '>)\s*(<img\b' . Markdown::ATTRS . '>)/i', $html, $m )
            || ( $href = trim( Tags::decodedAttribute( $m[1], 'href' ) ) ) === ''
        ) {
            return $result;
        }

        // the attributes may contain quotes and ">" within their values and "href" isn't matched in other attributes
        // line breaks of the alternative text would split the link into one link per paragraph
        $label = ( $alt = Tags::collapse( Tags::decodedAttribute( $m[2], 'alt' ) ) ) !== '' ? $alt : $href;
        $link = $this->text( '<p><a href="' . Tags::encode( $href ) . '">' . Tags::encode( $label ) . '</a></p>' )['elements'][0] ?? null;

        if( ( $link['type'] ?? null ) !== 'text' || !is_string( $markdown = $link['data']['text'] ?? null ) ) {
            return $result;
        }

        // images which can't be imported keep their link with the alternative text, see unimported()
        foreach( $result['elements'] as $element )
        {
            if( is_string( $text = $element['data']['text'] ?? null ) && str_contains( $text, $markdown ) ) {
                return $result;
            }
        }

        $first = $result['elements'][0] ?? [];
        $text = $first['data']['text'] ?? null;

        if( ( $first['type'] ?? null ) !== 'image-text' || !is_string( $text ) ) {
            $result['elements'][] = $link;
            return $result;
        }

        // the URL follows the link text, whose brackets are escaped like in an alternative text of "b](/x", and the
        // whitespace and parentheses of the URL are encoded. Unbalanced brackets of the caption like in "Size ] large"
        // would end the link text, so they are escaped outside of code spans
        if( $caption && !str_contains( $text, "\n" ) && !str_contains( $text, '](' ) && preg_match( '/^\[(?:\\\\.|[^\\\\\]])*+\]\(([^\s()]*+)\)$/', $markdown, $url ) )
        {
            $text = $this->result( preg_replace_callback( '/(?<![\\\\`])(`++)[\s\S]*?(?<!`)\1(?!`)|(?<!\\\\)((?:\\\\\\\\)*+)([\[\]])/', function( $m ) {
                return isset( $m[3] ) ? $m[2] . '\\' . $m[3] : $m[0];
            }, $text ), $text );

            $result['elements'][0]['data']['text'] = '[' . $text . '](' . $url[1] . ')';
            return $result;
        }

        $result['elements'][0]['data']['text'] = $text . "\n\n" . $markdown;

        return $result;
    }


    /**
     * Returns the link destination of a classic image like the "linkDestination" attribute of image blocks.
     *
     * The classic editor links images to the image file ("media"), the attachment page ("attachment") or to
     * any other URL ("custom"), only custom links are kept by imageLink().
     *
     * @param string $html Image with optional link around it like "<a href="/shop"><img src="a.jpg"></a>"
     * @return string "none", "media", "attachment" or "custom"
     */
    protected function linkDestination( string $html ): string
    {
        if( !preg_match( '/^\s*<a\b[^>]*>/i', $html, $tag ) ) {
            return 'none';
        }

        $href = Tags::decodedAttribute( $tag[0], 'href' );

        if( preg_match( '/\srel=["\'][^"\']*\b(?:attachment|wp-att-\d+)\b/i', $tag[0] ) || preg_match( '/[?&]attachment_id=\d/i', $href ) ) {
            return 'attachment';
        }

        return preg_match( '/\.(?:avif|bmp|gif|jpe?g|png|svg|tiff?|webp)$/i', (string) parse_url( $href, PHP_URL_PATH ) ) ? 'media' : 'custom';
    }


    /**
     * Tests if WordPress expands shortcodes or embeds URLs in the HTML block.
     */
    protected function expands( string $block ): bool
    {
        return preg_match( Shortcode::pattern(), $block ) || preg_match( self::AUTOEMBED, $block );
    }


    /**
     * Parses a tip/note/caution div into a styled text element.
     *
     * @return ContentElements|null
     */
    protected function parseNoticeBlock( string $block ): ?array
    {
        if( !preg_match( '/^<div class="(tip|note|caution)">(.*?)<\/div>$/is', $block, $m ) ) {
            return null;
        }

        $label = '<strong>' . ( $m[1] === 'caution' ? 'Warning' : ucfirst( $m[1] ) ) . ':</strong>';
        $html = trim( $m[2] );

        // texts without paragraphs are split into paragraphs at blank lines like by wpautop()
        if( !preg_match( '/<(?:' . self::AUTOP_BLOCKS . ')\b/i', $html ) ) {
            $html = implode( '', array_map( fn( $part ) => '<p>' . $this->autop( $part ) . '</p>', preg_split( '/\n\s*\n/', $html ) ?: [] ) );
        }

        // the label starts the first paragraph, the paragraphs, links and lists of the notice are kept
        $text = preg_match( '/^<p\b[^>]*>/i', $html ) ? $this->result( preg_replace( '/^<p\b[^>]*>/i', '$0' . $label . ' ', $html, 1 ), $html ) : '<p>' . $label . '</p>' . $html;

        return $this->text( $text );
    }


    /**
     * Parses an HTML table into a table element.
     *
     * @return ContentElements|null
     */
    protected function parseTableBlock( string $block ): ?array
    {
        if( !preg_match( '/<table[^>]*>(.*?)<\/table>/is', $block, $m ) ) {
            return null;
        }

        $rows = [];
        $header = '';
        $plain = fn( string $html ) => trim( Tags::decode( strip_tags( $this->result( preg_replace( '/<br\s*\/?>/i', ' ', $html ), $html ) ) ) );
        // table cells are inline Markdown, so line breaks, hard breaks ("\" at the end of the line) and paragraphs become
        // spaces, escaped backslashes ("\\") before line breaks are text and kept
        $cell = fn( string $html ) => trim( $this->result( preg_replace( '/[ \t]*(?<!\\\\)((?:\\\\\\\\)*)\\\\?\n\s*/', '$1 ', $md = Markdown::fromHtml( $this->result( preg_replace( '/<br\s*\/?>/i', ' ', $html ), $html ) ) ), $md ) );
        // cells spanning several columns or rows are followed by empty cells, so the columns of the rows match
        $section = function( string $html ) use ( $cell ): array {
            preg_match_all( '/<tr[^>]*>(.*?)<\/tr>/is', $html, $trs );
            $spans = []; // remaining rows of the cells spanning several rows by column
            $rows = [];

            foreach( $trs[1] as $tr )
            {
                preg_match_all( '/<t[hd]\b([^>]*)>(.*?)<\/t[hd]>/is', $tr, $cells, PREG_SET_ORDER );
                $result = [];
                $col = 0;

                $spanned = function( ?int $end = null ) use ( &$spans, &$result, &$col ): void {
                    while( ( $spans[$col] ?? 0 ) > 0 || ( $end !== null && $col < $end ) )
                    {
                        if( ( $spans[$col] ?? 0 ) > 0 ) {
                            $spans[$col]--;
                        }
                        $result[] = '';
                        $col++;
                    }
                };

                foreach( $cells as $c )
                {
                    $spanned();
                    $result[] = $cell( $c[2] );
                    $colspan = preg_match( '/\scolspan=["\']?(\d+)/i', $c[1], $s ) ? min( max( (int) $s[1], 1 ), 100 ) : 1;
                    // "rowspan=0" spans the remaining rows of the section
                    $rowspan = preg_match( '/\srowspan=["\']?(\d+)/i', $c[1], $s ) ? min( (int) $s[1] ?: 100, 100 ) : 1;
                    array_push( $result, ...array_fill( 0, $colspan - 1, '' ) );

                    for( $i = 0; $i < $colspan; $i++, $col++ ) {
                        $spans[$col] = $rowspan - 1;
                    }
                }

                // cells spanning from the rows above after the last cell of the row
                $spanned( ( $last = array_keys( array_filter( $spans ) ) ) ? max( $last ) + 1 : null );

                if( $result ) {
                    $rows[] = $result;
                }
            }

            return $rows;
        };

        if( preg_match( '/<thead[^>]*>(.*?)<\/thead>/is', $m[1], $thead ) ) {
            $header = 'row';
            array_push( $rows, ...$section( $thead[1] ) );
        }

        // the rows of the table footer are added after the body rows like they are shown
        $foot = preg_match( '/<tfoot[^>]*>(.*?)<\/tfoot>/is', $m[1], $tfoot ) ? $tfoot[1] : '';
        $body = preg_match( '/<tbody[^>]*>(.*?)<\/tbody>/is', $m[1], $tbody ) ? $tbody[1]
            : $this->result( preg_replace( '/<thead[^>]*>.*?<\/thead>|<tfoot[^>]*>.*?<\/tfoot>/is', '', $m[1] ), $m[1] );

        array_push( $rows, ...$section( $body ), ...$section( $foot ) );

        if( empty( $rows ) ) {
            return null;
        }

        // tables of the Gutenberg editor have a figcaption next to the table instead of a caption
        $title = '';
        if( preg_match( '/<caption[^>]*>(.*?)<\/caption>/is', $m[1], $cap ) || preg_match( '/<figcaption[^>]*>(.*?)<\/figcaption>/is', $block, $cap ) ) {
            $title = $plain( $cap[1] );
        }

        return Elements::content( Elements::create( 'table', [
            'title' => $title,
            'header' => $header,
            'table' => $rows,
        ] ) );
    }


    /**
     * Parses a video block into a video element or an HTML element with the player of YouTube and Vimeo videos.
     *
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    protected function parseVideoBlock( string $block ): ?array
    {
        $url = null;

        // Try <video> tag and its <source> tags, then iframe/embed src attribute
        if( ( $source = $this->mediaSource( $block, 'video' ) ) !== '' ) {
            $url = $source;
        } elseif( preg_match( '/<iframe\b[^>]*>/i', $block, $m ) ) {
            // iframes of other pages are kept like the ones of Custom HTML blocks
            return $this->iframe( $m[0] );
        }

        // Try plain-text URL (YouTube/Vimeo embeds have URL as text content), also mobile, short, live and player URLs
        if( !$url && preg_match_all( '/https?:\/\/[^\s<>"\']+/i', $block, $m ) ) {
            $url = current( array_filter( $m[0], Embeds::isVideo( ... ) ) ) ?: null;
        }

        // YouTube and Vimeo videos can't be shown by video elements, unknown ones become links
        if( $url && Embeds::isVideo( $this->iframeSource( Tags::decode( $url ) ) ) ) {
            return $this->player( $url );
        }

        // the HTML entities like "&amp;" in the URL are decoded like by the browser
        if( $url && ( $fileId = ( $this->file )( Tags::decode( $url ), '' ) ) ) {
            return Elements::fileContent( 'video', $fileId );
        }

        // videos of <video> tags which can't be imported like relative URLs become links like in mediaShortcode()
        return $source !== '' ? $this->link( $source ) : null;
    }


    /**
     * Returns an HTML element with the player iframe for YouTube and Vimeo videos.
     *
     * Their videos can't be shown by video elements, so they are embedded like WordPress does.
     *
     * @param string $url URL of the video page or player, may contain HTML entities
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null Content or NULL for other URLs
     */
    protected function player( string $url ): ?array
    {
        $url = $this->iframeSource( Tags::decode( $url ) );

        // pages of the videos can't be shown in iframes, only their players
        if( !Embeds::isVideo( $url ) || !( $src = preg_match( '#\.com/(?:embed|video)/#i', $url ) ? $url : Embeds::player( $url ) ) ) {
            return null;
        }

        return Embeds::iframeContent( $src );
    }


    /**
     * Splits classic content into logical blocks at heading, pre/notice div, details, image and paragraph boundaries.
     *
     * @return string[]
     */
    #[\Override]
    protected function splitIntoBlocks( string $html ): array
    {
        $pattern = '/(<h[1-6][^>]*>.*?<\/h[1-6]>|<pre[^>]*>.*?<\/pre>|<details\b[^>]*>.*?<\/details>|<div\s+class="(?:tip|note|caution)"[^>]*>.*?<\/div>)/is';
        $parts = preg_split( $pattern, $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
        $parts = $parts === false ? [$html] : $parts;

        $blocks = [];

        foreach( $parts as $part )
        {
            $part = trim( $part );
            if( $part === '' ) {
                continue;
            }

            if( preg_match( '/^<(h[1-6]|pre|details\b|div\s+class="(?:tip|note|caution)")/i', $part ) ) {
                $blocks[] = $part;
                continue;
            }

            // lists, quotes and tables aren't split by blank lines or images in between like by wpautop()
            $containers = [];
            $replaced = preg_replace_callback( '#<(ul|ol|dl|blockquote|table)\b[^>]*>(?:[^<]++|<(?!/?\1\b)|(?R))*+</\1>#is', function( $m ) use ( &$containers ) {
                $containers[] = $this->container( $m[0], $m[1] );
                return "\x00" . ( count( $containers ) - 1 ) . "\x00";
            }, $part );

            // the part is split without protecting the containers if they aren't found, otherwise the images after
            // the first one would be lost in one block
            $part = $this->result( $replaced, $part );

            // the part is one block if splitting failed instead of losing its content
            $subParts = preg_split( '/(\n\s*\n|(?:' . Tags::LINK_TAG . '\s*' . Tags::IMAGE_TAG . '\s*<\/a>)|' . Tags::IMAGE_TAG . ')/is', $part, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
            $subParts = $subParts === false ? [$part] : $subParts;

            foreach( $subParts as $sub ) {
                $sub = trim( $this->result( preg_replace_callback( '/\x00(\d+)\x00/', fn( $m ) => $containers[(int) $m[1]] ?? '', $sub ), $sub ) );
                if( $sub !== '' ) {
                    $blocks[] = $sub;
                }
            }
        }

        return $blocks;
    }


    /**
     * Removes the blank lines from a list, quote or table, the texts in quotes separated by blank lines become paragraphs.
     *
     * @param string $html HTML of the list, quote or table including the outer tag
     * @param string $tag Name of the outer tag
     */
    protected function container( string $html, string $tag ): string
    {
        if( strtolower( $tag ) !== 'blockquote' || !preg_match( '/^(<blockquote\b[^>]*>)(.*)(<\/blockquote>)$/is', $html, $m ) ) {
            return $this->result( preg_replace( '/\n\s*\n/', "\n", $html ), $html );
        }

        $paras = array_filter( array_map( 'trim', preg_split( '/\n\s*\n/', $m[2] ) ?: [] ), fn( $para ) => $para !== '' );
        $paras = array_map( fn( $para ) => preg_match( '/^<(?:p|ul|ol|dl|h[1-6]|pre|div|blockquote|table|figure|cite)\b/i', $para ) ? $para : '<p>' . $para . '</p>', $paras );

        return $m[1] . implode( "\n", $paras ) . $m[3];
    }


    /**
     * Converts a shortcode of WordPress core into content.
     *
     * @param string $tag Name of the shortcode, one of Shortcode::TAGS
     * @param array<string, string> $attrs Attributes of the shortcode
     * @param string $content Content of enclosing shortcodes like the image and caption of "[caption]"
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function shortcode( string $tag, array $attrs, string $content ): ?array
    {
        return match( $tag ) {
            'caption', 'wp_caption' => $this->captionShortcode( $attrs, $content ),
            'gallery' => $this->galleryShortcode( $attrs ),
            'embed' => $this->embedShortcode( $attrs, $content ),
            'video', 'audio' => $this->mediaShortcode( $tag, $attrs ),
            'playlist' => $this->playlistShortcode(),
            'code', 'sourcecode' => $this->codeShortcode( $attrs, $content ),
            default => null,
        };
    }


    /**
     * Converts a code shortcode of WordPress.com and SyntaxHighlighter like "[code language="php"]" into a code element.
     *
     * The code is kept as it is without the line breaks of wpautop(), only the HTML entities of the visual editor are decoded.
     *
     * @param array<string, string> $attrs Attributes of the shortcode with the language in "language" or "lang"
     * @param string $content Code of the enclosing shortcode
     * @return ContentElements|null
     */
    protected function codeShortcode( array $attrs, string $content ): ?array
    {
        $code = html_entity_decode( str_replace( "\r\n", "\n", $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $code = rtrim( $this->result( preg_replace( '/^(?:[ \t]*\n)+/', '', $code ), $code ) );

        if( trim( $code ) === '' ) {
            return null;
        }

        return Elements::content( Elements::create( 'code', [
            'language' => $this->codeLanguage( $attrs['language'] ?? $attrs['lang'] ?? '' ),
            'text' => $code,
        ] ) );
    }


    /**
     * Converts a caption shortcode into an image or image-text element like img_caption_shortcode() of WordPress.
     *
     * The caption is the "caption" attribute or the text after the image in the content.
     *
     * @param array<string, string> $attrs Attributes of the shortcode, "align" is the position of the image
     * @param string $content Image with optional link and caption text
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function captionShortcode( array $attrs, string $content ): ?array
    {
        $caption = $attrs['caption'] ?? null;

        if( $caption === null && preg_match( '#((?:' . Tags::LINK_TAG . '\s*)?' . Tags::IMAGE_TAG . '(?:\s*</a>)?)(.*)#is', $content, $m ) ) {
            [$content, $caption] = [$m[1], trim( $m[2] )];
        }

        $position = match( $attrs['align'] ?? '' ) {
            'alignleft' => 'start',
            'alignright' => 'end',
            default => null,
        };

        $result = $this->imageText( preg_match( self::IMAGE_PATTERN, $content ) ? $this->image( $content ) : null, (string) $caption, $position );
        return $result['elements'] ? $result : null;
    }


    /**
     * Converts the URL of embedded content into a video player, a video or audio element or a link.
     *
     * Like the embed handlers of WordPress, YouTube and Vimeo videos are shown by their players and URLs ending with
     * the extensions of audio and video files are played like by wp_embed_handler_audio() and wp_embed_handler_video().
     *
     * @param string $url URL of the embedded content
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function embed( string $url ): ?array
    {
        if( $result = $this->parseVideoBlock( $url ) ) {
            return $result;
        }

        $src = Tags::decode( $url );

        foreach( Shortcode::EXTENSIONS as $tag => $exts )
        {
            // the attributes of shortcodes are HTML encoded and decoded by mediaShortcode()
            if( preg_match( '#^https?://.+?\.(?:' . implode( '|', $exts ) . ')$#i', $src ) ) {
                return $this->mediaShortcode( $tag, ['src' => $url] );
            }
        }

        return $this->link( $url );
    }


    /**
     * Converts an embed shortcode into a video player, a video or audio element or a link, see embed().
     *
     * @param array<string, string> $attrs Attributes of the shortcode, "src" contains the URL if there's no content like in WP_Embed::shortcode()
     * @param string $content URL of the embedded content
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function embedShortcode( array $attrs, string $content ): ?array
    {
        $url = trim( strip_tags( $content ) ) ?: trim( $attrs['src'] ?? '' );
        return $url !== '' ? $this->embed( $url ) : null;
    }


    /**
     * Converts a gallery shortcode with attachment IDs into a slideshow element or an image element for one image.
     *
     * Galleries without IDs show the images attached to the post, their IDs are added by Shortcode::galleries() before.
     *
     * @param array<string, string> $attrs Attributes of the shortcode, "ids" or "include" contain the attachment IDs
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function galleryShortcode( array $attrs ): ?array
    {
        if( !( $ids = Shortcode::ids( $attrs ) ) )
        {
            $this->warn( '  Gallery shortcode without images skipped' );
            return null;
        }

        // the images are imported by their attachment IDs, see Media::image()
        $html = implode( '', array_map( fn( $id ) => '<img class="wp-image-' . $id . '" alt="" />', $ids ) );
        return $this->parseGalleryBlock( $html ) ?? $this->parseStandaloneImageBlock( $html );
    }


    /**
     * Skips playlist shortcodes whose files aren't found, the others are replaced by Shortcode::playlists() before.
     */
    protected function playlistShortcode(): null
    {
        $this->warn( '  Playlist shortcode without files skipped' );

        return null;
    }


    /**
     * Returns a text element with a link to the URL.
     *
     * @return ContentElements|null
     */
    protected function link( string $url ): ?array
    {
        $url = htmlspecialchars( Tags::decode( $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return $this->text( '<p><a href="' . $url . '">' . $url . '</a></p>' );
    }


    /**
     * Converts a video or audio shortcode into a video or audio element like wp_video_shortcode() and wp_audio_shortcode().
     *
     * Files which WordPress doesn't play become links like in WordPress, see Shortcode::playable().
     *
     * @param string $tag "video" or "audio"
     * @param array<string, string> $attrs Attributes of the shortcode, see Shortcode::source()
     * @return array{elements: array<int, array<string, mixed>>, fileIds?: array<int, string>}|null
     */
    protected function mediaShortcode( string $tag, array $attrs ): ?array
    {
        // shortcodes without URL show the first file attached to the post, which is added by Shortcode::playlists() before
        if( ( $url = Shortcode::source( $tag, $attrs ) ) === '' )
        {
            $this->warn( '  ' . ucfirst( $tag ) . ' shortcode without file skipped' );
            return null;
        }

        // WordPress shows a link instead of a player for files of other types
        if( !Shortcode::playable( $tag, $attrs, $url ) ) {
            return $this->link( $url );
        }

        // the video shortcode plays YouTube and Vimeo videos by their players
        if( $tag === 'video' && Embeds::isVideo( $this->iframeSource( Tags::decode( $url ) ) ) ) {
            return $this->player( $url ) ?? $this->link( $url );
        }

        return ( $fileId = ( $this->file )( Tags::decode( $url ), '' ) ) ? Elements::fileContent( $tag, $fileId ) : $this->link( $url );
    }
}
