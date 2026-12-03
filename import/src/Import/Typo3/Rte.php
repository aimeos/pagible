<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Tags;


/**
 * Converts the HTML of the TYPO3 rich text editor like the TYPO3 frontend does.
 */
class Rte
{
    /** @var array<int, string> Block elements which aren't wrapped into paragraphs by paragraphs() */
    protected const BLOCKS = ['address', 'article', 'aside', 'blockquote', 'details', 'dd', 'div', 'dl', 'dt', 'fieldset', 'figcaption',
        'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li', 'main', 'nav', 'ol', 'p', 'pre', 'section',
        'summary', 'table', 'ul', 'script', 'style'];


    /**
     * Wraps the top-level lines of the RTE text which aren't inside block elements into paragraphs.
     *
     * Emulates "encapsLines" of TYPO3's lib.parseFunc_RTE: each line of the text outside of block elements
     * becomes a paragraph, block elements like <p>, <ul> or <table> are kept as they are. Empty lines
     * are dropped instead of being turned into empty paragraphs. Must be applied after Links::rewrite() because
     * legacy <link> tags would be treated like void elements otherwise.
     */
    public static function paragraphs( string $html ): string
    {
        $tokens = preg_split( '/(<!--.*?-->|<\/?[a-zA-Z][a-zA-Z0-9]*\b[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) ?: [];
        $out = $line = $block = '';
        $name = null;
        $depth = 0;

        $flush = function() use ( &$out, &$line ): void {
            $content = strip_tags( $line, '<img><iframe><video><audio><picture><object><embed><svg>' );

            if( trim( str_replace( ['&nbsp;', '&#160;', "\u{00A0}"], '', $content ) ) !== '' ) {
                $out .= '<p>' . trim( $line ) . '</p>';
            } elseif( trim( $line ) === '' ) {
                $out .= $line;
            }

            $line = '';
        };

        foreach( $tokens as $token )
        {
            $tag = preg_match( '/^<(\/?)([a-zA-Z][a-zA-Z0-9]*)/', $token, $match ) ? strtolower( $match[2] ) : null;

            // inside of a top-level block element, its content is kept as it is
            if( $name !== null )
            {
                $block .= $token;

                if( $tag === $name && !str_ends_with( $token, '/>' ) ) {
                    $depth += $match[1] === '/' ? -1 : 1;
                }

                if( $depth === 0 )
                {
                    $out .= $block;
                    $block = '';
                    $name = null;
                }

                continue;
            }

            if( $tag !== null && in_array( $tag, self::BLOCKS, true ) )
            {
                $flush();

                // void and stray closing block tags are kept as they are
                if( $match[1] === '/' || in_array( $tag, ['hr'], true ) || str_ends_with( $token, '/>' ) ) {
                    $out .= $token;
                } else {
                    $name = $tag;
                    $block = $token;
                    $depth = 1;
                }

                continue;
            }

            if( $tag !== null || str_starts_with( $token, '<!--' ) )
            {
                $line .= $token;
                continue;
            }

            $parts = preg_split( '/(\r\n|\r|\n)/', $token, -1, PREG_SPLIT_DELIM_CAPTURE ) ?: [];

            foreach( $parts as $idx => $part )
            {
                if( $idx % 2 === 0 ) {
                    $line .= $part;
                } else {
                    $flush();
                    $out .= $part;
                }
            }
        }

        // unclosed block elements are kept as they are
        $flush();

        return $out . $block;
    }


    /**
     * Promotes TYPO3 lazy-loading attributes before HTMLPurifier removes them.
     *
     * The "src" and "srcset" attributes of lazy loaded images are placeholders, so they are replaced by the
     * non-empty "data-src" and "data-srcset" attributes like by Tags::source(). Empty ones and inline images are removed.
     *
     * @param string $html HTML with lazy loaded images
     * @return string|null HTML with the promoted attributes or NULL if the regular expression failed, e.g. by the backtrack limit
     */
    public static function promoteLazyAttributes( string $html ): ?string
    {
        // the attributes are matched one after another like by Links::attributes(), so "data-src=" within the values
        // of other attributes like alt="use data-src=a.png" isn't promoted, quoted or unquoted like "data-src=fileadmin/a.png",
        // attributes directly after quoted values like alt="a"data-src="b.png" are separate attributes like in browsers
        $sep = '(?:\s++|(?<=["\']))';
        $value = '(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'<>`]++)';
        $attr = '/(' . $sep . ')([^\s"\'<>\/=]++)(?:\s*+=\s*+(?:(["\'])(.*?)\3|([^\s"\'<>`]++)))?+/s';

        // quoted attribute values may contain ">" like alt="a > b", tags with quotes in unquoted values like alt=it's are kept
        return preg_replace_callback( '/<(img|source|video)\b(?:' . $sep . '[^\s"\'<>\/=]++(?:\s*+=\s*+' . $value . ')?+|\s*+\/)*+\s*+>/is', function( array $matches ) use ( $attr ): string {
            $head = substr( $matches[0], 0, strlen( $matches[1] ) + 1 );
            $attrs = substr( $matches[0], strlen( $head ) );

            if( !preg_match_all( $attr, $attrs, $list, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL ) ) {
                return $matches[0];
            }

            $first = $actions = [];

            foreach( $list as $idx => $match ) {
                $first[strtolower( (string) $match[2] )] ??= $idx;
            }

            foreach( ['srcset', 'src'] as $name )
            {
                if( ( $idx = $first['data-' . $name] ?? null ) === null || ( $value = $list[$idx][4] ?? $list[$idx][5] ) === null ) {
                    continue;
                }

                // empty and inline placeholders like "data:image/gif" are never promoted, also without own source,
                // otherwise the placeholder is removed and the lazy loaded source takes its place
                if( trim( $value ) === '' || Tags::inline( $value ) ) {
                    $actions[$idx] = '';
                } else {
                    $actions[$idx] = $name;
                    $actions[$first[$name] ?? -1] = '';
                }
            }

            $idx = -1;

            $result = preg_replace_callback( $attr, function( array $match ) use ( &$idx, $actions ): string {
                if( !isset( $actions[++$idx] ) ) {
                    return $match[0];
                }

                return $actions[$idx] !== '' ? $match[1] . $actions[$idx] . substr( $match[0], strlen( $match[1] . $match[2] ) ) : '';
            }, $attrs );

            return $result !== null ? $head . $result : $matches[0];
        }, $html );
    }
}
