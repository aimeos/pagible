<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Html;


/**
 * Resolves the Statamic assets like "container::path" to their URLs and imports them as Pagible files.
 */
class Assets
{
    /** Regular expression matching the file extensions of images */
    public const IMAGE_PATTERN = '/\.(?:avif|gif|jpe?g|png|svg|webp)$/i';


    /**
     * Initializes the assets.
     *
     * @param Reader $reader Reader for the meta data of the assets
     * @param \Closure(string): ?string $known Returns the ID of the file imported for the URL before or NULL
     * @param \Closure(string, string, string, string): ?string $create Creates the file by its MIME type, name, URL and alt text and returns its ID
     * @param array<string, string> $bases Base URLs of the assets by container handle
     * @param string $base Base URL of the assets of all containers
     * @param (\Closure(string, string): void)|null $warn Shows a warning only once for the key
     */
    public function __construct( protected Reader $reader, protected \Closure $known, protected \Closure $create,
        protected array $bases = [], protected string $base = '', protected ?\Closure $warn = null )
    {
    }


    /**
     * Returns the asset of a field value like "container::path" or its URL.
     *
     * Bard references the assets by their container and path like "asset::assets::images/a.jpg" or
     * "statamic://asset::assets::images/a.jpg" while asset fields contain the path relative to the
     * container of the field like "images/a.jpg".
     *
     * @param string $value Asset reference, path or URL
     * @param string $container Handle of the asset container of plain paths
     * @return string Asset like "assets::images/a.jpg", URLs and absolute paths are unchanged, empty if there's no asset
     */
    public static function asset( string $value, string $container ): string
    {
        $value = trim( (string) preg_replace( '/^statamic:\/\//', '', trim( $value ) ) );

        if( preg_match( '/^asset::([^:\/]+)::(.+)$/s', $value, $match ) ) {
            return $match[1] . '::' . ltrim( $match[2], '/' );
        }

        if( $value === '' || preg_match( '/^' . Html::SCHEME . '/i', $value ) || str_starts_with( $value, '/' ) ) {
            return $value;
        }

        return $container . '::' . $value;
    }


    /**
     * Returns the container and the path of an asset like "container::path".
     *
     * @param string $asset Asset like "container::path", absolute path or URL
     * @return array{string, string}|null Container handle and path or NULL if the asset isn't in a container
     */
    public static function split( string $asset ): ?array
    {
        return preg_match( '/^([^:\/]+)::(.+)$/s', $asset, $match ) ? [$match[1], $match[2]] : null;
    }


    /**
     * Imports the asset as file or returns the file of a previous import.
     *
     * @param string $asset Asset like "container::path", absolute path or URL
     * @param string $alt Alternative text used as name of new files
     * @return string|null File ID or NULL if there's no asset
     */
    public function import( string $asset, string $alt = '' ): ?string
    {
        if( ( $url = $this->url( $asset ) ) === '' ) {
            return null;
        }

        $parts = self::split( $asset );

        // assets without base URL can't be downloaded and would be stored with a broken path
        if( !preg_match( '#^https?://#i', $url ) )
        {
            $container = $parts[0] ?? '';

            if( $this->warn ) {
                ( $this->warn )( "file-base:{$container}", 'Assets ' . ( $container !== '' ? "of the \"{$container}\" container " : '' )
                    . 'aren\'t imported because their URLs are unknown, use --file-base=' . ( $container !== '' ? "{$container}=" : '' ) . '<URL> to import them' );
            }
            return null;
        }

        // the name and type of the asset are only used for new files
        if( $id = ( $this->known )( $url ) ) {
            return $id;
        }

        $info = $parts ? $this->reader->asset( ...$parts ) : null;
        $name = trim( $alt ) ?: ( $info['name'] ?? '' ) ?: pathinfo( rawurldecode( (string) ( parse_url( $url, PHP_URL_PATH ) ?: $url ) ), PATHINFO_FILENAME );
        $ext = $info['extension'] ?? '';
        // the MIME type stored by Statamic is used if the extension is unknown
        $mime = Files::mime( $ext !== '' ? 'file.' . $ext : $url );
        $mime = $mime === 'application/octet-stream' && ( $info['mime'] ?? '' ) !== '' ? $info['mime'] : $mime;

        // the alt text of the asset is the description of new files
        return ( $this->create )( $mime, $name, $url, $info['alt'] ?? '' );
    }


    /**
     * Returns the URL of the asset using the base URL of its container.
     *
     * The paths of the assets in the containers are file paths, so the characters which aren't allowed in URL
     * paths or would end them like "#", "?" or spaces are encoded. Non-ASCII characters are kept like in the
     * URLs of previous imports and colons only if the path would start with a URL scheme otherwise.
     *
     * @param string $asset Asset like "container::path", absolute path or URL
     * @return string URL of the asset, relative if there's no base URL for its container
     */
    public function url( string $asset ): string
    {
        if( $parts = self::split( $asset ) )
        {
            $path = (string) preg_replace_callback( '#[^\x80-\xFFA-Za-z0-9\-._~!$&\'()*+,;=:@/]#', fn( $m ) => rawurlencode( $m[0] ), $parts[1] );
            // colons in the first segment like "note:1.jpg" would be mistaken for a URL scheme
            $path = (string) preg_replace_callback( '#^[a-z][a-z0-9+.\-]*:[^/]*#i', fn( $m ) => str_replace( ':', '%3A', $m[0] ), $path );
            return Files::url( $path, $this->bases[$parts[0]] ?? $this->base );
        }

        // absolute paths are relative to the host of the base URL
        if( str_starts_with( $asset, '/' ) && !str_starts_with( $asset, '//' ) && preg_match( '#^' . Html::SCHEME . '//[^/]+#i', $this->base, $match ) ) {
            return $match[0] . $asset;
        }

        return Files::url( $asset, $this->base );
    }
}
