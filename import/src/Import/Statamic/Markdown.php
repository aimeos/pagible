<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Html;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\MarkdownConverter;


/**
 * Converts the Markdown of Statamic Markdown fields using their settings.
 *
 * @phpstan-import-type ContentElements from Elements
 * @phpstan-import-type TextField from Blueprints
 */
class Markdown
{
    /** Regular expression matching HTML starting with a block tag, which is converted by the HTML converter */
    protected const BLOCK_HTML_PATTERN = '/^<(?:p|div|h[1-6]|ul|ol|dl|table|figure|blockquote|pre|section|article|img|iframe|hr)\b/i';

    /** Regular expression matching footnotes, attributes and description lists of Statamic Markdown which aren't GitHub flavored Markdown */
    protected const EXTENDED_PATTERN = '/\[\^[^\]\s]+\]|\{:?[ \t]*(?:[.#][\w-]|[\w-]+=)[^}\n]*\}|^[^\s:][^\n]*\n(?:[ \t]*\n)?:[ \t]+\S/m';

    /** Regular expression matching Markdown images, which are imported as files by the HTML converter */
    protected const IMAGE_MD_PATTERN = '/!\[[^\]\n]*\]\(/';

    /** Regular expression matching an HTML tag, autolinks like <https://...> aren't HTML tags */
    public const TAG_PATTERN = '/<[a-z][a-z0-9-]*(?:[\s\/][^>]*)?>/i';

    /**
     * Regular expressions matching the start of the HTML blocks in Markdown and their end, empty if they end at a blank line.
     *
     * @see https://spec.commonmark.org/0.31.2/#html-blocks
     */
    protected const HTML_BLOCKS = [
        '/^ {0,3}<(?:script|pre|style|textarea)(?:\s|>|$)/i' => '/<\/(?:script|pre|style|textarea)>/i',
        '/^ {0,3}<!--/' => '/-->/',
        '/^ {0,3}<\?/' => '/\?>/',
        '/^ {0,3}<!\[CDATA\[/' => '/\]\]>/',
        '/^ {0,3}<![a-z]/i' => '/>/',
        '/^ {0,3}<\/?(?:address|article|aside|base|basefont|blockquote|body|caption|center|col|colgroup|dd|details|dialog|dir|div|dl|dt|fieldset|figcaption|figure|footer|form|frame|frameset|h[1-6]|head|header|hr|html|iframe|legend|li|link|main|menu|menuitem|nav|noframes|ol|optgroup|option|p|param|search|section|summary|table|tbody|td|tfoot|th|thead|title|tr|track|ul)(?:\s|\/?>|$)/i' => '',
    ];

    /** Regular expression matching the label of a link reference definition including the colon */
    protected const LABEL = '\[(?:\\\\.|[^\\\\\]])++\]:';

    /** Regular expression matching an URI or e-mail autolink like <https://...> or <a@b.example> */
    protected const AUTOLINK_PATTERN = '/^<(?:[a-z][a-z0-9.+-]{1,31}:[^\s<>]*|[\w.!#$%&\'*+\/=?^`{|}~-]+@[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*)>$/i';

    /**
     * Regular expression matching the lines without indentation which start another block and end a paragraph, i.e.
     * blockquotes, headings, list items, fences, thematic breaks and setext heading underlines. Only list items with
     * text and ordered ones starting at 1 can interrupt a paragraph, see blockStart()
     */
    protected const BLOCK_START_PATTERN = '/^(?:>|#{1,6}(?:\s|$)|(?:[-+*]|1[.)])\s+\S|`{3,}|~{3,}|([-*_])(?:[ \t]*\1){2,}[ \t]*$|=+[ \t]*$|-+[ \t]*$)/';

    /** Maximum nesting depth of Markdown blocks like blockquotes and lists, deeper ones are rendered as text because they take superlinear time */
    protected const MAX_NESTING = 25;

    /** Regular expression matching a line with a single open or closing tag, which starts an HTML block if it doesn't continue a paragraph */
    protected const HTML_LINE_PATTERN = '/^ {0,3}(?:<[a-z][a-z0-9-]*(?:\s+[a-z_:][\w.:-]*(?:\s*=\s*(?:[^\s"\'=<>`]+|\'[^\']*\'|"[^"]*"))?)*\s*\/?>|<\/[a-z][a-z0-9-]*\s*>)\s*$/i';

    /** @var array<int|string, MarkdownConverter> Converters with the Statamic extensions by their settings, reused because building them is expensive */
    protected static array $converters = [];

    /** @var array<string, GithubFlavoredMarkdownConverter> GitHub flavored Markdown converters by their options, reused because building them is expensive */
    protected static array $gfm = [];


    /**
     * Applies the line break, link and HTML settings of Statamic Markdown fields to the Markdown text.
     *
     * Statamic converts single line breaks into line breaks (automatic_line_breaks) and doesn't link URLs
     * (automatic_links) by default while Pagible renders single line breaks as spaces and links URLs. Code
     * blocks, HTML blocks, code spans, HTML tags and autolinks like <https://...> are left as they are. HTML
     * of fields escaping markup (escape_markup) is escaped and shown as text.
     *
     * @param string $text Markdown text
     * @param bool $breaks If single line breaks become line breaks
     * @param bool $links If URLs and e-mail addresses are linked automatically
     * @param bool $escape If HTML is shown as text
     * @return string Markdown text
     */
    public static function convert( string $text, bool $breaks, bool $links, bool $escape = false ): string
    {
        $source = $lines = explode( "\n", str_replace( ["\r\n", "\r"], "\n", $text ) );
        // lines ending paragraphs and backtick runs of all lines to find closing backticks in the rest of the paragraph, see spans()
        $fence = $end = $span = $para = $spans = null;
        $code = $list = false;
        // indentation of the content of the current list item and of the opening fence of the code block
        $indent = $fenceIndent = 0;
        // first line of the current paragraph, offset of the line in the paragraph and the last line of a paragraph
        $first = $offset = $last = -1;
        // if the line can start a reference definition, the previous line is the label of one or ends the paragraph, the blockquote
        // level of the previous line, the length of the blockquote markers and the content after them
        $defs = $pending = $stop = false;
        $depth = $quote = 0;
        $content = '';
        $count = count( $lines );

        foreach( $lines as $idx => $line )
        {
            // backticks of a code span continuing in this line, other blocks than paragraphs end code spans
            $block = static::blockStart( $line, $list ? $indent : null );
            [$open, $span] = [$block ? null : $span, null];
            $blank = trim( $line ) === '';
            $start = $idx === 0 || trim( $lines[$idx - 1] ) === '';

            if( $fence !== null )
            {
                if( preg_match( '/^( *)(`{3,}|~{3,})\s*$/', $line, $match ) && strlen( $match[1] ) <= $fenceIndent + 3
                    && $match[2][0] === $fence[0] && strlen( $match[2] ) >= strlen( $fence )
                ) {
                    $fence = null;
                }
                continue;
            }

            // HTML blocks end at their end condition or at a blank line
            if( $end !== null )
            {
                if( $end === '' ? $blank : preg_match( $end, $line ) ) {
                    $end = null;
                }
                continue;
            }

            // fences of list items are indented like the content of the item, the info string of backtick fences
            // contains no backticks, so lines like "```code```" are code spans
            if( preg_match( '/^( *)(`{3,}|~{3,})(.*)$/', $line, $match ) && strlen( $match[1] ) <= ( $list ? $indent : 0 ) + 3
                && ( $match[2][0] === '~' || !str_contains( $match[3], '`' ) )
            ) {
                [$fence, $fenceIndent] = [$match[2], $list ? $indent : 0];
                continue;
            }

            // indented code blocks follow a blank line or another code line and are indented more than the content of list items
            $code = !$blank && strlen( str_replace( "\t", '    ', (string) preg_replace( '/^(\s*).*$/s', '$1', $line ) ) ) >= ( $list ? $indent : 0 ) + 4 && ( $code || $start );

            if( $blank || $code ) {
                continue;
            }

            if( !$escape && ( $end = static::htmlBlock( $line, $start ) ) !== null )
            {
                if( $end !== '' && preg_match( $end, $line ) ) {
                    $end = null;
                }
                continue;
            }

            if( preg_match( '/^(\s*)(?:[-+*]|\d+[.)])(\s+)/', $line, $match ) ) {
                [$list, $indent] = [true, strlen( $match[0] )];
            } elseif( preg_match( '/^\S/', $line ) ) {
                [$list, $indent] = [false, 0];
            }

            // link reference definitions can't interrupt a paragraph but can follow other definitions, also in blockquotes,
            // whose lines start a new paragraph after another block or a deeper level and continue it otherwise
            if( $escape )
            {
                $quote = strlen( (string) preg_replace( '/^((?: {0,3}>[ \t]?)*).*$/s', '$1', $line ) );
                $level = substr_count( substr( $line, 0, $quote ), '>' );
                $continued = !$start && $last === $idx - 1 && !$stop && ( $level > 0 ? $depth > 0 && $level <= $depth : !$block );
                [$defs, $pending] = $continued ? [$defs, $pending] : [true, false];
                $content = substr( $line, $quote );
                $depth = $level;
                // blank blockquote lines, headings, thematic breaks and setext underlines end the paragraph
                $stop = (bool) preg_match( '/^(?:\s*$| {0,3}(?:#{1,6}(?:\s|$)|([-*_])(?:[ \t]*\1){2,}[ \t]*$|=+[ \t]*$|-+[ \t]*$))/', $content );
            }

            // the link texts of a paragraph are found once for all lines, lines after the paragraph found then start a new one
            if( $start || $block || $last !== $idx - 1 || $idx > ( $para['end'] ?? $idx ) ) {
                [$para, $first, $offset] = [null, $idx, 0];
            } else {
                $offset += strlen( $source[$idx - 1] ) + 1;
            }
            $last = $idx;

            if( !$links || $escape )
            {
                // code spans, HTML tags and autolinks aren't escaped, HTML is escaped if markup is escaped, also the
                // start of tags spanning several lines and comments, which are no tags within the line
                $unlinked = function( string $text ) use ( $links, $escape ) : string {
                    $text = $escape ? static::escapeHtml( $text ) : $text;
                    return $links ? $text : Bard::unlink( $text );
                };
                $md = '';
                $pos = 0;
                // position after the label of a definition at the start of the line, see $defs
                $labelEnd = $escape && $defs && preg_match( '/^ {0,3}' . static::LABEL . '\s*/', $content, $found ) ? $quote + strlen( $found[0] ) : -1;

                // code spans can continue in the following lines of the paragraph until the closing backticks
                if( $open !== null )
                {
                    if( preg_match( '/(?<!`)' . $open . '(?!`)/', $line, $close, PREG_OFFSET_CAPTURE ) ) {
                        $pos = $close[0][1] + strlen( $open );
                    } else {
                        [$pos, $span] = [strlen( $line ), $open];
                    }

                    $md = substr( $line, 0, $pos );
                }

                while( preg_match( '/(?<!`)`+(?!`)|<[^>\\n]*>/', $line, $found, PREG_OFFSET_CAPTURE, $pos ) )
                {
                    [$match, $at] = $found[0];
                    // tags escaped by a backslash before are text already
                    $before = substr( $line, $pos, $at - $pos );

                    if( $match[0] === '`' )
                    {
                        // backticks without closing ones in the line or the rest of the paragraph are text
                        if( preg_match( '/(?<!`)' . $match . '(?!`)/', $line, $close, PREG_OFFSET_CAPTURE, $at + strlen( $match ) ) ) {
                            $match = substr( $line, $at, $close[0][1] + strlen( $match ) - $at );
                        } elseif( static::closes( $spans ??= static::spans( $source ), $idx + 1, strlen( $match ), $list ? $indent : 0 ) ) {
                            [$span, $match] = [$match, substr( $line, $at )];
                        }
                    }

                    // angle brackets after the link text and "(" or the label of a reference definition enclose the link
                    // destination, also at the start of the line after them. Link texts can span several lines of the
                    // paragraph, brackets escaped by a backslash or in code spans don't start or end a link text and titles
                    // can contain escaped quotes or parentheses. Only an optional title and the closing parenthesis or the
                    // end of the line of the definition can follow the destination, otherwise it's a tag. The label must be
                    // at the start of a paragraph or after other definitions, see $defs
                    $multi = $pos === 0 && trim( substr( $line, $quote, $at - $quote ) ) === '';
                    $rest = substr( $line, $at + strlen( $match ) );
                    $title = '(?:\s+(?:"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|\((?:\\\\.|[^()\\\\])*\)))?\s*';
                    $html = $escape && $match[0] === '<' && strspn( strrev( $before ), '\\' ) % 2 === 0 && !preg_match( static::AUTOLINK_PATTERN, $match )
                        && !( static::linkText( $para ??= static::linkTexts( $source, $first, $idx, $list ? $indent : null ), $offset + $at )
                            && preg_match( '/^' . $title . '\)/', $rest . "\n" . ( $lines[$idx + 1] ?? '' ) )
                            || ( $multi ? $pending : $at === $labelEnd )
                                && preg_match( '/^' . $title . '$/D', $rest ) );
                    $md .= $unlinked( $before ) . ( $html ? static::escapeHtml( $match ) : $match );
                    $pos = $at + strlen( $match );
                }

                $line = $md . $unlinked( substr( $line, $pos ) );
            }

            // the next line can start a definition if this line is a definition or the label of one
            if( $escape )
            {
                $dest = '(?:<(?:\\\\.|[^<>\\n\\\\])*+>|[^\s<]\S*+)';
                $title = '(?:\s+(?:"(?:\\\\.|[^"\\\\])*+"|\'(?:\\\\.|[^\'\\\\])*+\'|\((?:\\\\.|[^()\\\\])*+\)))?\s*';
                $label = $defs && !$pending && preg_match( '/^ {0,3}' . static::LABEL . '\s*$/D', $content );
                $defs = $pending ? (bool) preg_match( '/^\s*' . $dest . $title . '$/D', $content )
                    : $label || $defs && preg_match( '/^ {0,3}' . static::LABEL . '\s*' . $dest . $title . '$/D', $content );
                $pending = $label;
            }

            // line breaks within code spans are spaces
            if( $breaks && $span === null && $idx + 1 < $count && trim( $lines[$idx + 1] ) !== '' && !preg_match( '/(?: {2}|\\\\)$/', $line ) ) {
                $line .= '  ';
            }

            $lines[$idx] = $line;
        }

        return implode( "\n", $lines );
    }


    /**
     * Returns the positions of the closing brackets of link texts in the text
     *
     * Brackets escaped by a backslash or in code spans don't start or end link texts and nested ones must be balanced.
     * Code spans end at the next run of the same number of backticks like in convert(), backticks without one are text.
     *
     * @param string $text Text to scan
     * @return array<int, bool> Positions of the closing brackets as keys
     */
    protected static function brackets( string $text ): array
    {
        $len = strlen( $text );
        $closed = $open = $runs = $next = [];

        // positions of the backtick runs by their length, each list is passed once from the start
        preg_match_all( '/`+/', $text, $matches, PREG_OFFSET_CAPTURE );

        foreach( $matches[0] as [$run, $at] ) {
            $runs[strlen( $run )][] = $at;
        }

        for( $i = strcspn( $text, '[]\\`' ); $i < $len; $i += 1 + strcspn( $text, '[]\\`', $i + 1 ) )
        {
            if( $text[$i] === '`' )
            {
                $num = strspn( $text, '`', $i );
                $k = $next[$num] ?? 0;

                while( ( $runs[$num][$k] ?? $len ) <= $i ) {
                    $k++;
                }

                // skips the code span up to the end of the closing backticks or the backticks without closing ones
                $i = ( $runs[$num][$next[$num] = $k] ?? $i ) + $num - 1;
            }
            elseif( $text[$i] === '\\' )
            {
                // backslashes don't escape backticks in convert()
                $i += (int) ( ( $text[$i + 1] ?? '`' ) !== '`' );
            }
            elseif( $text[$i] === '[' )
            {
                $open[] = $i;
            }
            elseif( array_pop( $open ) !== null )
            {
                $closed[$i] = true;
            }
        }

        return $closed;
    }


    /**
     * Returns the lines of the paragraph and the closing brackets of its link texts.
     *
     * @param array<int, string> $lines Lines of the Markdown text
     * @param int $first Index of the first line of the paragraph
     * @param int $idx Index of the current line, the paragraph continues after it until its end
     * @param int|null $indent Indentation of the content of the list item containing the paragraph, NULL outside of lists
     * @return array{text: string, closed: array<int, bool>, end: int} Paragraph, positions of the closing brackets in it and the index of its last line
     */
    protected static function linkTexts( array $lines, int $first, int $idx, ?int $indent ): array
    {
        $rest = static::paragraph( $lines, $idx + 1, $indent );
        $text = implode( "\n", array_slice( $lines, $first, $idx - $first + 1 ) ) . "\n" . $rest;

        return ['text' => $text, 'closed' => static::brackets( $text ), 'end' => $idx + substr_count( $rest, "\n" )];
    }


    /**
     * Tests if the text before the position ends with a link text and the opening parenthesis of the link destination
     *
     * @param array{text: string, closed: array<int, bool>, end: int} $para Paragraph and the closing brackets of its link texts, see linkTexts()
     * @param int $pos Position of the link destination in the paragraph
     * @return bool TRUE if the text before ends with a link text followed by "(" and optional whitespace
     */
    protected static function linkText( array $para, int $pos ): bool
    {
        // only whitespace and at most one line break of the paragraph can be between "(" and the destination
        while( $pos > 0 && str_contains( " \t\n\r\v\f", $para['text'][$pos - 1] ) ) {
            $pos--;
        }

        return $pos >= 2 && substr_compare( $para['text'], '](', $pos - 2, 2 ) === 0 && isset( $para['closed'][$pos - 2] );
    }


    /**
     * Returns the lines of the paragraph starting at the given line, i.e. until the next blank line or block like a blockquote.
     *
     * @param array<int, string> $lines Lines of the Markdown text
     * @param int $idx Index of the first line
     * @param int|null $indent Indentation of the content of the list item containing the paragraph, NULL outside of lists
     * @return string Lines of the paragraph
     */
    protected static function paragraph( array $lines, int $idx, ?int $indent = null ): string
    {
        $text = '';

        for( $count = count( $lines ); $idx < $count && trim( $lines[$idx] ) !== '' && !static::blockStart( $lines[$idx], $indent ); $idx++ ) {
            $text .= $lines[$idx] . "\n";
        }

        return $text;
    }


    /**
     * Tests if the line starts another block and ends the paragraph before.
     *
     * Lines indented by four or more spaces more than the content are part of the paragraph. Within list items,
     * lines indented less than the content of the item end it, so all list items start another block there.
     *
     * @param string $line Line following the paragraph
     * @param int|null $indent Indentation of the content of the list item containing the paragraph, NULL outside of lists
     * @return bool TRUE if the line starts another block
     */
    protected static function blockStart( string $line, ?int $indent ): bool
    {
        return ( $min = static::blockIndent( $line ) ) !== null && $min <= ( $indent ?? 0 );
    }


    /**
     * Returns the lowest indentation of list item content for which the line starts another block and ends the paragraph before.
     *
     * Lines indented by four or more spaces more than the content are part of the paragraph. Within list items,
     * lines indented less than the content of the item end it, so all list items start another block there.
     * Outside of lists, lines start another block if they do for the indentation 0.
     *
     * @param string $line Line following the paragraph
     * @return int|null Lowest indentation for which the line starts another block or NULL if it never does
     */
    protected static function blockIndent( string $line ): ?int
    {
        $spaces = strlen( $ws = (string) preg_replace( '/^([ \t]*).*$/s', '$1', $line ) );
        $width = strlen( str_replace( "\t", '    ', $ws ) );
        $rest = substr( $line, $spaces );

        if( preg_match( static::BLOCK_START_PATTERN, $rest ) ) {
            return max( 0, $width - 3 );
        }

        return preg_match( '/^(?:[-+*]|\d{1,9}[.)])(?:[ \t]|$)/', $rest ) ? $width + 1 : null;
    }


    /**
     * Tests if a run of backticks with the given length follows in the rest of the paragraph.
     *
     * @param array{size: int, tree: array<int, int>, runs: array<int, array<int, int>>} $spans Lines ending paragraphs and backtick runs, see spans()
     * @param int $idx Index of the first line of the rest of the paragraph
     * @param int $len Number of backticks
     * @param int $indent Indentation of the content of the list item containing the paragraph, 0 outside of lists
     * @return bool TRUE if a run of exactly that many backticks follows before the paragraph ends
     */
    protected static function closes( array $spans, int $idx, int $len, int $indent ): bool
    {
        // first line with a run of that length at or after the given line
        $runs = $spans['runs'][$len] ?? [];
        [$lo, $hi] = [0, count( $runs )];

        while( $lo < $hi )
        {
            $mid = ( $lo + $hi ) >> 1;
            [$lo, $hi] = $runs[$mid] < $idx ? [$mid + 1, $hi] : [$lo, $mid];
        }

        if( !isset( $runs[$lo] ) ) {
            return false;
        }

        // the paragraph continues up to that line if none of the lines before or the line itself ends it
        $tree = $spans['tree'];
        $min = PHP_INT_MAX;

        for( $l = $idx + $spans['size'], $r = $runs[$lo] + 1 + $spans['size']; $l < $r; $l >>= 1, $r >>= 1 )
        {
            if( $l & 1 ) {
                $min = min( $min, $tree[$l++] );
            }

            if( $r & 1 ) {
                $min = min( $min, $tree[--$r] );
            }
        }

        return $min > $indent;
    }


    /**
     * Returns the lines ending paragraphs and the backtick runs of all lines to find closing backticks of code spans.
     *
     * The lowest indentations for which the lines end a paragraph (see blockIndent(), blank lines always end it) are
     * stored in a segment tree for range minimum queries and the lines with backtick runs are listed by the run length,
     * so finding closing backticks in the rest of the paragraph doesn't scan the rest of the paragraph again for each run.
     *
     * @param array<int, string> $lines Lines of the Markdown text
     * @return array{size: int, tree: array<int, int>, runs: array<int, array<int, int>>} Number of lines, segment tree and line indexes by run length
     */
    protected static function spans( array $lines ): array
    {
        $size = count( $lines );
        $tree = array_fill( 0, 2 * $size, PHP_INT_MAX );
        $runs = [];

        foreach( array_values( $lines ) as $idx => $line )
        {
            $tree[$size + $idx] = trim( $line ) === '' ? 0 : static::blockIndent( $line ) ?? PHP_INT_MAX;

            preg_match_all( '/`+/', $line, $matches );

            foreach( array_unique( array_map( 'strlen', $matches[0] ) ) as $len ) {
                $runs[$len][] = $idx;
            }
        }

        for( $i = $size - 1; $i > 0; $i-- ) {
            $tree[$i] = min( $tree[2 * $i], $tree[2 * $i + 1] );
        }

        return ['size' => $size, 'tree' => $tree, 'runs' => $runs];
    }


    /**
     * Escapes the start of HTML tags, comments and processing instructions, so they are shown as text.
     *
     * Characters escaped by a backslash before aren't escaped again, "\\<" would become a backslash and a tag.
     *
     * @param string $text Markdown text like "a <b>x</b> \\<i>"
     * @return string Markdown text like "a \\<b>x\\</b> \\<i>"
     */
    protected static function escapeHtml( string $text ): string
    {
        return (string) preg_replace_callback( '/(\\\\*)<(?=[a-z\/!?])/i', fn( $m ) => strlen( $m[1] ) % 2 ? $m[0] : $m[1] . '\\<', $text );
    }


    /**
     * Converts a Markdown or HTML string into Pagible content elements.
     *
     * The text is converted by the HTML converter if it's HTML or must be converted to HTML, see toHtml(). The text
     * of Text and Textarea fields is plain text otherwise and Markdown fields use their settings from the blueprint.
     *
     * @param string $text Trimmed Markdown, HTML or plain text
     * @param TextField|null $settings Type and Markdown settings of the field or NULL if unknown
     * @param Html $html HTML converter
     * @return ContentElements
     */
    public static function elements( string $text, ?array $settings, Html $html ): array
    {
        if( ( $content = static::toHtml( $text, $settings ) ) !== null ) {
            return $html->elements( $content );
        }

        // Text and Textarea fields aren't Markdown, so Markdown characters in their text are escaped
        if( in_array( $settings['type'] ?? null, ['text', 'textarea'], true ) ) {
            return Elements::content( Elements::create( 'text', ['text' => static::plain( $text )] ) );
        }

        $text = static::convert( $text, breaks: $settings['breaks'] ?? true, links: $settings['links'] ?? false, escape: $settings['escape'] ?? false );

        return Elements::content( Elements::create( 'text', ['text' => $text] ) );
    }


    /**
     * Returns the HTML of the text if it must be converted and sanitized by the HTML converter.
     *
     * HTML starting with a block tag and Markdown with inline HTML are converted and sanitized by the HTML converter.
     * The text of Text and Textarea fields is plain text or HTML, Bard fields saving HTML contain HTML and Markdown
     * fields use their settings from the blueprint. Markdown using footnotes, attributes or description lists
     * which Pagible doesn't support, Markdown fields with smart punctuation and Markdown with images, whose
     * assets are imported as files by the HTML converter, are converted to HTML like Statamic.
     *
     * @param string $text Trimmed Markdown, HTML or plain text
     * @param TextField|null $settings Type and Markdown settings of the field or NULL if unknown
     * @return string|null HTML which must be sanitized or NULL if the text is plain text or Markdown
     */
    public static function toHtml( string $text, ?array $settings ): ?string
    {
        $escape = $settings['escape'] ?? false;

        if( static::isHtml( $text, $settings ) ) {
            return $text;
        }

        $tags = !$escape && preg_match( static::TAG_PATTERN, $text );

        if( in_array( $settings['type'] ?? null, ['text', 'textarea'], true ) ) {
            return $tags ? $text : null;
        }

        if( ( $settings['smart'] ?? false ) || preg_match( static::EXTENDED_PATTERN, $text ) || preg_match( static::IMAGE_MD_PATTERN, $text ) ) {
            return static::html( $text, $settings );
        }

        // Markdown with inline HTML is converted to HTML first so the HTML converter sanitizes it, unsafe links like
        // "javascript:" are removed like by html()
        return $tags ? static::gfm( static::convert( $text, breaks: $settings['breaks'] ?? true, links: $settings['links'] ?? false, escape: $escape ),
            ['html_input' => $escape ? 'escape' : 'allow', 'allow_unsafe_links' => false] ) : null;
    }


    /**
     * Converts Markdown to HTML like Str::markdown() of Laravel without extensions.
     *
     * The converters are reused for the same options because building their environment is expensive while
     * converting doesn't keep any state like link reference definitions between documents.
     *
     * @param string $text Markdown text
     * @param array<string, mixed> $options CommonMark configuration options
     * @return string HTML which must be sanitized
     */
    public static function gfm( string $text, array $options = [] ): string
    {
        $converter = static::$gfm[serialize( $options )] ??= static::gfmConverter( $options );
        return (string) $converter->convert( $text );
    }


    /**
     * Returns a new GitHub flavored Markdown converter like Str::markdown() of Laravel uses.
     *
     * @param array<string, mixed> $options CommonMark configuration options
     * @return GithubFlavoredMarkdownConverter Markdown converter
     */
    protected static function gfmConverter( array $options ): GithubFlavoredMarkdownConverter
    {
        return new GithubFlavoredMarkdownConverter( ['max_nesting_level' => static::MAX_NESTING] + $options );
    }


    /**
     * Tests if the text is HTML, i.e. saved by a Bard field or starting with a block tag in fields other than Markdown fields.
     *
     * @param string $text Trimmed Markdown, HTML or plain text
     * @param TextField|null $settings Type and Markdown settings of the field or NULL if unknown
     */
    public static function isHtml( string $text, ?array $settings ): bool
    {
        $type = $settings['type'] ?? null;
        return $type === 'bard' || $type !== 'markdown' && preg_match( static::BLOCK_HTML_PATTERN, $text );
    }


    /**
     * Returns the end condition of the HTML block starting with the line.
     *
     * @param string $line Markdown line
     * @param bool $start If the line doesn't continue a paragraph
     * @return string|null Regular expression matching the end of the block, empty if it ends at a blank line or NULL if the line doesn't start an HTML block
     */
    protected static function htmlBlock( string $line, bool $start ): ?string
    {
        foreach( static::HTML_BLOCKS as $pattern => $end )
        {
            if( preg_match( $pattern, $line ) ) {
                return $end;
            }
        }

        // lines with a single tag can't interrupt a paragraph
        return $start && preg_match( static::HTML_LINE_PATTERN, $line ) ? '' : null;
    }


    /**
     * Converts Markdown to HTML with the CommonMark extensions Statamic uses.
     *
     * @param string $text Markdown text
     * @param TextField|null $settings Type and Markdown settings of the field or NULL if unknown
     * @return string HTML which must be sanitized
     */
    public static function html( string $text, ?array $settings ): string
    {
        $escape = (bool) ( $settings['escape'] ?? false );
        $breaks = (bool) ( $settings['breaks'] ?? true );
        $links = (bool) ( $settings['links'] ?? false );
        $smart = (bool) ( $settings['smart'] ?? false );

        $converter = static::$converters[(int) $escape . (int) $breaks . (int) $links . (int) $smart] ??= static::converter( $escape, $breaks, $links, $smart );
        return (string) $converter->convert( $text );
    }


    /**
     * Returns a new converter with the CommonMark extensions Statamic uses.
     *
     * @param bool $escape If HTML is shown as text
     * @param bool $breaks If single line breaks become line breaks
     * @param bool $links If URLs and e-mail addresses are linked automatically
     * @param bool $smart If smart punctuation is used
     * @return MarkdownConverter Markdown converter
     */
    protected static function converter( bool $escape, bool $breaks, bool $links, bool $smart ): MarkdownConverter
    {
        $config = ['html_input' => $escape ? 'escape' : 'allow', 'allow_unsafe_links' => false, 'max_nesting_level' => static::MAX_NESTING];

        if( $breaks ) {
            $config['renderer'] = ['soft_break' => "<br />\n"];
        }

        $env = new Environment( $config );
        $env->addExtension( new Extension\CommonMark\CommonMarkCoreExtension() );
        $env->addExtension( new Extension\Table\TableExtension() );
        $env->addExtension( new Extension\Attributes\AttributesExtension() );
        $env->addExtension( new Extension\Strikethrough\StrikethroughExtension() );
        $env->addExtension( new Extension\DescriptionList\DescriptionListExtension() );
        $env->addExtension( new Extension\Footnote\FootnoteExtension() );
        $env->addExtension( new Extension\TaskList\TaskListExtension() );

        if( $links ) {
            $env->addExtension( new Extension\Autolink\AutolinkExtension() );
        }

        if( $smart ) {
            $env->addExtension( new Extension\SmartPunct\SmartPunctExtension() );
        }

        return new MarkdownConverter( $env );
    }


    /**
     * Returns the text converted from plain text to Markdown with escaped Markdown characters.
     *
     * @param string $text Plain text
     * @return string Markdown text
     */
    public static function plain( string $text ): string
    {
        // like a Bard paragraph with a single text node without marks
        return trim( Bard::escapeStarts( Bard::escape( trim( $text ) ) ) );
    }


    /**
     * Returns the Markdown text of a text field for quotes and callouts, which can't contain blocks.
     *
     * @param string $text Text of the field
     * @param TextField|null $settings Type and Markdown settings of the field or NULL if unknown
     * @return string Markdown text
     */
    public static function prepare( string $text, ?array $settings ): string
    {
        if( in_array( $settings['type'] ?? null, ['text', 'textarea'], true ) ) {
            return static::plain( $text );
        }

        return static::convert( trim( $text ), breaks: $settings['breaks'] ?? true, links: $settings['links'] ?? false, escape: $settings['escape'] ?? false );
    }
}
