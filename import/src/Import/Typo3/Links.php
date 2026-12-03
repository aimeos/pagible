<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Tags;


/**
 * Rewrites the HTML of TYPO3 content elements.
 *
 * Files referenced in the HTML are imported and links to TYPO3 pages are rewritten to their imported counterparts.
 */
class Links
{
    /**
     * Initializes the object.
     *
     * @param \Closure(string): ?array{id: string, url: string} $url Imports the TYPO3 file of the decoded URL and returns its file ID and new URL
     * @param \Closure(int, string, ?int): ?string $page Returns the URL of the TYPO3 page by UID (0 for the page whose content is imported) including the fragment
     *  in the TYPO3 language passed as third parameter (NULL for the language of the content) or NULL if it isn't imported
     * @param (\Closure(int): ?array{id: string, url: string})|null $file Imports the TYPO3 file by its sys_file UID and returns its file ID and new URL
     * @param string $pattern Regular expression matching the paths of the URLs of the TYPO3 files
     * @param (\Closure(int, string): ?array{id: string, url: string})|null $identifier Imports the TYPO3 file by its storage UID and identifier and returns its file ID and new URL
     * @param (\Closure(string): void)|null $warn Reports texts which are kept unchanged because rewriting them failed
     * @param (\Closure(string): bool)|null $local Tests if the decoded URL is one of the TYPO3 site, URLs of other hosts are kept unchanged
     */
    public function __construct( protected \Closure $url, protected \Closure $page, protected ?\Closure $file = null,
        protected string $pattern = '#(?:^|/)fileadmin/.+#i', protected ?\Closure $identifier = null, protected ?\Closure $warn = null,
        protected ?\Closure $local = null )
    {
    }


    /** @var array<int, string> IDs of the files imported while the HTML is rewritten */
    protected array $fileIds = [];


    /**
     * Imports the TYPO3 files referenced by HTML attributes and rewrites their URLs and the links to TYPO3 pages.
     *
     * @return array{html: string, fileIds: array<int, string>}
     */
    public function rewrite( string $html ): array
    {
        $this->fileIds = [];
        $html = $this->rewriteFileUids( $this->rewriteTypo3Links( $html ) );
        $html = $this->replaced( Rte::promoteLazyAttributes( $html ), $html, 'promote the lazy loaded sources' );

        // links to the content anchors of the same page like "#c123" point to the IDs of their elements
        $html = $this->replaced( preg_replace_callback( '/\bhref\s*=\s*(["\'])#(c\d+)\1/i', fn( array $matches ) => 'href=' . $matches[1] . '#' . Urls::fragment( $matches[2] ) . $matches[1], $html ), $html, 'rewrite the content anchors' );

        // the closures get the decoded URLs, the new URLs are encoded again
        $replace = function( string $url ): array {
            $url = Tags::decode( trim( $url ) );
            $path = parse_url( $url, PHP_URL_PATH );

            // external files with "/fileadmin/" in their path aren't removed if they can't be imported
            if( !is_string( $path ) || !preg_match( $this->pattern, $path ) || $this->local && !( $this->local )( $url ) ) {
                return ['url' => null, 'skipped' => false];
            }

            if( !( $file = ( $this->url )( $url ) ) ) {
                return ['url' => null, 'skipped' => true];
            }

            $this->fileIds[] = $file['id'];

            return ['url' => Tags::encode( $file['url'] ), 'skipped' => false];
        };

        // srcset candidates are parsed like by browsers, so commas in URLs like "data:" URIs don't separate them,
        // quotes are added because the rewritten candidates contain spaces
        $html = $this->replaced( $this->attributes( $html, ['srcset'], function( string $name, string $quote, string $value ) use ( $replace ): string {
            $candidates = [];
            $changed = false;
            $offset = 0;

            // the URL is a run of non-whitespace characters, trailing commas end the candidate without descriptors
            while( preg_match( '/\G[\s,]*+(\S++)/', $value, $match, 0, $offset ) )
            {
                $offset += strlen( $match[0] );
                $url = rtrim( $match[1], ',' );
                $descriptors = '';

                // descriptors end at the next comma outside of parentheses
                if( $url === $match[1] && preg_match( '/\G((?:[^,(]++|\([^)]*+\)?)*+),?/', $value, $descr, 0, $offset ) ) {
                    $offset += strlen( $descr[0] );
                    $descriptors = trim( $descr[1] );
                }

                $replacement = $replace( $url );

                if( $replacement['skipped'] ) {
                    $changed = true;
                    continue;
                }

                if( $replacement['url'] !== null ) {
                    $url = $replacement['url'];
                    $changed = true;
                }

                $candidates[] = $url . ( $descriptors !== '' ? ' ' . $descriptors : '' );
            }

            if( !$changed ) {
                return $name . '=' . $quote . $value . $quote;
            }

            $quote = $quote ?: '"';

            return $candidates ? $name . '=' . $quote . implode( ', ', $candidates ) . $quote : '';
        } ), $html, 'rewrite the image sources' );

        // only attributes of tags, not "data-href" attributes, "src=" in the text or in the values of other attributes
        $html = $this->replaced( $this->attributes( $html, ['src', 'href', 'poster', 'data-src'], function( string $name, string $quote, string $value ) use ( $replace ): string {
            $replacement = $replace( $value );
            return $replacement['skipped'] ? '' : $name . '=' . $quote . ( $replacement['url'] ?? $value ) . $quote;
        } ), $html, 'rewrite the file URLs' );

        // empty media placeholders are removed if their only source was rejected, linked text and videos with nested <source> elements stay
        // quoted attribute values may contain ">" like alt="a > b"
        $html = $this->replaced( preg_replace( '/<(?:img|source)\b(?!(?:[^>"\']|"[^"]*+"|\'[^\']*+\')*?\b(?:src|srcset)\s*=)(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>/is', '', $html ), $html, 'remove the empty media placeholders' );

        return ['html' => $html, 'fileIds' => array_values( array_unique( $this->fileIds ) )];
    }


    /**
     * Returns the URL of the first part of a TYPO3 link field like "t3://page?uid=5 _blank" or an empty string if it can't be resolved.
     *
     * Legacy notations like "5", "file:12" or "info@example.com" are resolved like TYPO3's LinkService does.
     */
    public function href( string $link ): string
    {
        if( ( $link = self::typolink( $link ) ) === '' ) {
            return '';
        }

        $html = $this->rewrite( '<a href="' . Tags::encode( $link ) . '">x</a>' )['html'];

        return preg_match( '/<a\s[^>]*href="([^"]*)"/i', $html, $match ) ? Tags::decode( $match[1] ) : '';
    }


    /**
     * Converts the first part of a TYPO3 link field in legacy notation to a t3://, mailto: or https:// URL.
     *
     * Page UIDs with optional page type and fragment like "5", "5,3" or "5#c3", file references like "file:12", e-mail
     * addresses, host names starting with "www." and paths to "fileadmin/" or "uploads/" are converted. Links with
     * other schemes than http, https, mailto, tel and t3, e.g. "javascript:", return an empty string. The language
     * of the additional parameters ("&L=1") is added to page links.
     *
     * @param string $value Value of the TYPO3 link field like "5 _blank - \"Title\""
     * @return string Converted URL or an empty string
     */
    public static function typolink( string $value ): string
    {
        $link = self::legacy( preg_split( '/\s+/', trim( $value ) )[0] ?? '' );

        // the language of the additional parameters, the fifth part like in "t3://page?uid=5 - - - &L=1", is added to page links
        if( str_starts_with( strtolower( $link ), 't3://page?' ) && ( $lang = self::language( $value ) ) !== null && !preg_match( '/[?&](?:L|_language)=/', $link ) )
        {
            $parts = explode( '#', $link, 2 );
            $link = $parts[0] . '&L=' . $lang . ( isset( $parts[1] ) ? '#' . $parts[1] : '' );
        }

        return $link;
    }


    /**
     * Returns the TYPO3 language UID of the additional parameters of the TYPO3 link field or NULL if there's none.
     *
     * @param string $value Value of the TYPO3 link field like "t3://page?uid=5 - - - &L=1"
     */
    protected static function language( string $value ): ?int
    {
        $tokens = array_values( array_filter( str_getcsv( trim( $value ), ' ', '"', '\\' ), fn( $token ) => $token !== '' ) );
        parse_str( ltrim( (string) ( $tokens[4] ?? '' ), '&' ), $params );
        $lang = $params['L'] ?? $params['_language'] ?? null;

        return is_scalar( $lang ) && preg_match( '/^\d+$/', (string) $lang ) ? (int) $lang : null;
    }


    /**
     * Converts the URL of a TYPO3 link field in legacy notation, see typolink().
     */
    protected static function legacy( string $link ): string
    {
        if( preg_match( '/^(\d+)(?:,\d+)?(?:#(.*))?$/', $link, $matches ) ) {
            return 't3://page?uid=' . $matches[1] . ( ( $matches[2] ?? '' ) !== '' ? '#' . $matches[2] : '' );
        }

        if( preg_match( '/^file:(\d+)$/i', $link, $matches ) ) {
            return 't3://file?uid=' . $matches[1];
        }

        if( preg_match( '#^(?:fileadmin|uploads)/#i', $link ) ) {
            return '/' . $link;
        }

        if( filter_var( $link, FILTER_VALIDATE_EMAIL ) ) {
            return 'mailto:' . $link;
        }

        if( preg_match( '#^www\.[\w-]+(?:\.[\w-]+)+#i', $link ) ) {
            return 'https://' . $link;
        }

        if( preg_match( '#^([a-z][a-z0-9+.-]*):#i', $link, $matches ) && !in_array( strtolower( $matches[1] ), ['http', 'https', 'mailto', 'tel', 't3'], true ) ) {
            return '';
        }

        return $link;
    }


    /**
     * Resolves a legacy TYPO3 link target such as "61#c381".
     */
    protected function resolveTypo3Target( string $target ): ?string
    {
        $link = self::typolink( $target );

        if( preg_match( '#^t3://#i', $link ) ) {
            return $this->rewriteTypo3Url( $link );
        }

        return preg_match( '#^(?:https?://|mailto:|tel:|/)#i', $link ) ? $link : null;
    }


    /**
     * Converts legacy TYPO3 link tags and t3:// page URLs to portable links.
     */
    protected function rewriteTypo3Links( string $html ): string
    {
        $html = $this->replaced( preg_replace_callback( '/<link\s+([^>]+)>(.*?)<\/link>/is', function( array $matches ): string {
            $tokens = array_values( array_filter( str_getcsv( trim( $matches[1] ), ' ', '"', '\\' ), fn( $value ) => $value !== '' ) );

            if( !( $url = isset( $tokens[0] ) ? $this->resolveTypo3Target( (string) $tokens[0] ) : null ) ) {
                return $matches[2];
            }

            $attributes = ' href="' . Tags::encode( $url ) . '"';

            if( in_array( $tokens[1] ?? '', ['_blank', '_self'], true ) ) {
                $attributes .= ' target="' . $tokens[1] . '"';
            }

            if( !empty( $tokens[2] ) && $tokens[2] !== '-' ) {
                $attributes .= ' class="' . Tags::encode( (string) $tokens[2] ) . '"';
            }

            if( !empty( $tokens[3] ) && $tokens[3] !== '-' ) {
                $attributes .= ' title="' . Tags::encode( (string) $tokens[3] ) . '"';
            }

            return '<a' . $attributes . '>' . $matches[2] . '</a>';
        }, $html ), $html, 'rewrite the legacy link tags' );

        // links to TYPO3 records which can't be resolved, e.g. t3://record?identifier=news&uid=1, are removed and their text is kept
        $html = $this->replaced( preg_replace_callback( '/<a\b([^>]*?)\bhref\s*=\s*(["\'])(t3:\/\/[^"\']*)\2([^>]*)>(.*?)<\/a>/is', function( array $matches ): string {
            if( !( $url = $this->rewriteTypo3Url( Tags::decode( $matches[3] ) ) ) ) {
                return $matches[5];
            }

            return '<a' . $matches[1] . 'href=' . $matches[2] . Tags::encode( $url ) . $matches[2] . $matches[4] . '>' . $matches[5] . '</a>';
        }, $html ), $html, 'rewrite the TYPO3 links' );

        return $this->replaced( preg_replace_callback( '/\bhref\s*=\s*(["\'])(t3:\/\/(?:page|file|url)\?.*?)\1/is', function( array $matches ): string {
            $url = $this->rewriteTypo3Url( Tags::decode( $matches[2] ) );
            return $url ? 'href=' . $matches[1] . Tags::encode( $url ) . $matches[1] : $matches[0];
        }, $html ), $html, 'rewrite the TYPO3 URLs' );
    }


    /**
     * Rewrites one t3://page, t3://file or t3://url URL if its target is part of the import.
     *
     * Other link types like t3://record or t3://folder can't be resolved and return NULL.
     */
    protected function rewriteTypo3Url( string $url ): ?string
    {
        if( !preg_match( '~^t3://(page|file|url)\?([^#]+)(?:#(.*))?$~i', trim( $url ), $matches ) ) {
            return null;
        }

        parse_str( Tags::decode( $matches[2] ), $query );

        if( strtolower( $matches[1] ) === 'url' ) {
            return is_string( $link = $query['url'] ?? null ) && preg_match( '#^(?:https?://|mailto:|tel:)#i', $link ) ? $link : null;
        }

        // links to the current page use "uid=current"
        $current = strtolower( $matches[1] ) === 'page' && ( $query['uid'] ?? null ) === 'current';
        $uid = $current ? 0 : (int) ( $query['uid'] ?? 0 );

        if( strtolower( $matches[1] ) === 'file' )
        {
            // t3://file?identifier=1:/user_upload/file.pdf references the file by storage and path
            if( $uid <= 0 && is_string( $id = $query['identifier'] ?? null ) && preg_match( '#^(\d+):(/.+)$#', $id, $parts ) ) {
                return $this->fileUrl( $this->identifier ? ( $this->identifier )( (int) $parts[1], $parts[2] ) : null );
            }

            return $uid > 0 && $this->file ? $this->fileUrl( ( $this->file )( $uid ) ) : null;
        }

        $fragment = $query['fragment'] ?? $matches[3] ?? '';
        $lang = $query['_language'] ?? $query['L'] ?? null;
        $lang = is_scalar( $lang ) && is_numeric( $lang ) && (int) $lang >= 0 ? (int) $lang : null;

        return $uid > 0 || $current ? ( $this->page )( $uid, is_string( $fragment ) ? $fragment : '', $lang ) : null;
    }


    /**
     * Collects the ID of the imported TYPO3 file and returns its new URL.
     *
     * @param array{id: string, url: string}|null $file File ID and new URL or NULL if the file wasn't imported
     */
    protected function fileUrl( ?array $file ): ?string
    {
        if( !$file ) {
            return null;
        }

        $this->fileIds[] = $file['id'];
        return $file['url'];
    }


    /**
     * Replaces the sources of the images inserted by the TYPO3 rich text editor by their original files.
     *
     * The rich text editor stores the sys_file UID in the "data-htmlarea-file-uid" attribute and uses
     * processed, e.g. resized copies of the images as sources which aren't imported.
     */
    protected function rewriteFileUids( string $html ): string
    {
        if( !( $file = $this->file ) ) {
            return $html;
        }

        return $this->replaced( preg_replace_callback( '/<img\b[^>]*\bdata-htmlarea-file-uid\s*=\s*(["\']?)(\d+)\1[^>]*>/is', function( array $matches ) use ( $file ): string {
            if( !( $url = $this->fileUrl( $file( (int) $matches[2] ) ) ) ) {
                return $matches[0];
            }

            $src = 'src="' . Tags::encode( $url ) . '"';
            $tag = preg_replace( '/\s(?:data-)?srcset\s*=\s*(["\']).*?\1/is', '', $matches[0] ) ?? $matches[0];

            return preg_match( '/\ssrc\s*=/i', $tag )
                ? preg_replace( '/\ssrc\s*=\s*(["\']).*?\1|\ssrc\s*=\s*[^\s>]+/is', ' ' . $src, $tag, 1 ) ?? $tag
                : preg_replace( '/^<img\b/i', '<img ' . $src, $tag ) ?? $tag;
        }, $html ), $html, 'replace the images of the rich text editor' );
    }


    /**
     * Replaces the attributes with values of the tags in the HTML.
     *
     * The attributes of each start tag are matched one after another, so attribute names within the quoted values of
     * other attributes like alt="see src='a.png'" and within the text aren't replaced.
     *
     * @param string $html HTML with tags
     * @param array<int, string> $names Lower case names of the attributes to replace
     * @param \Closure(string, string, string): string $fn Returns the replacement of the attribute by name, quote
     *  (empty if unquoted) and raw value, an empty string removes the attribute
     * @return string|null Rewritten HTML or NULL if the regular expression failed, e.g. by the backtrack limit
     */
    protected function attributes( string $html, array $names, \Closure $fn ): ?string
    {
        $value = '(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'<>`]++)';
        $names = array_flip( $names );

        // HTML comments are matched first and kept unchanged, also if they contain tags
        return preg_replace_callback( '/<!--.*?-->|<[a-z][a-z0-9:-]*+(?:\s++[^\s"\'<>\/=]++(?:\s*+=\s*+' . $value . ')?+|\s*+\/)*+\s*+>/is', function( array $tag ) use ( $names, $fn ): string {
            if( str_starts_with( $tag[0], '<!--' ) ) {
                return $tag[0];
            }

            return preg_replace_callback( '/(?<=\s)([^\s"\'<>\/=]++)(?:\s*+=\s*+(?:(["\'])(.*?)\2|([^\s"\'<>`]++)))?+/s', function( array $attr ) use ( $names, $fn ): string {
                if( !isset( $names[strtolower( $attr[1] )] ) || ( $value = $attr[3] ?? $attr[4] ) === null ) {
                    return $attr[0];
                }

                return $fn( $attr[1], (string) $attr[2], $value );
            }, $tag[0], -1, $count, PREG_UNMATCHED_AS_NULL ) ?? $tag[0];
        }, $html );
    }


    /**
     * Returns the rewritten HTML or the original one if the regular expression failed, e.g. due to the backtracking limit.
     *
     * @param string|null $result Result of preg_replace() or preg_replace_callback()
     * @param string $html Original HTML
     * @param string $action Description of the failed rewrite for the warning
     */
    protected function replaced( ?string $result, string $html, string $action ): string
    {
        if( $result !== null ) {
            return $result;
        }

        if( $this->warn ) {
            ( $this->warn )( "  Failed to {$action} of a text, kept it unchanged: " . preg_last_error_msg() );
        }

        return $html;
    }
}
