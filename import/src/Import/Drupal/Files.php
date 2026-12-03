<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Files as BaseFiles;
use Aimeos\Cms\Import\Tags;


/**
 * Imports the files of the Drupal site referenced by fields, HTML and meta tags.
 */
class Files
{
    /**
     * Initializes the object.
     *
     * @param Data $data Files of the Drupal database
     * @param Site $site URLs of the Drupal site
     * @param \Closure(string, string, string, bool=): string $create Creates the file by MIME type, name, URL and TRUE to rename existing files, returns the file ID
     * @param \Closure(string, string): void $warnOnce Shows the warning of the key only once
     * @param (\Closure(array<int, string>): void)|null $prefetch Looks up the existing files by their URLs at once
     */
    public function __construct( protected Data $data, protected Site $site, protected \Closure $create, protected \Closure $warnOnce,
        protected ?\Closure $prefetch = null )
    {
    }


    /**
     * Returns the URLs of the Drupal site.
     */
    public function site(): Site
    {
        return $this->site;
    }


    /**
     * Imports a Drupal file_managed record into a Pagible File.
     */
    public function import( int $fid, string $alt = '' ): ?string
    {
        if( !( $file = $this->data->fileRow( $fid ) ) ) {
            return null;
        }

        $filename = (string) ( $file->filename ?? '' );
        $mime = (string) ( $file->filemime ?? '' ) ?: $this->mime( pathinfo( $filename, PATHINFO_EXTENSION ) );

        // the files of the records fetched together are looked up together
        if( $this->prefetch && ( $uris = $this->data->fetchedUris() ) ) {
            ( $this->prefetch )( array_map( fn( $uri ) => $this->url( $uri ), $uris ) );
        }

        return ( $this->create )( $mime, $alt ?: $filename, $this->url( (string) ( $file->uri ?? '' ) ) );
    }


    /**
     * Returns the URL of a Drupal file URI.
     *
     * Private files are served by Drupal from /system/files/ of the site instead of the public files directory.
     */
    public function url( string $uri ): string
    {
        if( ( $path = self::privatePath( $uri ) ) !== null && ( $base = $this->site->base() ) )
        {
            ( $this->warnOnce )( 'file:private', '  Private Drupal files are downloaded from /system/files/ and fail if they require a login' );
            return $base . $path;
        }

        return $this->site->file( (string) preg_replace( '/^(public|private):\/\//', '', $uri ) );
    }


    /**
     * Returns the path of a private Drupal file served by Drupal from /system/files/.
     *
     * @param string $uri Drupal file URI, e.g. "private://doc.pdf"
     * @return string|null URL encoded path like "/system/files/doc.pdf" or NULL if the file isn't private
     */
    public static function privatePath( string $uri ): ?string
    {
        return str_starts_with( $uri, 'private://' ) ? '/system/files/' . self::encode( substr( $uri, 10 ) ) : null;
    }


    /**
     * Returns the URL encoded path of a file, e.g. "report%231.pdf" for "report#1.pdf".
     *
     * Slashes separating the directories are kept, so Site::fileUri() returns the original file URI again.
     *
     * @param string $path File path relative to the files directory
     * @return string Path with each segment URL encoded
     */
    public static function encode( string $path ): string
    {
        return implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
    }


    /**
     * Imports the image of the HTML tag from the Drupal site.
     *
     * Inline images with data URIs aren't files and are removed like by the other importers because they can be
     * very large. Like the removed HTML of Html, this is reported by a warning, but only once.
     *
     * @param string $tag HTML image tag
     * @return string|null File ID or NULL if the tag has no source or the image is an inline image
     */
    public function image( string $tag ): ?string
    {
        if( !( $image = Tags::source( $tag ) ) ) {
            return null;
        }

        if( Tags::inline( $image['src'] ) ) {
            ( $this->warnOnce )( 'file:inline', '  Removed inline images with data: URIs from the content, they are not imported as files' );
            return null;
        }

        // the alt text or the decoded name of the file like player(), the MIME type depends on the file extension of the source
        $path = (string) parse_url( $image['src'], PHP_URL_PATH );
        $name = $image['alt'] ?: ( rawurldecode( basename( $path ) ) ?: 'image' );
        $mime = $this->mime( pathinfo( $path, PATHINFO_EXTENSION ) );

        return ( $this->create )( $mime, $name, $this->site->image( $image['src'] ) );
    }


    /**
     * Looks up the existing files of the HTML image tags at once, so image() doesn't look them up one by one.
     *
     * The URLs are the same as the ones image() creates the files for, inline images with data URIs are skipped.
     *
     * @param array<int, string> $tags HTML image tags
     */
    public function prefetchImages( array $tags ): void
    {
        if( !$this->prefetch ) {
            return;
        }

        $urls = [];

        foreach( $tags as $tag )
        {
            if( ( $image = Tags::source( $tag ) ) && !Tags::inline( $image['src'] ) ) {
                $urls[] = $this->site->image( $image['src'] );
            }
        }

        if( $urls ) {
            ( $this->prefetch )( array_values( array_unique( $urls ) ) );
        }
    }


    /**
     * Returns the content of a paragraph which only contains a link to a file of the Drupal site.
     *
     * Such links become file elements, or image elements for images, so the files are managed in
     * Pagible. Links to files within text stay links to the files of the Drupal site.
     *
     * @param string $url URL of the link
     * @param string $text Link text used as file name
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    public function linked( string $url, string $text ): ?array
    {
        $base = $this->site->base();

        if( $base === '' || !str_starts_with( $url, $base . '/' ) || ( $uri = $this->site->uri( substr( $url, strlen( $base ) ) ) ) === null ) {
            return null;
        }

        $path = substr( $uri, strpos( $uri, '://' ) + 3 );
        $file = $this->data->entity( 'file_managed', 'uri', $uri );
        $mime = (string) ( $file->filemime ?? '' ) ?: $this->mime( pathinfo( $path, PATHINFO_EXTENSION ) );

        $fileId = $file
            ? $this->import( (int) $file->fid, $text )
            : ( $this->create )( $mime, $text ?: basename( $path ), $url );

        return $fileId ? self::content( $fileId, $mime ) : null;
    }


    /**
     * Imports the file of a video or audio tag.
     *
     * @param string $type "video" or "audio"
     * @param string $src URL or path of the file
     * @return string|null File ID or NULL if the file can't be imported
     */
    public function player( string $type, string $src ): ?string
    {
        $url = $this->site->image( $src );
        $name = rawurldecode( basename( (string) parse_url( $url, PHP_URL_PATH ) ) ) ?: $type;
        $mime = $this->mime( pathinfo( $name, PATHINFO_EXTENSION ) );

        return ( $this->create )( str_starts_with( $mime, $type . '/' ) ? $mime : $type . '/mp4', $name, $url ) ?: null;
    }


    /**
     * Imports the image of the Open Graph meta tag.
     *
     * Files imported before keep their name because it's usually the alternative text of the image.
     *
     * @param string $urls Image URL or comma separated list of URLs whose first one is used
     * @return string|null File ID or NULL if it's not an image
     */
    public function meta( string $urls ): ?string
    {
        $src = $this->site->image( trim( explode( ',', $urls )[0] ) );
        $path = (string) parse_url( $src, PHP_URL_PATH );
        $mime = $this->mime( pathinfo( $path, PATHINFO_EXTENSION ) );

        if( $path === '' || !str_starts_with( $mime, 'image/' ) ) {
            return null;
        }

        return ( $this->create )( $mime, rawurldecode( basename( $path ) ), $src, false ) ?: null;
    }


    /**
     * Returns the MIME type of the file extension.
     */
    protected function mime( string $ext ): string
    {
        return BaseFiles::mime( 'file.' . $ext );
    }


    /**
     * Returns an image element for images and a file element for other files.
     *
     * @param string $fileId ID of the file
     * @param string $mime MIME type of the file
     * @param string $caption Caption of images
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>}|null
     */
    public static function content( string $fileId, string $mime, string $caption = '' ): ?array
    {
        if( str_starts_with( $mime, 'image/' ) ) {
            return Elements::imageContent( $fileId, $caption );
        }

        return Elements::fileContent( 'file', $fileId );
    }
}
