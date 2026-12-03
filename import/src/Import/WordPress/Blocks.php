<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;


/**
 * Splits the post contents into their blocks, replaces the reusable blocks and applies the block bindings and the
 * overrides of synced patterns.
 *
 * @phpstan-type SplitState array{html: string, tokens: array<int, array{type: string, attrs: string, closing: bool, self: bool, start: int, end: int}>,
 *  pairs: array<int, int>, starts: array<int, int>, tabs: array<int, array{labels: array<int, string>, index: int, parent: int|null}>,
 *  blocks: array<int, array{type: string|null, attrs: array<mixed>, html: string}>}
 */
class Blocks
{
    /** @var string JSON attributes of a block comment, which may contain nested objects but not the end of the comment */
    public const ATTRS = '\{(?:[^}-]++|\}(?!\s*\/?-->)|-(?!->))*+\}';

    /** @var string Block names with optional namespace like parse_blocks() of WordPress, "core/" is removed by normalize() */
    public const NAME = '[a-z][a-z0-9_\-]*(?:\/[a-z][a-z0-9_\-]*)?';

    /** @var int Maximum depth of reusable blocks used inside of other reusable blocks */
    protected const REUSABLE_DEPTH = 10;

    /** @var int Maximum size of the reusable blocks inserted into one post, blocks used several times by other blocks would grow exponentially otherwise */
    protected const REUSABLE_SIZE = 4 * 1024 * 1024;

    /** @var string Blocks whose attributes can be bound to custom fields or overridden in synced patterns, except list items */
    protected const BOUND_BLOCKS = '/(<!--\s*wp:(paragraph|heading|button|image)\s+(' . self::ATTRS . ')\s*-->)(.*?)(<!--\s*\/wp:\2\s*-->)/s';

    /** @var string List items with attributes followed by their own text up to a nested list or the end of the item */
    protected const BOUND_ITEMS = '/(<!--\s*wp:list-item\s+(' . self::ATTRS . ')\s*-->\s*<li\b[^>]*>)[^<]*+(?:<(?!!--\s*\/?wp:|\/li>|[uo]l\b)[^<]*+)*+/s';

    /** @var string Attributes of all blocks which can be bound to custom fields */
    protected const BOUND_ATTRS = '/<!--\s*wp:(?:paragraph|heading|button|image|list-item)\s+(' . self::ATTRS . ')\s*-->/s';

    /** @var array<string, list<string>> Attributes of the blocks supported by block bindings like in WordPress */
    protected const BINDABLE = [
        'paragraph' => ['content'],
        'heading' => ['content'],
        'list-item' => ['content'],
        'image' => ['id', 'url', 'title', 'alt', 'caption'],
        'button' => ['url', 'text', 'linkTarget', 'rel'],
    ];


    /**
     * Tests if the content contains blocks of the block editor (Gutenberg) instead of classic editor content.
     */
    public static function has( string $content ): bool
    {
        return preg_match( '/<!--\s*wp:/', $content ) === 1;
    }


    /**
     * Removes the "core/" namespace from the block names like "<!-- wp:core/paragraph -->", which are the same blocks for WordPress.
     */
    public static function normalize( string $content ): string
    {
        return str_contains( $content, 'wp:core/' ) ? preg_replace( '/<!--(\s*\/?)wp:core\//', '<!--$1wp:', $content ) ?? $content : $content;
    }


    /**
     * Replaces the reusable blocks (synced patterns) in the post contents by their content.
     *
     * Reusable blocks are stored as posts of the "wp_block" type and referenced by "<!-- wp:block {"ref":123} /-->",
     * they can contain other reusable blocks. References to missing, unpublished and password protected blocks, which
     * WordPress doesn't show, are kept, so the converter can report them. Like WordPress, reusable blocks used inside
     * of themselves directly or by other reusable blocks are removed there. If the inserted reusable blocks exceed
     * REUSABLE_SIZE for a post, the remaining references are kept with the "cmsTooLarge" attribute for the converter.
     * The texts, links and images overridden for the post in the "content" attribute of the reference are applied.
     *
     * @param array<int|string, string> $contents Post contents by post ID without "core/" in the block names, see normalize()
     * @param \Closure(array<int, int>): array<int|string, mixed> $fetch Returns the contents of the published blocks by ID, see Reader::blocks()
     * @return array<int|string, string> Post contents with the reusable blocks replaced by post ID
     */
    public static function reusable( array $contents, \Closure $fetch ): array
    {
        $pattern = '/<!--\s*wp:block\s+(' . self::ATTRS . ')\s*\/-->/s';
        $pending = $contents;
        $blocks = [];

        // the blocks are fetched level by level, so all blocks of the same level are fetched at once
        for( $depth = 0; $depth < static::REUSABLE_DEPTH && $pending !== []; $depth++ )
        {
            $refs = [];

            foreach( $pending as $content )
            {
                if( preg_match( '/wp:block\b/', $content ) && preg_match_all( $pattern, $content, $matches ) )
                {
                    foreach( $matches[1] as $json ) {
                        $refs[] = static::ref( $json );
                    }
                }
            }

            $pending = [];

            if( ( $refs = array_diff( array_filter( array_unique( $refs ) ), array_keys( $blocks ) ) ) !== [] )
            {
                // the blocks are stored like the posts, so they can contain "core/" in the block names too
                $fetched = array_map( fn( $block ) => is_string( $block ) ? static::normalize( $block ) : null, $fetch( array_values( $refs ) ) );
                $pending = array_filter( $fetched, 'is_string' );
                $blocks += $fetched + array_fill_keys( $refs, null );
            }
        }

        // like WordPress, blocks used inside of themselves are removed instead of being replaced again and again
        // the size of the inserted blocks is limited because blocks used several times by other blocks grow exponentially
        $size = 0;
        $expand = function( string $content, array $chain ) use ( &$expand, &$size, $pattern, $blocks ): string {
            return preg_replace_callback( $pattern, function( $m ) use ( &$expand, &$size, $blocks, $chain ) {
                $ref = static::ref( $m[1] );

                if( isset( $chain[$ref] ) ) {
                    return '';
                }

                $block = $blocks[$ref] ?? null;

                if( !is_string( $block ) || count( $chain ) >= static::REUSABLE_DEPTH ) {
                    return $m[0];
                }

                // the size is checked before the overrides are applied, so blocks aren't processed again and again after the limit is reached
                if( ( $size += $length = strlen( $block ) ) > static::REUSABLE_SIZE ) {
                    return '<!-- wp:block ' . json_encode( ['ref' => $ref, 'cmsTooLarge' => true] ) . ' /-->';
                }

                $block = static::overrides( $block, $m[1] );

                // the overrides can make the block larger but smaller blocks still count with their original size
                if( ( $size += max( 0, strlen( $block ) - $length ) ) > static::REUSABLE_SIZE ) {
                    return '<!-- wp:block ' . json_encode( ['ref' => $ref, 'cmsTooLarge' => true] ) . ' /-->';
                }

                return $expand( $block, $chain + [$ref => true] );
            }, $content ) ?? $content;
        };

        foreach( $contents as $postId => $content )
        {
            if( preg_match( '/wp:block\b/', $content ) )
            {
                $size = 0;
                $contents[$postId] = $expand( $content, [] );
            }
        }

        return $contents;
    }


    /**
     * Replaces the texts, links and images bound to custom fields by the values of the fields like WordPress 6.5+.
     *
     * Paragraph, heading, list item, button and image blocks including the image caption can be bound to custom fields of the post by "core/post-meta" block
     * bindings like "<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"price"}}}}} -->".
     * Like WordPress, protected fields starting with "_" aren't used. WordPress also requires the fields to be registered for
     * the REST API, which isn't stored in the database, so the saved content is only replaced by fields that exist for the post,
     * empty values replace it too like in WordPress. Missing fields and serialized arrays or objects keep the saved content.
     *
     * @param array<int|string, string> $contents Post contents by post ID without "core/" in the block names, see normalize()
     * @param \Closure(array<int, int|string>, array<int, string>): array<int|string, array<string, mixed>> $fetch Returns the first
     *  values of the custom fields by name by post ID for the post IDs and field names, see Reader::fields()
     * @return array<int|string, string> Post contents with the bound values by post ID
     */
    public static function bindings( array $contents, \Closure $fetch ): array
    {
        $keys = [];

        foreach( $contents as $postId => $content )
        {
            if( str_contains( $content, 'core/post-meta' ) && preg_match_all( static::BOUND_ATTRS, $content, $matches ) )
            {
                foreach( $matches[1] as $json ) {
                    array_push( $keys, ...array_values( static::metaBindings( $json ) ) );
                }
            }
        }

        if( ( $keys = array_values( array_unique( $keys ) ) ) === [] ) {
            return $contents;
        }

        $postIds = array_keys( array_filter( $contents, fn( $content ) => str_contains( $content, 'core/post-meta' ) ) );

        // like get_post_meta() with $single = true, the first value is used
        $meta = $fetch( $postIds, $keys );

        foreach( $postIds as $postId )
        {
            $contents[$postId] = static::bound( $contents[$postId], function( string $type, string $json ) use ( $meta, $postId ) {
                $values = [];

                foreach( static::metaBindings( $json ) as $attr => $key )
                {
                    // existing values are used even if they are empty, serialized arrays and objects aren't shown
                    if( is_string( $value = $meta[(string) $postId][$key] ?? null ) && !preg_match( '/^(?:a|O|C):\d+:/', $value ) ) {
                        $values[$attr] = $value;
                    }
                }

                return $values;
            } );
        }

        return $contents;
    }


    /**
     * Returns TRUE if the HTML consists of tags without text or media only, e.g. the wrapping tags of a group.
     */
    protected static function wrapper( string $html ): bool
    {
        return trim( strip_tags( $html ) ) === '' && !preg_match( '/<(?:img|video|audio|iframe|embed|object|hr|br)\b/i', $html );
    }


    /**
     * Splits Gutenberg content into blocks with their wp type hints.
     *
     * Parses `<!-- wp:type -->...<!-- /wp:type -->` and self-closing `<!-- wp:type /-->` comments.
     * Nested blocks are flattened — only top-level block types are used as hints, the blocks
     * inside of groups are top-level blocks too.
     *
     * All block comments are found at once and the opening comments are paired with the closing comments of
     * the same type before, so nested and unclosed blocks don't scan the rest of the content again and again.
     * Opening comments without closing comment are skipped, closing comments without opening one are text.
     *
     * @return array<int, array{type: string|null, attrs: array<mixed>, html: string}>
     */
    public static function split( string $html ): array
    {
        $pattern = '/<!--\s*(\/)?wp:(' . self::NAME . ')(\s+' . self::ATTRS . ')?\s*(\/)?-->/is';
        $state = ['html' => $html, 'tokens' => [], 'pairs' => [], 'starts' => [], 'tabs' => [], 'blocks' => []];
        $open = [];

        preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL );

        foreach( $matches as $idx => $m )
        {
            $type = (string) $m[2][0];
            $state['tokens'][$idx] = $token = [
                'type' => $type,
                'attrs' => (string) $m[3][0],
                'closing' => $m[1][0] !== null,
                'self' => $m[4][0] !== null,
                'start' => (int) $m[0][1],
                'end' => (int) $m[0][1] + strlen( (string) $m[0][0] ),
            ];

            // like the type names, the closing comments are matched case insensitive, self-closing ones are skipped
            if( $token['self'] ) {
                continue;
            }

            $key = strtolower( $type );

            if( !$token['closing'] ) {
                $open[$key][] = $idx;
            } elseif( !empty( $open[$key] ) ) {
                $state['pairs'][(int) array_pop( $open[$key] )] = $idx;
            }
        }

        // start of all block comments for wraps(), also the ones which are no valid blocks
        if( preg_match_all( '/<!--\s*wp:/', $html, $matches, PREG_OFFSET_CAPTURE ) ) {
            $state['starts'] = array_map( fn( $match ) => (int) $match[1], $matches[0] );
        }

        static::parse( $state, 0, count( $state['tokens'] ), 0, strlen( $html ), false, null );

        return $state['blocks'];
    }


    /**
     * Adds the blocks between the block comments of the range to the split blocks.
     *
     * @param SplitState $state Content, block comments and split blocks, see split()
     * @param int $from Index of the first block comment within the range
     * @param int $to Index after the last block comment within the range
     * @param int $start Start position of the range in the content
     * @param int $end End position of the range in the content
     * @param bool $unwrap TRUE if the range is the content of a group, tab panel or other wrapping block
     * @param int|null $tab Index of the innermost tabs block whose content contains the range or NULL if there's none
     */
    protected static function parse( array &$state, int $from, int $to, int $start, int $end, bool $unwrap, ?int $tab ): void
    {
        $offset = $start;

        for( $idx = $from; $idx < $to; $idx++ )
        {
            $token = $state['tokens'][$idx];

            // closing comments without opening one are part of the text
            if( $token['closing'] ) {
                continue;
            }

            // Content before this block comment (untyped)
            static::add( $state, null, [], $offset, $token['start'], $unwrap, $tab );
            $offset = $token['end'];
            $attrs = $token['attrs'] !== '' ? (array) json_decode( trim( $token['attrs'] ), true ) : [];
            $type = $token['type'];

            if( $token['self'] ) {
                // Self-closing: <!-- wp:type /-->, footnotes, not replaced reusable blocks and dynamic blocks without content
                static::add( $state, $type, $attrs, $offset, $offset, $unwrap, $tab, '' );
                continue;
            }

            // No matching close found — skip the opening comment
            if( ( $close = $state['pairs'][$idx] ?? $to ) >= $to ) {
                continue;
            }

            $contentStart = $token['end'];
            $contentEnd = $state['tokens'][$close]['start'];
            $offset = $state['tokens'][$close]['end'];

            if( $type === 'group' || $type === 'tab-panels' || static::wraps( $type, $state['starts'], $contentStart, $contentEnd ) ) {
                // groups and layout blocks of plugins only wrap other blocks, so the inner blocks are used without the wrapping tags
                static::parse( $state, $idx + 1, $close, $contentStart, $contentEnd, true, $tab );
            } elseif( $type === 'tabs' ) {
                // the tab lists and panels within the tabs are passed to add() of this tabs block
                $state['tabs'][] = ['labels' => [], 'index' => 0, 'parent' => $tab];
                static::parse( $state, $idx + 1, $close, $contentStart, $contentEnd, true, array_key_last( $state['tabs'] ) );
            } else {
                static::add( $state, $type, $attrs, $contentStart, $contentEnd, $unwrap, $tab, null, $idx + 1, $close );
            }

            $idx = $close;
        }

        // Remaining content after last block
        static::add( $state, null, [], $offset, $end, $unwrap, $tab );
    }


    /**
     * Adds a block to the split blocks.
     *
     * Blocks without type in groups, tab panels and other wrapping blocks are only added if they contain text or media.
     * Empty blocks with content are skipped. Within tabs, the tab lists are only used for the labels of the tab panels
     * and the tab panels are replaced by their bold label followed by their inner blocks.
     *
     * @param SplitState $state Content, block comments and split blocks, see split()
     * @param string|null $type Block type or NULL for content outside of blocks
     * @param array<mixed> $attrs Block attributes
     * @param int $start Start position of the block content
     * @param int $end End position of the block content
     * @param bool $unwrap TRUE if the block is within a group, tab panel or other wrapping block
     * @param int|null $tab Index of the innermost tabs block containing the block or NULL if there's none
     * @param string|null $html Content of self-closing blocks, otherwise the content is the range
     * @param int $from Index of the first block comment within the block
     * @param int $to Index after the last block comment within the block
     */
    protected static function add( array &$state, ?string $type, array $attrs, int $start, int $end, bool $unwrap, ?int $tab,
        ?string $html = null, int $from = 0, int $to = 0 ): void
    {
        // self-closing blocks are added without content, other empty blocks are skipped
        if( $html === null && empty( $html = trim( substr( $state['html'], $start, $end - $start ) ) ) ) {
            return;
        }

        if( $type === null && $unwrap && static::wrapper( $html ) ) {
            return;
        }

        if( $tab === null || $type !== 'tab-list' && $type !== 'tab-panel' ) {
            $state['blocks'][] = ['type' => $type, 'attrs' => $attrs, 'html' => $html];
            return;
        }

        // the labels of the tab panels are the ones of the tab panels or the buttons of the tab list, which isn't used otherwise
        if( $type === 'tab-list' )
        {
            preg_match_all( '/<button\b[^>]*>(.*?)<\/button>/is', $html, $m );
            $state['tabs'][$tab] = ['labels' => $m[1]] + $state['tabs'][$tab];
            return;
        }

        $tabs = $state['tabs'][$tab];
        $state['tabs'][$tab] = ['index' => $tabs['index'] + 1] + $tabs;
        $label = is_string( $l = $attrs['label'] ?? null ) && trim( $l ) !== '' ? $l : ( $tabs['labels'][$tabs['index']] ?? '' );
        $label = trim( strip_tags( $label, '<strong><b><em><i><a><code>' ) );

        if( $label !== '' ) {
            $state['blocks'][] = ['type' => 'tab-label', 'attrs' => [], 'html' => '<p><strong>' . $label . '</strong></p>'];
        }

        // the inner blocks of the tab panel are added like the content of the tabs block itself
        static::parse( $state, $from, $to, $start, $end, true, $tabs['parent'] );
    }


    /**
     * Tests if the block of a plugin only wraps other blocks like the row and column blocks of page builders.
     *
     * Plugin blocks converted by the importer aren't containers.
     *
     * @param string $type Block type
     * @param array<int, int> $starts Sorted start positions of the block comments in the content
     * @param int $start Start position of the block content
     * @param int $end End position of the block content
     */
    protected static function wraps( string $type, array $starts, int $start, int $end ): bool
    {
        if( !str_contains( $type, '/' ) || $type === 'syntaxhighlighter/code' ) {
            return false;
        }

        // binary search for the first block comment within the block content
        for( $low = 0, $high = count( $starts ); $low < $high; )
        {
            $mid = intdiv( $low + $high, 2 );
            $starts[$mid] < $start ? $low = $mid + 1 : $high = $mid;
        }

        return isset( $starts[$low] ) && $starts[$low] < $end;
    }



    /**
     * Removes all block comments from the HTML.
     */
    public static function strip( string $html ): string
    {
        return trim( preg_replace( '/<!--\s*\/?wp:[^>]*-->/i', '', $html ) ?? $html );
    }


    /**
     * Returns the keys of the custom fields bound to the block attributes by "core/post-meta" block bindings.
     *
     * @param string $json Attributes of the block
     * @return array<string, string> Custom field keys by block attribute name
     */
    public static function metaBindings( string $json ): array
    {
        $attrs = json_decode( $json, true );
        $bindings = is_array( $attrs ) && is_array( $attrs['metadata'] ?? null ) && is_array( $attrs['metadata']['bindings'] ?? null )
            ? $attrs['metadata']['bindings'] : [];
        $result = [];

        foreach( $bindings as $attr => $binding )
        {
            if( is_string( $attr ) && is_array( $binding ) && ( $binding['source'] ?? null ) === 'core/post-meta'
                && is_array( $binding['args'] ?? null ) && is_string( $key = $binding['args']['key'] ?? null ) && $key !== ''
                && !str_starts_with( $key, '_' ) )
            {
                $result[$attr] = $key;
            }
        }

        return $result;
    }


    /**
     * Applies the overrides of a synced pattern like the "core/pattern-overrides" block bindings of WordPress 6.5+.
     *
     * The values are stored by the name of the block in the "content" attribute of the reference like
     * "<!-- wp:block {"ref":12,"content":{"Title":{"content":"Text"}}} /-->". Only paragraph, heading,
     * list item, button and image blocks including the image caption can be overridden and only the
     * attributes bound to "core/pattern-overrides" in the pattern, either all by "__default" or one by one.
     *
     * @param string $content Content of the reusable block
     * @param string $json Attributes of the reference
     */
    public static function overrides( string $content, string $json ): string
    {
        $attrs = json_decode( $json, true );

        // the "overrides" attribute is used by older versions of the block editor
        if( !is_array( $attrs ) || !is_array( $overrides = $attrs['content'] ?? $attrs['overrides'] ?? null ) || $overrides === [] ) {
            return $content;
        }

        return static::bound( $content, function( string $type, string $json ) use ( $overrides ) {
            $attrs = json_decode( $json, true );
            $meta = is_array( $attrs ) && is_array( $attrs['metadata'] ?? null ) ? $attrs['metadata'] : [];
            $bindings = is_array( $meta['bindings'] ?? null ) ? $meta['bindings'] : [];
            $values = is_string( $name = $meta['name'] ?? null ) ? $overrides[$name] ?? null : null;

            // values of WordPress 6.5 are nested in "values"
            if( !is_array( $values = is_array( $values ) && is_array( $values['values'] ?? null ) ? $values['values'] : $values ) ) {
                return [];
            }

            // "__default" binds all supported attributes which aren't bound to other sources
            $default = ( $bindings['__default']['source'] ?? null ) === 'core/pattern-overrides';
            $allowed = array_filter( static::BINDABLE[$type] ?? [], function( $attr ) use ( $bindings, $default ) {
                $source = is_array( $bindings[$attr] ?? null ) ? $bindings[$attr]['source'] ?? null : null;
                return $source === 'core/pattern-overrides' || $default && $source === null;
            } );

            return array_intersect_key( $values, array_flip( $allowed ) );
        } );
    }


    /**
     * Replaces the texts and attributes of the paragraph, heading, list item, button and image blocks by the bound values.
     *
     * @param string $content Content with blocks
     * @param \Closure $values Returns the bound values by attribute name like "content" or "url" for the block type and its JSON attributes
     */
    public static function bound( string $content, \Closure $values ): string
    {
        $content = preg_replace_callback( static::BOUND_BLOCKS, function( $m ) use ( $values ) {
            return ( $list = $values( $m[2], $m[3] ) ) ? $m[1] . static::override( $m[2], $m[4], $list ) . $m[5] : $m[0];
        }, $content ) ?? $content;

        // list items can contain nested lists, so only their own text up to a nested list or the end of the item is replaced
        return preg_replace_callback( static::BOUND_ITEMS, function( $m ) use ( $values ) {
            return is_string( $text = $values( 'list-item', $m[2] )['content'] ?? null ) ? $m[1] . $text : $m[0];
        }, $content ) ?? $content;
    }


    /**
     * Replaces the text and the attributes of an overridden block in a synced pattern.
     *
     * @param string $type Block type, i.e. "paragraph", "heading", "button" or "image"
     * @param string $html HTML of the block
     * @param array<mixed> $values Overridden attributes of the block like "content", "text", "url", "alt", "caption" or "id"
     */
    protected static function override( string $type, string $html, array $values ): string
    {
        // like WordPress, images without URL aren't shown
        if( $type === 'image' && ( $values['url'] ?? null ) === '' ) {
            return '';
        }

        $tag = match( $type ) { 'paragraph' => 'p', 'heading' => 'h[1-6]', 'button' => 'a', default => null };
        $text = $values['content'] ?? $values['text'] ?? null;

        if( $tag && is_string( $text ) ) {
            $html = preg_replace_callback( '/(<(' . $tag . ')\b[^>]*>).*(<\/\2>)/is', fn( $m ) => $m[1] . $text . $m[3], $html, 1 ) ?? $html;
        }

        $attrs = match( $type ) { 'button' => ['url' => ['a', 'href']], 'image' => ['url' => ['img', 'src'], 'alt' => ['img', 'alt']], default => [] };

        foreach( $attrs as $key => [$el, $name] )
        {
            if( !is_string( $value = $values[$key] ?? null ) ) {
                continue;
            }

            $value = htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
            $html = preg_replace_callback( '/<' . $el . '\b[^>]*>/i', function( $m ) use ( $el, $name, $value ) {
                $tag = preg_replace_callback( '/\s' . $name . '=(?:"[^"]*"|\'[^\']*\')/i', fn() => ' ' . $name . '="' . $value . '"', $m[0], 1, $count ) ?? $m[0];
                return $count ? $tag : '<' . $el . ' ' . $name . '="' . $value . '"' . substr( $m[0], strlen( $el ) + 1 );
            }, $html, 1 ) ?? $html;
        }

        // the caption is the text of the image in Pagible, like WordPress only an existing caption is replaced
        if( $type === 'image' && is_string( $caption = $values['caption'] ?? null ) ) {
            $html = preg_replace_callback( '/(<figcaption\b[^>]*>).*?(<\/figcaption>)/is', fn( $m ) => $m[1] . $caption . $m[2], $html, 1 ) ?? $html;
        }

        // the attachment ID is used to find the imported image
        if( $type === 'image' && ( is_int( $id = $values['id'] ?? null ) || is_string( $id ) && ctype_digit( $id ) ) ) {
            $html = preg_replace_callback( '/\bwp-image-\d+\b/', fn() => 'wp-image-' . $id, $html, 1 ) ?? $html;
        }

        return $html;
    }


    /**
     * Returns the reusable block ID from the attributes of the block comment.
     */
    public static function ref( string $json ): int
    {
        $attrs = json_decode( $json, true );
        $ref = is_array( $attrs ) ? $attrs['ref'] ?? null : null;

        return is_int( $ref ) || is_string( $ref ) && ctype_digit( $ref ) ? (int) $ref : 0;
    }
}
