<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Files as BaseFiles;


/**
 * Resolves the URLs of the files and pages of the Drupal site from the --file-base URL.
 */
class Site
{
    /** Regular expression fragment matching the public and private files directories in URL paths, e.g. "sites/default/files" */
    public const FILES_PATH = '(?:sites/[^/]+/files|system/files)';
    /** Default directory of the public files relative to the Drupal root */
    public const PUBLIC_PATH = 'sites/default/files';


    /**
     * Initializes the object.
     *
     * @param string $fileBase Base URL of the Drupal files without trailing slash
     * @param string $domain Domain of the imported pages
     * @param array<int, string> $domains Domains of the languages with their own domain
     * @param string $publicPath Custom directory of the public files relative to the Drupal root, e.g. "files", or empty for the default ones
     */
    public function __construct(
        protected string $fileBase,
        protected string $domain,
        protected array $domains = [],
        protected string $publicPath = ''
    ) {
        $this->publicPath = trim( $publicPath, '/' );
    }


    /**
     * Returns the base URL of the Drupal site including the path of subdirectory installations.
     *
     * The site path is the part of the --file-base URL before "/sites/", e.g. "https://example.com/drupal"
     * for "https://example.com/drupal/sites/default/files". Without "/sites/", the origin is used.
     */
    public function base(): string
    {
        if( !( $origin = $this->origin() ) ) {
            return '';
        }

        $path = rtrim( (string) parse_url( $this->fileBase, PHP_URL_PATH ), '/' );

        // the custom public files directory is relative to the Drupal root too
        if( $this->publicPath !== '' && ( $path === '/' . $this->publicPath || str_ends_with( $path, '/' . $this->publicPath ) ) ) {
            return $origin . substr( $path, 0, -strlen( $this->publicPath ) - 1 );
        }

        $pos = strpos( $path, '/sites/' );

        return $origin . ( $pos !== false ? substr( $path, 0, $pos ) : '' );
    }


    /**
     * Returns the regular expression fragment matching the files directories including the custom public one.
     *
     * The fragment is quoted for the "#" delimiter.
     */
    public function filesPath(): string
    {
        return $this->publicPath !== '' ? '(?:' . self::FILES_PATH . '|' . preg_quote( $this->publicPath, '#' ) . ')' : self::FILES_PATH;
    }


    /**
     * Tests if the path relative to the Drupal root is within the public or private files directory.
     *
     * @param string $path Path like "/sites/default/files/a.pdf"
     */
    public function isFile( string $path ): bool
    {
        return (bool) preg_match( '#^/' . $this->filesPath() . '/#i', $path );
    }


    /**
     * Returns the Drupal file URI of a path within the files directories including the custom public one.
     *
     * @param string $path Path relative to the Drupal root, e.g. "/files/a%20b.jpg"
     * @return string|null File URI like "public://a b.jpg" or NULL for other paths
     */
    public function uri( string $path ): ?string
    {
        return self::fileUri( $path, $this->publicPath );
    }


    /**
     * Returns the Drupal file URI of a path within the public or private files directory.
     *
     * The files directory is matched case-insensitively and the path below is URL decoded.
     *
     * @param string $path Path relative to the Drupal root, e.g. "/sites/default/files/a%20b.jpg"
     * @param string $publicPath Custom directory of the public files relative to the Drupal root, e.g. "files"
     * @return string|null File URI like "public://a b.jpg" or "private://doc.pdf" for "/system/files/doc.pdf", NULL for other paths
     */
    public static function fileUri( string $path, string $publicPath = '' ): ?string
    {
        $custom = ( $publicPath = trim( $publicPath, '/' ) ) !== '' ? '|' . preg_quote( $publicPath, '#' ) : '';

        if( !preg_match( '#^/(' . self::FILES_PATH . $custom . ')/([^?\#]+)$#i', $path, $m ) ) {
            return null;
        }

        return ( stripos( $m[1], 'system/' ) === 0 ? 'private://' : 'public://' ) . rawurldecode( $m[2] );
    }


    /**
     * Returns the URL of a file path relative to the --file-base URL.
     */
    public function file( string $path ): string
    {
        return BaseFiles::url( $path, $this->fileBase );
    }


    /**
     * Tests if the host name is the one of the --file-base URL, the imported pages or a language.
     *
     * Host names with and without "www." are the same site.
     *
     * @param string $host Host name, optionally with port
     * @param string|null $domain Domain of the content to test only for that domain, empty string for the imported pages or NULL for all domains
     */
    public function host( string $host, ?string $domain = null ): bool
    {
        $strip = fn( string $name ) => (string) preg_replace( '/^www\./', '', strtolower( (string) preg_replace( '/:\d+$/', '', $name ) ) );
        $hosts = match( true ) {
            $domain === null => [parse_url( $this->fileBase, PHP_URL_HOST ) ?: '', $this->domain, ...$this->domains],
            $domain === '' => [parse_url( $this->fileBase, PHP_URL_HOST ) ?: '', $this->domain],
            default => [$domain],
        };

        return in_array( $strip( $host ), array_map( $strip, array_filter( $hosts ) ), true );
    }


    /**
     * Resolves the src of an inline image to a full URL.
     *
     * Root-relative paths are relative to the origin of the --file-base URL. Paths within the files
     * directories without the path of a subdirectory installation, e.g. "/sites/default/files/a.jpg"
     * for "https://example.com/drupal/sites/default/files", are relative to the Drupal root instead.
     */
    public function image( string $src ): string
    {
        $src = $this->original( $src );

        if( str_starts_with( $src, '//' ) ) {
            $src = ( parse_url( $this->fileBase, PHP_URL_SCHEME ) ?: 'https' ) . ':' . $src;
        }

        // URLs of the Drupal site with another scheme or host name must refer to the same file like root-relative paths
        if( preg_match( '#^https?://([^/?\#]+)(.*)$#is', $src, $m ) && $this->host( $m[1] ) && $this->origin() ) {
            $src = str_starts_with( $m[2], '/' ) ? $m[2] : '/' . $m[2];
        }

        // root-relative paths usually contain the path of subdirectory installations, paths of
        // the files directories without it like the ones of the Media module tags get it added
        if( str_starts_with( $src, '/' ) && ( $origin = $this->origin() ) )
        {
            $path = rtrim( (string) parse_url( $base = $this->base(), PHP_URL_PATH ), '/' );
            return $path !== '' && !str_starts_with( $src, $path . '/' ) && $this->isFile( $src ) ? $base . $src : $origin . $src;
        }

        return $this->file( $src );
    }


    /**
     * Returns the origin (scheme, host and port) of the --file-base URL.
     */
    protected function origin(): string
    {
        $parts = parse_url( $this->fileBase ) ?: [];

        if( empty( $parts['host'] ) ) {
            return '';
        }

        return ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
    }


    /**
     * Returns the URL of the original image instead of an image style derivative.
     *
     * Derivatives are stored in "styles/<style>/<scheme>/<path>" of the files directory, e.g.
     * "/sites/default/files/styles/large/public/photo.jpg?itok=abc" for "/sites/default/files/photo.jpg"
     * and "/system/files/styles/large/private/doc.png" for "/system/files/doc.png".
     */
    protected function original( string $src ): string
    {
        if( !preg_match( '/\/styles\/[^\/]+\/(?:public|private)\//', $src ) ) {
            return $src;
        }

        $src = (string) preg_replace( '/\/styles\/[^\/]+\/(?:public|private)\//', '/', $src, 1 );
        $src = (string) preg_replace( '/([?&])itok=[^&#]*&?/', '$1', $src );

        return (string) preg_replace( '/[?&](?=#|$)/', '', $src );
    }
}
