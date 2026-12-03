<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\Tags;


/**
 * Rewrites the Joomla URLs in the article texts.
 */
class HtmlUrls
{
    /** Lookahead skipping URLs which start with a slash, a protocol, "#" or a single quote, the protocols are matched like the "System - SEF" plugin does */
    protected const RELATIVE_URL = '(?!\/|[a-zA-Z0-9\-]+:|#|\')';
    /** Regular expression matching the relative URLs of the double quoted "href", "src" and "poster" attributes */
    protected const URL_ATTR_PATTERN = '/(\s(?:href|src|poster)=")' . self::RELATIVE_URL . '([^"]*)"/';
    /** Regular expression matching the double quoted "srcset" attributes */
    protected const SRCSET_PATTERN = '/(\ssrcset=")([^"]+)"/';
    /** Regular expression matching a relative URL of an image set */
    protected const RELATIVE_SOURCE_PATTERN = '/^' . self::RELATIVE_URL . '(.+)/';
    /** Warnings if the URLs of a text can't be rewritten, e.g. due to the backtracking limit */
    protected const LINKS_FAILED = '  Kept the links of the text because they could not be replaced: %s';
    protected const ABSOLUTE_FAILED = '  Kept the relative URLs of the text because they could not be made absolute: %s';

    /** Regular expression matching the links to Joomla pages of the sites, built once because the sites are the same for all texts of an import */
    protected string $pattern;


    /**
     * Initializes the object.
     *
     * @param array<int, string> $sites Hosts and paths of the Joomla site whose absolute HTTP(S) and scheme-relative links are replaced too, e.g. "example.com/joomla"
     * @param (\Closure(string): void)|null $warn Shows the warnings about texts whose links can't be replaced, ignored if NULL
     */
    public function __construct( array $sites = [], protected ?\Closure $warn = null )
    {
        $this->pattern = '/((?<![\w-])href=)(["\'])' . self::sitePrefix( $sites ) . Origin::indexUrlFragment( '\#"\\\'' ) . '([^"\'#]*)(#[^"\']*)?\2/i';
    }


    /**
     * Replaces the links to Joomla pages like "index.php?option=com_content&view=article&id=5" by the URL paths of their pages.
     *
     * The links are matched like Links routes the URLs by the script, see Origin::indexUrlFragment(), so query
     * strings relative to the script like "?Itemid=3" or "/?Itemid=3" and the script without query string like "index.php" too.
     *
     * @param string $html HTML with links
     * @param \Closure(array<array-key, mixed>): ?string $resolve Returns the URL path of the page for the query parameters or NULL if it's unknown
     * @return string HTML with replaced links, unknown links are kept and all links if the regular expression fails
     */
    public function links( string $html, \Closure $resolve ): string
    {
        return preg_replace_callback( $this->pattern, function( $match ) use ( $resolve ) {
            $path = $resolve( Uri::query( Tags::decode( $match[3] ) ) );

            // the fragment is decoded like the query, so its HTML entities aren't encoded twice
            return $path !== null ? $match[1] . $match[2] . e( $path . Tags::decode( $match[4] ?? '' ) ) . $match[2] : $match[0];
        }, $html ) ?? self::failed( $html, self::LINKS_FAILED, $this->warn );
    }


    /**
     * Makes the relative URLs of links, images and videos absolute like the "System - SEF" plugin of Joomla does.
     *
     * Only double quoted URLs which don't start with a slash, a protocol, "#" or a single quote are changed,
     * the URLs of image sets too.
     *
     * Unlike Joomla, the directory of Joomla sites in subdirectories isn't added: the links point to the imported
     * pages, which are at the root of their domain, and the image sources are relative to the base URL of the
     * files, which contains the directory already, see Origin::fileSource().
     *
     * @param string $html HTML with relative URLs, e.g. "images/logo.png"
     * @param (\Closure(string): void)|null $warn Shows the warning if the URLs can't be made absolute, ignored if NULL
     * @return string HTML with absolute URL paths, e.g. "/images/logo.png", unchanged parts if the regular expressions fail
     */
    public static function absolute( string $html, ?\Closure $warn = null ): string
    {
        $html = preg_replace( self::URL_ATTR_PATTERN, '$1/$2"', $html ) ?? self::failed( $html, self::ABSOLUTE_FAILED, $warn );

        return preg_replace_callback( self::SRCSET_PATTERN, fn( $match ) => $match[1] . self::srcset( $match[2] ) . '"', $html )
            ?? self::failed( $html, self::ABSOLUTE_FAILED, $warn );
    }


    /**
     * Makes the relative URLs of an image set absolute.
     *
     * The image set is split like browsers do: the URLs end at the next whitespace and contain commas unless they are
     * at the end like in "a.jpg,b.jpg 2x", which is one URL, and the descriptors like "2x" end at the next comma.
     *
     * @param string $srcset Image set like "images/a.jpg 1x, images/b.jpg 2x"
     * @return string Image set with absolute URL paths like "/images/a.jpg 1x, /images/b.jpg 2x"
     */
    protected static function srcset( string $srcset ): string
    {
        $result = '';
        $pos = 0;
        $len = strlen( $srcset );

        while( $pos < $len )
        {
            // separators and whitespace before the next URL
            $result .= substr( $srcset, $pos, $skip = strspn( $srcset, " \t\n\r\f,", $pos ) );

            if( ( $pos += $skip ) >= $len ) {
                break;
            }

            $url = substr( $srcset, $pos, $size = strcspn( $srcset, " \t\n\r\f", $pos ) );
            $result .= preg_replace( self::RELATIVE_SOURCE_PATTERN, '/$1', $url ) ?? $url;
            $pos += $size;

            // trailing commas of the URL end the candidate, otherwise the descriptors end at the next comma
            if( !str_ends_with( $url, ',' ) )
            {
                $result .= substr( $srcset, $pos, $size = strcspn( $srcset, ',', $pos ) );
                $pos += $size;
            }
        }

        return $result;
    }


    /**
     * Shows the warning about the failed regular expression and returns the unchanged HTML like Prepare::failed().
     *
     * @param string $message Warning with a placeholder for the PCRE error
     * @param (\Closure(string): void)|null $warn Shows the warning, ignored if NULL
     */
    protected static function failed( string $html, string $message, ?\Closure $warn ): string
    {
        if( $warn ) {
            $warn( sprintf( $message, preg_last_error_msg() ) );
        }

        return $html;
    }


    /**
     * Returns the optional regex prefix matching absolute URLs of the Joomla site.
     *
     * Like Origin::local(), URL paths without host of Joomla sites in subdirectories start with the directory,
     * e.g. "/joomla/index.php?Itemid=3".
     *
     * @param array<int, string> $sites Hosts and paths of the Joomla site, e.g. "example.com/joomla"
     * @return string Regex part matching the scheme, host, port and path or the path alone followed by a slash or a question mark, empty if there are no sites
     */
    protected static function sitePrefix( array $sites ): string
    {
        $hosts = $bases = [];

        foreach( $sites as $site )
        {
            if( ( $site = trim( $site, '/' ) ) === '' ) {
                continue;
            }

            $parts = explode( '/', $site, 2 );
            // the directory of the site is case-sensitive like in Origin, the host isn't
            $path = isset( $parts[1] ) ? '(?-i:\/' . preg_quote( $parts[1], '/' ) . ')' : '';
            // hosts without port match the default ports of HTTP and HTTPS only, see Origin::local()
            $port = str_contains( $parts[0], ':' ) ? '' : '(?::(?:80|443))?';
            $hosts[] = preg_quote( $parts[0], '/' ) . $port . $path;

            if( $path !== '' ) {
                $bases[$path] = $path;
            }
        }

        if( $hosts === [] ) {
            return '';
        }

        $alternatives = ['(?:https?:)?\/\/(?:' . implode( '|', $hosts ) . ')', ...array_values( $bases )];
        // the host or the directory must end before the slash of the script or the query string, e.g. not "/joomlaindex.php"
        return '(?:(?:' . implode( '|', $alternatives ) . ')(?=[\/?]))?';
    }
}
