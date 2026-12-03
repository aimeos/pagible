<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;


/**
 * Markdown helpers shared by the importers.
 */
class Markdown
{
    /** Placeholder for the indentation of nested list items, replaced by spaces after the formatting whitespace is removed */
    private const INDENT = "\x1A";

    /** Placeholders for the start and end of blockquotes, all lines in between are prefixed with "> " */
    private const QUOTE_START = "\x02";
    private const QUOTE_END = "\x03";

    /** Placeholder for the paragraphs within list items, which are separated by blank lines */
    private const PARA = "\x1D";

    /** Placeholder for line breaks, which become hard breaks unless they end a paragraph */
    private const BREAK = "\x1C";

    /** Maximum nesting of blockquotes, each level prefixes all of its lines again */
    private const QUOTE_DEPTH = 32;

    /** Maximum nesting of lists, each level indents all of its lines again */
    private const LIST_DEPTH = 32;

    /** Maximum nesting of inline tags of the same type, each level needs another pass over the text */
    private const INLINE_DEPTH = 32;

    /**
     * Placeholders for the start and end of inline formatting followed by the type of the formatting, the
     * delimiters are added by emphasis() after the text is converted, when the characters next to them are known
     */
    private const EMPHASIS_START = "\x04";
    private const EMPHASIS_END = "\x05";

    /** Markdown delimiters of the inline formatting types, "strong" and "b" or "em" and "i" are the same formatting */
    private const DELIMS = ['b' => '**', 'i' => '*', 's' => '~~'];

    /** Tags whose text starts at a new line, so list items and headings at the start of their text are escaped by escapeText() */
    public const BLOCK_TAGS = 'address|article|aside|blockquote|br|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|ol|p|pre|section|table|td|th|tr|ul';

    /**
     * Part of the attributes of a tag, a ">" within quoted values like title="1 > 0" doesn't end the tag and quotes
     * within unquoted values like title=it's don't start a quoted value. It's atomic, so a quote is either part of
     * the text or starts a quoted value and unclosed tags can't cause catastrophic backtracking
     */
    public const ATTR = '(?>[^>"\']|(?<=[^\s=])["\']|"[^"]*"|\'[^\']*\')';

    /** Attributes of a tag, see ATTR */
    public const ATTRS = self::ATTR . '*+';

    /**
     * Escapes the plain text for Markdown, so it's shown as it is.
     *
     * Escapes the inline syntax, HTML special characters and list items, headings and ordered lists at the start of lines.
     *
     * @param string $text Plain text like "*Photo* by [A & B]"
     * @return string Markdown text like "\*Photo\* by \[A \& B\]"
     */
    public static function escape( string $text ) : string
    {
        $text = addcslashes( $text, '\\`*_[]<>#|~!&' );
        // list items, headings and ordered lists at the start of lines
        $text = (string) preg_replace( '/^(\s*)([-+=])/m', '$1\\\\$2', $text );

        return (string) preg_replace( '/^(\s*\d+)([.)])/m', '$1\\\\$2', $text );
    }


    /**
     * Converts basic HTML to Markdown for Pagible text elements.
     *
     * @param string $html HTML content
     * @return string Markdown text
     */
    public static function fromHtml( string $html ) : string
    {
        // invalid UTF-8 would make the Unicode patterns fail and control characters aren't text and would be
        // mistaken for the placeholders
        $html = self::replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_scrub( $html, 'UTF-8' ) );
        $text = static::escapeText( str_replace( ["\r\n", "\r"], "\n", $html ) );

        // Headings within text are kept as separate paragraphs
        $text = self::replaceClosed( '/<h[1-6]' . self::ATTRS . '>(.*?)<\/h[1-6]>/is', "\n\n$1\n\n", $text, ['</h1>', '</h2>', '</h3>', '</h4>', '</h5>', '</h6>'] );

        // Blockquotes are marked, so all of their lines can be prefixed after converting their content, the
        // innermost ones first, so nested blockquotes are marked within the outer ones
        $pattern = '/<blockquote\b' . self::ATTRS . '>([^<]*+(?:<(?!\/?blockquote\b)[^<]*+)*+)<\/blockquote>/is';
        for( $depth = 0; ( $result = self::replace( $pattern, "\n" . self::QUOTE_START . '$1' . self::QUOTE_END . "\n", $text ) ) !== $text; $depth++ )
        {
            $text = $result;

            // deeper nesting isn't readable and would grow the text and the time quadratically, so the outer
            // blockquotes are removed but their content is kept
            if( $depth >= self::QUOTE_DEPTH - 1 )
            {
                $text = self::replace( '/<\/?blockquote\b' . self::ATTRS . '>/i', "\n", $text );
                break;
            }
        }

        // Line breaks are hard breaks, the whitespace after them is only formatting
        $text = self::replace( '/<br\s*\/?>\s*/i', self::BREAK . "\n", $text );

        // Lists — convert before inline formatting, whitespace between items isn't content
        $text = static::lists( $text );

        // Code spans first, so the markup within them isn't converted, the fence is longer than the backticks of the code.
        // Line breaks are spaces in code spans, the hard break would be shown as backslash. One space at the start and
        // end is removed if the code starts and ends with spaces, so an additional one keeps them.
        $text = self::replaceClosed( '/<code\b' . self::ATTRS . '>(.*?)<\/code>/is', function( $m ) {
            // the indentation of continuation lines within list items isn't part of the code
            if( ( $code = strip_tags( self::replace( '/' . self::BREAK . '?\n' . self::INDENT . '*/', ' ', $m[1] ) ) ) === '' ) {
                return '';
            }

            $plain = html_entity_decode( $code, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $fence = str_repeat( '`', preg_match_all( '/`+/', $plain, $runs ) ? max( array_map( 'strlen', $runs[0] ) ) + 1 : 1 );
            $pad = str_starts_with( $plain, '`' ) || str_ends_with( $plain, '`' )
                || str_starts_with( $plain, ' ' ) && str_ends_with( $plain, ' ' ) && trim( $plain, ' ' ) !== '' ? ' ' : '';

            return $fence . $pad . $code . $pad . $fence;
        }, $text, ['</code>'] );

        // Inline formatting — links need a separate pass due to capture group numbering, whitespace and parentheses
        // in the decoded URLs are encoded because they would end the link destination and the URLs are encoded for
        // HTML again because the text is decoded below. Links with empty URLs are no links, only their text is kept,
        // and links without text like linked images are removed because images aren't part of the Markdown text.
        // The "href" attribute is only matched outside the quoted values of other attributes like "title".
        $text = self::replaceClosed( '/<a\b' . self::ATTR . '*?\shref\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'>][^\s>]*))' . self::ATTRS . '>(.*?)<\/a>/is', function( $m ) {
            if( ( $url = trim( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) === '' || self::blank( $m[2] ) ) {
                return $m[2];
            }

            // backslashes before punctuation would be removed and entities like "&copy;" in the URL would be decoded
            // when the Markdown is rendered, the backslash escape doesn't prevent decoding in link destinations
            $url = str_replace( '\\', '\\\\', (string) preg_replace_callback( '/[\s()<>]/', fn( $c ) => rawurlencode( $c[0] ), $url ) );
            $url = htmlspecialchars( (string) preg_replace( '/&(?=#?[a-z0-9]+;)/i', '&amp;', $url ), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' );
            // link texts can't span blocks, so the text of each block within the link is linked on its own
            return self::blocks( $m[2], fn( $part ) => '[' . $part . '](' . $url . ')' );
        }, $text, ['</a>'] );
        // each pattern is applied on its own, so only the conversion whose pattern fails is skipped. The innermost
        // tags first, so the end tag of nested ones like "<b>a<b>b</b></b>" doesn't end the outer one
        foreach( ['strong' => 'b', 'b' => 'b', 'em' => 'i', 'i' => 'i', 'del' => 's', 's' => 's'] as $tag => $type )
        {
            $pattern = '/<' . $tag . '\b' . self::ATTRS . '>([^<]*+(?:<(?!' . $tag . '\b|\/' . $tag . '>)[^<]*+)*+)<\/' . $tag . '>/is';
            for( $depth = 0; ( $result = self::replace( $pattern, fn( $m ) => self::inline( $m[1], $type ), $text ) ) !== $text; $depth++ )
            {
                $text = $result;

                // deeper nesting of the same formatting is redundant and would take quadratic time, so the outer
                // tags are removed but their content is kept
                if( $depth >= self::INLINE_DEPTH - 1 )
                {
                    $text = self::replace( '/<\/?' . $tag . '\b' . self::ATTRS . '>/i', '', $text );
                    break;
                }
            }
        }
        // horizontal rules are separate paragraphs, the text before would become a heading otherwise
        $text = self::replace( '/<hr\b' . self::ATTRS . '>/i', "\n\n---\n\n", $text );
        // the closing tags of paragraphs are optional, a paragraph also ends at the start of the next one
        $text = self::replace( '/<\/?p\b' . self::ATTRS . '>/i', "\n\n", $text );
        $text = strip_tags( $text );
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        // Indentation of pretty-printed HTML is formatting whitespace, not list nesting or indented code blocks.
        // The indentation of nested lists and list item paragraphs is added afterwards from the placeholders
        $text = self::replace( '/^[\t ]+/m', '', $text );
        // several line breaks in a row separate paragraphs
        $text = self::replace( '/' . self::BREAK . '\n(?:[\t ]*' . self::BREAK . '\n)+/', "\n\n", $text );
        // the innermost blockquotes first, so the lines of nested ones are prefixed again by the outer ones, and
        // blank lines after them, so the following text doesn't continue the blockquote. Within list items, the
        // prefix follows the indentation and the marker of the item at the start of the blockquote
        $pattern = '/(?:^(' . self::INDENT . '*)((?:(?:-|\d+\.) )*))?' . self::QUOTE_START . '([^' . self::QUOTE_START . self::QUOTE_END . ']*)' . self::QUOTE_END . '/m';
        while( ( $result = self::replace( $pattern, function( $m ) {
            $lines = explode( "\n", self::replace( '/\n{3,}/', "\n\n", trim( $m[3], " \t\n" . self::INDENT ) ) );
            $indent = strlen( $m[1] . $m[2] );

            foreach( $lines as $idx => $line )
            {
                $line = strspn( $line, self::INDENT ) >= $indent ? substr( $line, $indent ) : ltrim( $line, self::INDENT );
                $lines[$idx] = ( $idx ? str_repeat( self::INDENT, $indent ) : $m[1] . $m[2] ) . rtrim( '> ' . $line );
            }

            return implode( "\n", $lines ) . "\n\n";
        }, $text ) ) !== $text ) {
            $text = $result;
        }
        $text = self::replace( '/\n{3,}/', "\n\n", $text );
        // line breaks at the end of paragraphs and list items aren't shown, the others are hard breaks
        $text = self::replace( '/[\t ]*' . self::BREAK . '(?=[\t ]*(?:\n[\t >' . self::INDENT . ']*(?:\n|$|(?:-|\d+\.)\s)|$))/', '', $text );
        $text = str_replace( [self::BREAK, self::INDENT], ['\\', ' '], $text );

        return trim( self::emphasis( $text ) );
    }


    /**
     * Adds the delimiters of the inline formatting marked by inline().
     *
     * Adjacent formatting of the same type like "<b>a</b><b>b</b>" is merged, "**a****b**" wouldn't format the text.
     * Delimiters only format the text if they are left-flanking at the start and right-flanking at the end, e.g.
     * "a**(x)**b" isn't formatted because punctuation within the delimiters follows a letter outside. The formatting
     * is removed but the text is kept in that case. The characters next to delimiters of the same character are
     * part of the same delimiter run, so e.g. "***x***" is checked as a whole.
     *
     * @param string $text Markdown text with placeholders for the inline formatting
     * @return string Markdown text with delimiters
     */
    protected static function emphasis( string $text ): string
    {
        $parts = preg_split( '/(' . self::EMPHASIS_START . '[bis]|' . self::EMPHASIS_END . '[bis])/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );

        if( !$parts || count( $parts ) === 1 ) {
            return str_replace( [self::EMPHASIS_START, self::EMPHASIS_END], '', $text );
        }

        // text parts are at the even positions, start and end marks at the odd ones
        $count = count( $parts );
        $active = [];

        for( $idx = 1; $idx < $count; $idx += 2 ) {
            $active[$idx] = true;
        }

        // the end of a formatting directly followed by the start of the same formatting type are removed
        for( $idx = 1; $idx + 2 < $count; $idx += 2 )
        {
            if( $parts[$idx][0] === self::EMPHASIS_END && $parts[$idx + 1] === '' && $parts[$idx + 2] === self::EMPHASIS_START . $parts[$idx][1] ) {
                $active[$idx] = $active[$idx + 2] = false;
            }
        }

        // the start and end of the formatting, the end closes the last open start of the same type. Starts opened
        // after it like "<i>" in "<b>a<i>b</b>c</i>" would cross the formatting and are removed like ends without
        // start, formatting within the same type like "<b>a<b>b</b></b>" is redundant and formatting spanning
        // paragraphs like "**a\n\nb**" wouldn't be shown
        $pairs = $stack = $nested = $parent = [];

        for( $idx = 1; $idx < $count; $idx += 2 )
        {
            if( !$active[$idx] ) {
                continue;
            }

            $type = $parts[$idx][1];

            if( $parts[$idx][0] === self::EMPHASIS_START )
            {
                $nested[$idx] = in_array( $type, array_map( fn( $pos ) => $parts[$pos][1], $stack ), true );
                // the start enclosing it, the starts below it in the stack don't change while it's open
                $parent[$idx] = $stack ? $stack[count( $stack ) - 1] : 0;
                $stack[] = $idx;
                continue;
            }

            for( $pos = count( $stack ) - 1; $pos >= 0 && $parts[$stack[$pos]][1] !== $type; $pos-- );

            if( $pos >= 0 )
            {
                $start = $stack[$pos];
                $stack = array_slice( $stack, 0, $pos );
                // the text parts between the start and end, the slice starts with a text part
                $span = implode( '', array_filter( array_slice( $parts, $start + 1, $idx - $start - 1 ), fn( $key ) => $key % 2 === 0, ARRAY_FILTER_USE_KEY ) );

                if( !$nested[$start] && !preg_match( '/\n[\t >]*\n/', $span ) ) {
                    $pairs[$start] = $idx;
                }
            }
        }

        $ends = array_flip( $pairs );

        for( $idx = 1; $idx < $count; $idx += 2 ) {
            $active[$idx] = $active[$idx] && ( isset( $pairs[$idx] ) || isset( $ends[$idx] ) );
        }

        $delims = [];

        for( $idx = 1; $idx < $count; $idx += 2 ) {
            $delims[$idx] = self::DELIMS[$parts[$idx][1]];
        }

        // the character next to the delimiter run, start and end of the text are like whitespace
        $char = function( int $idx, int $dir ) use ( $parts, $count, &$active, &$delims ) : string {
            $delim = $delims[$idx][0];

            for( $pos = $idx + $dir; $pos > 0 && $pos < $count; $pos += $dir )
            {
                if( $pos % 2 === 0 && $parts[$pos] !== '' ) {
                    return mb_substr( $parts[$pos], $dir > 0 ? 0 : -1, 1 );
                }

                if( $pos % 2 === 1 && $active[$pos] && ( $other = $delims[$pos][0] ) !== $delim ) {
                    return $other;
                }
            }

            return $pos === 0 && $parts[0] !== '' ? mb_substr( $parts[0], -1, 1 ) : "\n";
        };

        $space = fn( string $char ) => (bool) preg_match( '/^\pZ|\s/u', $char );
        $punct = fn( string $char ) => (bool) preg_match( '/^[\p{P}\p{S}]/u', $char );

        // if the delimiter run is left-flanking, i.e. can start a formatting, and right-flanking, i.e. can end one
        $flanking = function( int $idx ) use ( $char, $space, $punct ) : array {
            [$before, $after] = [$char( $idx, -1 ), $char( $idx, 1 )];
            $left = !$space( $after ) && ( !$punct( $after ) || $space( $before ) || $punct( $before ) );
            $right = !$space( $before ) && ( !$punct( $before ) || $space( $after ) || $punct( $after ) );

            return [$left, $right, $punct( $before ), $punct( $after )];
        };

        // the starts of merged formatting and the start of the formatting they are merged into
        $merged = [];

        do
        {
            // removing formatting changes the delimiter runs next to it, so the remaining ones are checked again
            do
            {
                $changed = false;

                foreach( $pairs as $start => $end )
                {
                    if( !$flanking( $start )[0] || !$flanking( $end )[1] )
                    {
                        $active[$start] = $active[$end] = false;
                        unset( $pairs[$start] );
                        $changed = true;
                    }
                }
            }
            while( $changed );

            // removed formatting can leave formatting of the same type next to each other like in
            // "x<i><s>a</s></i><s>b</s>" and "~~a~~~~b~~" wouldn't format the text, so they are merged too
            $ends = array_flip( $pairs );
            ksort( $ends );

            foreach( $ends as $end => $start )
            {
                for( $pos = $end + 2; $pos < $count && $parts[$pos - 1] === '' && !$active[$pos]; $pos += 2 );

                if( $pos < $count && $parts[$pos - 1] === '' && isset( $pairs[$pos] ) && $parts[$pos][1] === $parts[$end][1] )
                {
                    $start = array_search( $end, $pairs, true );
                    $pairs[$start] = $pairs[$pos];
                    $merged[$pos] = (int) $start;
                    $active[$end] = $active[$pos] = false;
                    unset( $pairs[$pos] );
                    $changed = true;
                }
            }
        }
        while( $changed );

        // underscores can't start or end the formatting within words, e.g. "a_b_c" isn't formatted
        $underscore = function( int $idx, bool $open ) use ( $flanking ) : bool {
            [$left, $right, $before, $after] = $flanking( $idx );
            return $open ? $left && ( !$right || $before ) : $right && ( !$left || $after );
        };
        $ends = array_flip( $pairs );

        // the delimiters at the end of a formatting and the start of the next one would be one delimiter run and
        // e.g. "**a *b****c*" wouldn't be shown correctly due to the "rule of 3" of CommonMark, so one of the
        // formattings next to each other uses underscores if possible, the italic one first like in "**a *b***_c_".
        // Within words, underscores don't format the text and the asterisks are kept
        for( $idx = 1; $idx < $count; $idx += 2 )
        {
            if( !isset( $pairs[$idx] ) || !$active[$idx] || $delims[$idx][0] !== '*' ) {
                continue;
            }

            for( $pos = $idx - 2; $pos > 0 && $parts[$pos + 1] === '' && !$active[$pos]; $pos -= 2 );

            if( $pos < 1 || $parts[$pos + 1] !== '' || !isset( $ends[$pos] ) || !$active[$pos] || $delims[$pos][0] !== '*' ) {
                continue;
            }

            $candidates = [[$idx, $pairs[$idx]], [$ends[$pos], $pos]];
            usort( $candidates, fn( $a, $b ) => ( $parts[$a[0]][1] !== 'i' ) <=> ( $parts[$b[0]][1] !== 'i' ) );

            foreach( $candidates as [$start, $end] )
            {
                $delim = $delims[$start];
                $delims[$start] = $delims[$end] = str_repeat( '_', strlen( $delim ) );

                if( $underscore( $start, true ) && $underscore( $end, false ) ) {
                    break;
                }

                $delims[$start] = $delims[$end] = $delim;
            }
        }

        // asterisks which can start and end a formatting like the inner ones in "***a** "**(x)**" b*" between
        // punctuation would end the outer formatting of asterisks instead, so they use underscores if possible.
        // Done after the formattings next to each other got underscores, so an enclosing formatting which uses
        // underscores isn't checked and its underscores and the ones of the inner formatting won't be one
        // delimiter run like "___" in "**a.**___(x)__"__.___"
        $both = fn( int $idx ) => ( $flags = $flanking( $idx ) )[0] && $flags[1];

        foreach( $pairs as $start => $end )
        {
            if( $delims[$start][0] !== '*' || !$both( $start ) && !$both( $end ) ) {
                continue;
            }

            // only the starts enclosing the formatting are checked, merged ones are part of the formatting they are merged into
            $outer = [];

            for( $pos = $parent[$start]; $pos > 0; $pos = $parent[$pos] )
            {
                for( $start2 = $pos; isset( $merged[$start2] ); $start2 = $merged[$start2] );

                if( isset( $pairs[$start2] ) && $pairs[$start2] > $end && $delims[$start2][0] === '*' ) {
                    $outer[$start2] = $pairs[$start2];
                }
            }

            if( $outer === [] ) {
                continue;
            }

            $delim = $delims[$start];
            $delims[$start] = $delims[$end] = str_repeat( '_', strlen( $delim ) );

            if( !$underscore( $start, true ) || !$underscore( $end, false )
                || array_filter( $outer, fn( $end2, $start2 ) => !$flanking( $start2 )[0] || !$flanking( $end2 )[1], ARRAY_FILTER_USE_BOTH )
            ) {
                $delims[$start] = $delims[$end] = $delim;
            }
        }

        for( $idx = 1; $idx < $count; $idx += 2 ) {
            $parts[$idx] = $active[$idx] ? $delims[$idx] : '';
        }

        return implode( '', $parts );
    }


    /**
     * Escapes the Markdown syntax in the text nodes of the HTML, so literal characters like "*" aren't converted to formatting.
     *
     * The entities of the text are decoded before, so encoded characters like "&#42;" are escaped too, and the HTML
     * special characters are encoded again for fromHtml(). The content of code tags becomes code spans and isn't escaped.
     * Underscores within words never format the text, so only the ones at the start or end of words are escaped. Like
     * "[1]" of footnotes, brackets are only links if a parenthesis, bracket or colon follows, also in the text after
     * inline tags, so only these closing brackets are escaped and all brackets of link texts, which would end the link
     * text otherwise. Ampersands of entity-like text such as "&copy;" are escaped, so they aren't decoded when
     * rendering. List items, headings and blockquotes are only escaped at the start of lines, i.e. in the first text
     * after block tags, also within inline tags like <span>, and after line breaks.
     *
     * @param string $html HTML content like "<p>2*3*4 [x](y)</p>"
     * @return string HTML content with escaped text like "<p>2\*3\*4 [x\](y)</p>"
     */
    protected static function escapeText( string $html ): string
    {
        $parts = static::splitTags( $html );

        $blockTag = '/^<\/?(?:' . self::BLOCK_TAGS . ')\b/i';
        $link = false;
        $block = true;

        // text nodes are at the even positions, tags and code elements at the odd ones
        for( $idx = 0, $count = count( $parts ); $idx < $count; $idx += 2 )
        {
            if( $idx > 0 && preg_match( '/^<(\/?)a\b/i', $parts[$idx - 1], $match ) ) {
                $link = $match[1] === '';
            }

            // the text starts a line until the first text after a block tag, code elements are text too
            if( $idx > 0 && preg_match( $blockTag, $parts[$idx - 1] ) ) {
                $block = true;
            } elseif( $idx > 0 && preg_match( '/^<code\b/i', $parts[$idx - 1] ) ) {
                $block = false;
            }

            if( trim( $parts[$idx] ) === '' ) {
                continue;
            }

            $start = $block ? '(?:^|(?<=\n))' : '(?<=\n)';
            $block = false;

            // the first character of the next text within the same line, which may continue a link after a closing bracket
            for( $next = '', $pos = $idx + 2; $pos < $count && !preg_match( $blockTag, $parts[$pos - 1] ) && !preg_match( '/^<code\b/i', $parts[$pos - 1] ); $pos += 2 )
            {
                if( $parts[$pos] !== '' ) {
                    $next = mb_substr( html_entity_decode( $parts[$pos], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 0, 1 );
                    break;
                }
            }

            $text = addcslashes( html_entity_decode( $parts[$idx], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $link ? '\\`*[]~' : '\\`*~' );
            // encoded tags like "&lt;b&gt;" are text and would be removed as HTML when the Markdown is rendered
            $text = (string) preg_replace( '#<(?=[a-z/!?])#i', '\\\\<', $text );
            // entity-like text like "&amp;copy;" would be decoded to "©" when the Markdown is rendered
            $text = (string) preg_replace( '/&(?=#?[a-z0-9]+;)/i', '\\\\&', $text );
            $text = $link ? $text : (string) preg_replace( '/\](?=[(\[:]' . ( in_array( $next, ['(', '[', ':'], true ) ? '|\z' : '' ) . ')/', '\\\\]', $text );
            $text = preg_replace( '/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\\\_', $text ) ?? addcslashes( $text, '_' );
            $text = (string) preg_replace( '/' . $start . '([\t ]*)([-+=>]|#(?=[#\s]|$))/', '$1\\\\$2', $text );
            $text = (string) preg_replace( '/' . $start . '([\t ]*\d+)([.)])(?=\s|$)/', '$1\\\\$2', $text );

            $parts[$idx] = htmlspecialchars( $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' );
        }

        return implode( '', $parts );
    }


    /**
     * Splits the HTML into its text nodes and its tags, comments and code elements like preg_split() with PREG_SPLIT_DELIM_CAPTURE.
     *
     * Code elements and comments are only matched while their end tag follows, so unclosed ones don't scan the
     * rest of the HTML for it again and again. They are matched as tags instead like before.
     *
     * @param string $html HTML content like "<p>A <code>*</code></p>"
     * @return array<int, string> Text nodes at the even positions, tags, comments and code elements at the odd ones
     */
    protected static function splitTags( string $html ): array
    {
        $code = strripos( $html, '</code>' );
        $comment = strrpos( $html, '-->' );
        $parts = [];
        $offset = 0;

        while( true )
        {
            $pattern = ( $code !== false && $code >= $offset ? '<code\b' . self::ATTRS . '>.*?<\/code>|' : '' )
                . ( $comment !== false && $comment >= $offset ? '<!--.*?-->|' : '' ) . '<[a-z\/!?]' . self::ATTRS . '>';

            if( ( $result = preg_match( '/' . $pattern . '/is', $html, $m, PREG_OFFSET_CAPTURE, $offset ) ) === false ) {
                return [$html];
            }

            if( $result === 0 ) {
                break;
            }

            $parts[] = substr( $html, $offset, $m[0][1] - $offset );
            $parts[] = $m[0][0];
            $offset = $m[0][1] + strlen( $m[0][0] );
        }

        $parts[] = substr( $html, $offset );

        return $parts;
    }


    /**
     * Applies the callback to the text of each block within the content of an inline tag.
     *
     * Formatting and links can't span blocks, so the text of each paragraph, list item, blockquote or heading within
     * the tag is passed on its own. Whitespace at the start and end and the list markers stay outside, the delimiters
     * wouldn't format the text next to whitespace otherwise. Blocks without text like icons are skipped.
     *
     * @param string $text Content of the inline tag like " Note: "
     * @param \Closure $fn Callback which receives the text of a block like "Note:" and returns the converted text
     * @return string Converted content like " **Note:** "
     */
    protected static function blocks( string $text, \Closure $fn ): string
    {
        // blank lines, several line breaks, blockquotes, block tags and lines starting list items
        $pattern = '/(\n[\t ]*(?=\n)|' . self::BREAK . '\n[\t ]*(?=' . self::BREAK . ')|[' . self::QUOTE_START . self::QUOTE_END . ']'
            . '|<\/?(?:' . self::BLOCK_TAGS . ')\b' . self::ATTRS . '>|\n(?=[\t ' . self::INDENT . ']*(?:-|\d+\.)(?:[\t ]|$)))/i';
        $parts = preg_split( $pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE ) ?: [$text];
        $space = '[\s' . self::BREAK . self::INDENT . ']*';

        // text parts are at the even positions, the block boundaries at the odd ones
        foreach( $parts as $idx => $part )
        {
            if( $idx % 2 === 1 || self::blank( $part ) ) {
                continue;
            }

            // list markers only start the lines after the boundaries, other ones are escaped by escapeText()
            $marker = $idx > 0 && $parts[$idx - 1][0] === "\n" ? '(?:(?:-|\d+\.)(?=[\t ]))?' : '';

            // the whitespace at the start and end is matched separately, a lazy match of the text in between would
            // exceed the backtracking limit for long texts
            if( preg_match( '/^' . $space . $marker . $space . '/u', $part, $lead )
                && preg_match( '/' . $space . '+\z/u', $part, $trail, PREG_OFFSET_CAPTURE, strlen( $lead[0] ) )
            ) {
                $parts[$idx] = $lead[0] . $fn( substr( $part, strlen( $lead[0] ), $trail[0][1] - strlen( $lead[0] ) ) ) . $trail[0][0];
            } else {
                $parts[$idx] = $fn( $part );
            }
        }

        return implode( '', $parts );
    }


    /**
     * Tests if the HTML has no text, i.e. only tags, whitespace like non-breaking spaces and line break or indentation placeholders.
     *
     * @param string $html HTML content like "&nbsp;<br>" with the entities decoded
     * @return bool TRUE if there's no text, FALSE if there's text
     */
    protected static function blank( string $html ): bool
    {
        // the same whitespace as the one moved out of links and formatting by blocks()
        return (bool) preg_match( '/^[\s' . self::BREAK . self::INDENT . ']*+$/Du', strip_tags( $html ) );
    }


    /**
     * Marks the text of an inline tag for the Markdown delimiters added by emphasis().
     *
     * Tags without text like icons are removed, they would leave the bare delimiters only. Each block within the
     * tag is marked on its own, see blocks().
     *
     * @param string $text Content of the inline tag like " Note: "
     * @param string $type Formatting type, i.e. "b", "i" or "s"
     * @return string Marked text like " \x04bNote:\x05b " which becomes " **Note:** "
     */
    protected static function inline( string $text, string $type ): string
    {
        return self::blocks( $text, fn( $part ) => self::EMPHASIS_START . $type . $part . self::EMPHASIS_END . $type );
    }


    /**
     * Converts the HTML lists into Markdown lists, nested lists are indented below their list item.
     *
     * The innermost lists are converted first, so the Markdown of nested lists is part of the item of the outer list.
     */
    protected static function lists( string $text ): string
    {
        $text = self::replace( '/<\/li>\s*<li\b/is', '</li><li', $text );
        $pattern = '/<(ul|ol)\b(' . self::ATTRS . ')>([^<]*+(?:<(?!\/?(?:ul|ol)\b)[^<]*+)*+)<\/\1>/is';
        $depth = 0;

        while( ( $result = self::replace( $pattern, function( $m ) {
            $num = strtolower( $m[1] ) === 'ol' ? (int) ( preg_match( '/\bstart=["\']?(-?\d+)/i', $m[2], $start ) ? $start[1] : 1 ) : null;
            $lines = [];

            // the closing tags of list items are optional, an item ends at the next one or the end of the list and
            // the text before the first item isn't part of the list
            $items = array_slice( preg_split( '/<li\b' . self::ATTRS . '>/i', $m[3] ) ?: [], 1 );

            foreach( $items as $item )
            {
                $marker = $num !== null ? $num++ . '. ' : '- ';
                // paragraphs and divisions within the item are separated by blank lines
                $item = self::replace( '/<\/li>.*$/is', '', self::replace( '/<\/?(?:p|div)\b' . self::ATTRS . '>/i', "\n" . self::PARA . "\n", $item ) );
                $parts = array_map( 'trim', explode( "\n", strip_tags( $item, '<strong><b><em><i><del><s><a><code>' ) ) );
                $first = true;
                $para = false;

                // text and nested lists after the first line belong to the item and are indented by the width of the marker
                foreach( $parts as $line )
                {
                    if( $line === '' || $line === self::PARA ) {
                        $para = $para || $line === self::PARA;
                        continue;
                    }

                    // the blank lines are marked until the outermost list is converted, so outer lists keep them
                    if( !$first && $para ) {
                        $lines[] = self::PARA;
                    }

                    $lines[] = ( $first ? $marker : str_repeat( self::INDENT, strlen( $marker ) ) ) . $line;
                    $first = $para = false;
                }

                if( $first ) {
                    $lines[] = $marker;
                }
            }

            // text after a nested list within the same item would continue its last item without a blank line
            return "\n" . implode( "\n", $lines ) . "\n" . self::PARA . "\n";
        }, $text ) ) !== $text ) {
            $text = $result;

            // deeper nesting isn't readable and would grow the text and the time quadratically, so the outer lists
            // are removed but the text of their items is kept
            if( ++$depth >= self::LIST_DEPTH )
            {
                $text = self::replace( '/<\/?(?:ul|ol|li)\b' . self::ATTRS . '>/i', "\n", $text );
                break;
            }
        }

        return str_replace( self::PARA, '', $text );
    }


    /**
     * Replaces the matches of the pattern ending with one of the closing tags like replace().
     *
     * Only the text up to the last closing tag is searched because the matches end there, so opening tags without
     * closing tag after them don't scan the rest of the text for it again and again.
     *
     * @param string $pattern Regular expression whose matches end with one of the closing tags, case insensitive
     * @param string|\Closure $replace Replacement or callback for the matches
     * @param string $text Text to replace in
     * @param array<int, string> $tags Closing tags like "</code>"
     * @return string Text with the matches replaced or the unchanged text on failure
     */
    protected static function replaceClosed( string $pattern, string|\Closure $replace, string $text, array $tags ): string
    {
        $end = 0;

        foreach( $tags as $tag )
        {
            if( ( $pos = strripos( $text, $tag ) ) !== false ) {
                $end = max( $end, $pos + strlen( $tag ) );
            }
        }

        return self::replace( $pattern, $replace, substr( $text, 0, $end ) ) . substr( $text, $end );
    }


    /**
     * Replaces the matches of the pattern but keeps the text if PCRE fails, e.g. due to the backtrack limit.
     *
     * @param string|array<string> $pattern Regular expression or list of expressions
     * @param string|array<string>|\Closure $replace Replacement, list of replacements or callback for the matches
     * @param string $text Text to replace in
     * @return string Text with the matches replaced or the unchanged text on failure
     */
    protected static function replace( string|array $pattern, string|array|\Closure $replace, string $text ): string
    {
        $result = $replace instanceof \Closure
            ? preg_replace_callback( $pattern, $replace, $text )
            : preg_replace( $pattern, $replace, $text );

        return $result ?? $text;
    }
}
