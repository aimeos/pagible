<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;


/**
 * Applies the filters of the Drupal text formats which change the HTML structure and rewrites
 * the links to nodes, terms and files.
 */
class Filters
{
    /** @var array<string, array<int, string>> Enabled filters of Drupal's standard text formats used without config table */
    protected array $formats = [
        'plain_text' => ['filter_html_escape', 'filter_autop', 'filter_url'],
        'restricted_html' => ['filter_html', 'filter_autop', 'filter_url'],
    ];


    /**
     * @param Schema $schema Configuration of the Drupal database
     * @param Languages $languages Languages of the imported pages
     * @param Urls $urls URLs of the imported pages
     * @param Site $site URLs of the Drupal site
     * @param (\Closure(string): void)|null $warn Shows a warning, e.g. if a regular expression fails and the HTML is kept
     */
    public function __construct( protected Schema $schema, protected Languages $languages, protected Urls $urls, protected Site $site,
        protected ?\Closure $warn = null )
    {
    }


    /**
     * Applies the filters of the text format and rewrites the links to the URLs of the imported pages.
     *
     * @param string $text Text of the field
     * @param string $format Text format ID, e.g. "basic_html"
     * @param string $langcode Drupal language code of the content
     */
    public function apply( string $text, string $format, string $langcode ): string
    {
        return $this->rewriteLinks( $this->filterText( $text, $format ), $langcode );
    }


    /**
     * Wraps the text blocks separated by empty lines in paragraphs and converts the other line breaks like Drupal's
     * _filter_autop(), comments and the content of pre, script, style, object, iframe, drupal-media and svg tags stay unchanged.
     */
    protected function autop( string $html ): string
    {
        // the text is kept unchanged instead of being lost if the regular expression fails
        if( ( $chunks = preg_split( '@(<!--.*?-->|</?(?:pre|script|style|object|iframe|drupal-media|svg|!--)[^>]*>)@i', $html, -1, PREG_SPLIT_DELIM_CAPTURE ) ) === false ) {
            return $this->replaced( null, $html, 'add the paragraphs' );
        }

        $ignore = '';
        $output = '';

        foreach( $chunks as $idx => $chunk )
        {
            if( $idx % 2 )
            {
                // the content is skipped until the closing tag matching the opening one, nested tags are ignored
                if( !str_starts_with( $chunk, '<!--' ) && preg_match( '#^<(/?)([^\s/>]*)#', $chunk, $m ) )
                {
                    if( $ignore === '' && $m[1] === '' ) {
                        $ignore = strtolower( $m[2] );
                    } elseif( $m[1] === '/' && $ignore === strtolower( $m[2] ) ) {
                        $ignore = '';
                    }
                }
            }
            elseif( $ignore === '' && ( $chunk = $this->paragraphs( $chunk ) ) === null )
            {
                return $this->replaced( null, $html, 'add the paragraphs' );
            }

            $output .= $chunk;
        }

        return $output;
    }


    /**
     * Returns the tags allowed by the filter_html filter of the Drupal text format.
     *
     * @param string $format Text format ID, e.g. "basic_html"
     * @return string Allowed tags with attributes, e.g. "<a href> <em>"
     */
    protected function allowedHtml( string $format ): string
    {
        $filters = (array) ( $this->schema->config( 'filter.format.' . $format )['filters'] ?? [] );
        $settings = (array) ( ( (array) ( $filters['filter_html'] ?? [] ) )['settings'] ?? [] );
        $allowed = $settings['allowed_html'] ?? '';

        return is_string( $allowed ) ? $allowed : '';
    }


    /**
     * Returns the enabled filters of the Drupal text format.
     *
     * @param string $format Text format ID, e.g. "basic_html"
     * @return array<int, string> Filter IDs
     */
    protected function filters( string $format ): array
    {
        if( !( $config = $this->schema->config( 'filter.format.' . $format ) ) ) {
            return $this->formats[$format] ?? [];
        }

        $filters = array_filter( (array) ( $config['filters'] ?? [] ), fn( $filter ) => !empty( ( (array) $filter )['status'] ) );

        return array_map( 'strval', array_keys( $filters ) );
    }


    /**
     * Applies the filters of the Drupal text format which change the HTML structure.
     *
     * Supports filter_html_escape, the iframes of filter_html, filter_autop and filter_url, the captions of filter_caption
     * are added when the HTML is split into content elements.
     *
     * @param string $text Text of the field
     * @param string $format Text format ID, e.g. "basic_html"
     */
    protected function filterText( string $text, string $format ): string
    {
        $filters = $this->filters( $format );
        $text = str_replace( "\r\n", "\n", trim( $text ) );

        if( in_array( 'filter_html_escape', $filters, true ) ) {
            $text = e( $text );
        }

        // iframes are created again from their URLs, so they are removed like by Drupal if the text format doesn't allow them
        if( in_array( 'filter_html', $filters, true ) && !preg_match( '/<iframe[\s>]/i', $this->allowedHtml( $format ) ) ) {
            $text = $this->replaced( preg_replace( '#</?iframe\b[^>]*>#i', '', $text ), $text, 'remove the iframes' );
        }

        if( in_array( 'filter_autop', $filters, true ) ) {
            $text = $this->autop( $text );
        }

        if( in_array( 'filter_url', $filters, true ) ) {
            $text = $this->linkifyHtml( $text );
        }

        return $text;
    }


    /**
     * Adds the paragraphs and line breaks to a part of the text outside of comments and pre, script, etc. tags.
     *
     * @return string|null Text with paragraphs or NULL if a regular expression failed
     */
    protected function paragraphs( string $text ): ?string
    {
        $block = '(?:table|thead|tfoot|caption|col|colgroup|tbody|tr|td|th|div|dl|dd|dt|ul|ol|li|pre|select|option|form|map|area|blockquote|address|math|input|p|h[1-6]|fieldset|legend|hr|article|aside|details|figcaption|figure|footer|header|hgroup|menu|nav|section|summary)';

        // block tags are separated by empty lines from the text so the text blocks become paragraphs
        $spaced = [
            '|<br />\s*<br />|' => "\n\n",
            '!(<' . $block . '[^>]*>)!' => "\n$1",
            '!(</' . $block . '>)!' => "$1\n\n",
            "/\n\n+/" => "\n\n",
            '/^\n|\n\s*\n$/' => '',
        ];
        // paragraphs around block tags are removed and single line breaks outside of block tags become <br />
        $cleaned = [
            '|<p>(<li.+?)</p>|' => '$1',
            '|<p><blockquote([^>]*)>|i' => '<blockquote$1><p>',
            '|</blockquote></p>|' => '</p></blockquote>',
            '|<p>\s*</p>\n?|' => '',
            '!<p>\s*(</?' . $block . '[^>]*>)!' => '$1',
            '!(</?' . $block . '[^>]*>)\s*</p>!' => '$1',
            '|(?<!<br />)\s*\n|' => "<br />\n",
            '!(</?' . $block . '[^>]*>)\s*<br />!' => '$1',
            '!<br />(\s*</?(?:p|li|div|dl|dd|dt|th|pre|td|ul|ol)>)!' => '$1',
            '/&([^#])(?![A-Za-z0-9]{1,8};)/' => '&amp;$1',
        ];

        if( ( $text = preg_replace( '|\n*$|', '', $text ) ) === null
            || ( $text = preg_replace( array_keys( $spaced ), array_values( $spaced ), $text . "\n\n" ) ) === null
            || ( $text = preg_replace( '/\n\s*\n\n?(.)/', "</p>\n<p>$1", $text ) ) === null
        ) {
            return null;
        }

        return preg_replace( array_keys( $cleaned ), array_values( $cleaned ), '<p>' . $text . "</p>\n" );
    }


    /**
     * Converts URLs and e-mail addresses in escaped text to links like Drupal's filter_url.
     */
    protected function linkify( string $text ): string
    {
        $pattern = '/(?<![\w@\/.])(?:((?:https?|ftp):\/\/|www\.)(?:(?!&quot;|&#039;|&lt;|&gt;)[^\s<>"])+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+)/i';

        return $this->replaced( preg_replace_callback( $pattern, function( $m ) {
            $url = $m[0];
            $trail = '';

            // trailing punctuation and unbalanced closing brackets are not part of the URL
            while( preg_match( '/[.,;:!?\)\]]$/', $url ) && !( str_ends_with( $url, ')' ) && substr_count( $url, '(' ) >= substr_count( $url, ')' ) ) ) {
                $trail = substr( $url, -1 ) . $trail;
                $url = substr( $url, 0, -1 );
            }

            // the text is already escaped, so "&amp;" in the URL stays escaped in the href and link text
            $href = match( true ) {
                !empty( $m[1] ) && strtolower( $m[1] ) === 'www.' => 'http://' . $url,
                !empty( $m[1] ) => $url,
                default => 'mailto:' . $url,
            };

            return '<a href="' . $href . '">' . $url . '</a>' . $trail;
        }, $text ), $text, 'convert the URLs to links' );
    }


    /**
     * Converts URLs and e-mail addresses in the text of HTML to links, except in links and code.
     */
    protected function linkifyHtml( string $html ): string
    {
        if( ( $parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE ) ) === false ) {
            return $this->replaced( null, $html, 'convert the URLs to links' );
        }

        $skip = 0;

        foreach( $parts as $idx => $part )
        {
            if( preg_match( '/^<(\/?)(a|code|pre|script|style)\b/i', $part, $m ) ) {
                $skip = max( 0, $skip + ( $m[1] === '/' ? -1 : 1 ) );
            } elseif( $skip === 0 && !str_starts_with( $part, '<' ) ) {
                $parts[$idx] = $this->linkify( $part );
            }
        }

        return implode( '', $parts );
    }


    /**
     * Replaces links to "/node/{nid}" by the URLs of the imported pages, links to "/taxonomy/term/{tid}" by
     * the URLs of the terms and links to files by their URLs.
     *
     * Supports links with the site URL (also with another scheme or host name like "www."), the path
     * of subdirectory installations and language prefixes, e.g. "https://example.com/drupal/de/node/42".
     * Links to files become absolute URLs of the Drupal site which keep working on the new domain.
     * Other links and links to nodes which aren't imported stay unchanged.
     *
     * @param string $html HTML with links
     * @param string $langcode Drupal language code of the content
     */
    protected function rewriteLinks( string $html, string $langcode ): string
    {
        $prefixes = array_filter( $this->languages->prefixes() );
        $basePath = rtrim( (string) parse_url( $this->site->base(), PHP_URL_PATH ), '/' );

        return $this->replaced( preg_replace_callback( '/(\shref\s*=\s*)(["\'])(.*?)\2/is', function( $m ) use ( $prefixes, $basePath, $langcode ) {
            $href = $orig = html_entity_decode( $m[3], ENT_QUOTES, 'UTF-8' );
            $local = true;

            if( preg_match( '#^(?:https?:)?//([^/?\#]+)(.*)$#is', $href, $parts ) )
            {
                if( !$this->site->host( $parts[1] ) ) {
                    return $m[0];
                }

                // root-relative links only work for links to the domain of the content itself
                $local = $this->site->host( $parts[1], $this->languages->language( $langcode )['domain'] ?? '' );
                $href = '/' . ltrim( $parts[2], '/' );
            }

            if( !str_starts_with( $href, '/' ) ) {
                return $m[0];
            }

            if( $basePath !== '' && ( $href === $basePath || str_starts_with( $href, $basePath . '/' ) ) ) {
                $href = '/' . ltrim( substr( $href, strlen( $basePath ) ), '/' );
            }

            if( $this->site->isFile( $href ) ) {
                return ( $base = $this->site->base() ) && $base . $href !== $orig ? $m[1] . $m[2] . e( $base . $href ) . $m[2] : $m[0];
            }

            if( !$local ) {
                return $m[0];
            }

            if( !preg_match( '#^/(?:([^/?\#]+)/)?(node|taxonomy/term)/(\d+)(?=[?\#]|$)(.*)$#is', $href, $node ) || $node[1] !== '' && !in_array( $node[1], $prefixes, true ) ) {
                return $m[0];
            }

            $langcode = $node[1] !== '' ? (string) array_search( $node[1], $prefixes, true ) : $langcode;
            $path = $node[2] === 'node' ? $this->urls->node( (int) $node[3], $langcode ) : $this->urls->term( (int) $node[3], $langcode );

            return $path ? $m[1] . $m[2] . e( $path . $node[4] ) . $m[2] : $m[0];
        }, $html ), $html, 'rewrite the links' );
    }


    /**
     * Returns the replaced HTML or the original one if the regular expression failed, e.g. by the backtrack limit.
     *
     * @param string|null $result Result of preg_replace() or preg_replace_callback(), NULL on failure
     * @param string $html Original HTML which is kept if the regular expression failed
     * @param string $action What the regular expression does for the warning, e.g. "rewrite the links"
     */
    protected function replaced( ?string $result, string $html, string $action ): string
    {
        if( $result === null && $this->warn ) {
            ( $this->warn )( "  Failed to {$action} of a text, kept it unchanged: " . preg_last_error_msg() );
        }

        return $result ?? $html;
    }
}
