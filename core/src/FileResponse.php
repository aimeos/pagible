<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;


final class FileResponse
{
    /** Cookie of the pages whose private files the visitor may get as [tenant => [page ID => [revision, expires, issued]]] */
    public const COOKIE = 'cms_files';

    /** Request attribute with the page ID and file revision of the page with private files which is rendered */
    private const ATTRIBUTE = 'cms.file-grant';

    /** Maximum number of pages of all tenants kept in the cookie */
    private const MAX = 20;


    /**
     * Tests if the visitor has viewed the page with the same files as the signed URL.
     *
     * The signed URL proves that the file belongs to the page and the cookie from cookie() proves that
     * the visitor has access to the page, so no query is required.
     *
     * @param Request $request Request of the file URL created by url()
     * @return int|null Unix timestamp until the visitor may get the file or NULL if the access must be checked
     */
    public static function accepts( Request $request ) : ?int
    {
        $expires = self::granted( (string) $request->route( 'page' ), $request->string( 'r' )->value() );

        return $expires !== null && $request->hasValidSignature() ? $expires : null;
    }


    /**
     * Tests if the visitor may get the private files of the page.
     *
     * The page access must be checked before. Visitors allowed to view restricted pages may get
     * their private files, private files in public pages are only for logged in users of the tenant.
     *
     * @param PageView $page Page loaded with withAccess() or at least the "access_exists" flag
     * @param Authenticatable|null $user Frontend user
     * @return bool TRUE for restricted pages and logged in users of the tenant
     */
    public static function allowed( PageView $page, ?Authenticatable $user ) : bool
    {
        return $page->access_exists || Tenancy::allows( $user, Tenancy::value() );
    }


    /**
     * Binds the signed file URLs created while rendering the page to its private files.
     *
     * The page access must be checked before. Private files in public pages are only for logged in
     * users of the tenant, so they are removed from the page for other visitors and the rendered page
     * can be cached. Public pages without private files the visitor gets have unsigned URLs.
     *
     * @param PageView $page Published page with its access decision, files and the files of its elements
     * @param Authenticatable|null $user Frontend user
     * @return array{0: string, 1: string}|null Page ID and revision for cookie() or NULL if no grant is required
     */
    public static function bind( PageView $page, ?Authenticatable $user ) : ?array
    {
        if( !self::allowed( $page, $user ) )
        {
            $public = fn( $files ) => $files->reject( fn( $file ) => $file->disk === 'private' );
            $page->setRelation( 'files', $public( $page->files ) );
            $page->elements->each( fn( $element ) => $element->setRelation( 'files', $public( $element->files ) ) );
        }

        $ids = self::ids( $page );
        $grant = $page->access_exists || $ids ? [(string) $page->id, hash( 'crc32b', implode( ',', $ids ) )] : null;
        request()->attributes->set( self::ATTRIBUTE, $grant );

        return $grant;
    }


    /**
     * Returns the cookie allowing the visitor to get the private files of the page by their signed URLs.
     *
     * The page access must be checked before. The signed URLs only prove that the files belong to
     * the page, so they can stay the same and pages containing them can be cached. The revision
     * binds them to the files the visitor has seen last, so removed files are no longer delivered.
     * Visitors with access links get the files only until their first link expires.
     *
     * @param string $page ID of the page the visitor has access to
     * @param string $revision Revision of the private files in the page from bind()
     * @return Cookie Cookie to add to the response
     */
    public static function cookie( string $page, string $revision ) : Cookie
    {
        $now = now()->getTimestamp();
        $tenant = Tenancy::value();
        $expires = min( $now + self::lifetime(), Links::expiry() ?? PHP_INT_MAX );
        $pages = array_map( fn( $list ) => array_filter( (array) $list, fn( $entry ) => (int) ( $entry[1] ?? 0 ) > $now ), SignedCookie::get( self::COOKIE ) );
        unset( $pages[$tenant][$page] ); // the pages are already ordered by the time they were viewed, latest first

        // the cookie is shared by the tenants of the host and must not exceed the size limit of the browsers,
        // so the pages of the current tenant are kept first and the ones of the other tenants are dropped
        $pages = [$tenant => [$page => [$revision, $expires, now()->getTimestampMs()]] + ( $pages[$tenant] ?? [] )] + $pages;
        $left = self::MAX;

        foreach( $pages as $name => $list ) {
            $pages[$name] = array_slice( $list, 0, $left, true );
            $left -= count( $pages[$name] );
        }

        $pages = array_filter( $pages );
        $last = $expires;

        // the pages expire at different times if they have been viewed with access links
        foreach( $pages as $list ) {
            foreach( $list as $entry ) {
                $last = max( $last, (int) ( $entry[1] ?? 0 ) );
            }
        }

        return SignedCookie::make( self::COOKIE, $pages, $last );
    }


    /**
     * Returns the time until the visitor may get the private files of the page by their signed URLs.
     *
     * @param string $page Page ID
     * @param string $revision Revision of the private files in the page the URL was created for
     * @return int|null Unix timestamp or NULL if the cookie doesn't allow access
     */
    public static function granted( string $page, string $revision ) : ?int
    {
        $entry = SignedCookie::get( self::COOKIE )[Tenancy::value()][$page] ?? null;

        // only the revision of the last viewed page is granted, so removed files are no longer delivered,
        // and revoking the access links also revokes the cookie, so the access is checked again
        if( !is_array( $entry ) || ( $entry[0] ?? null ) !== $revision
            || !Links::valid( $expires = (int) ( $entry[1] ?? 0 ), (int) ( $entry[2] ?? 0 ) )
        ) {
            return null;
        }

        return $expires;
    }


    /**
     * Returns the seconds the private files of a page are delivered after viewing the page.
     */
    public static function lifetime() : int
    {
        return max( 1, (int) config( 'cms.disks.private.cookie', 3600 ) );
    }


    /**
     * Returns the page ID and the file revision of a stored grant.
     *
     * @param mixed $value Value which should contain the page ID and the revision
     * @return array{0: string, 1: string}|null Page ID and revision or NULL if the value isn't a grant
     */
    public static function parse( mixed $value ) : ?array
    {
        return is_array( $value ) && is_string( $value[0] ?? null ) && is_string( $value[1] ?? null )
            ? [$value[0], $value[1]] : null;
    }


    /**
     * Returns the page ID and the file revision of the page with private files which is rendered.
     *
     * @return array{0: string, 1: string}|null Page ID and revision or NULL if no page with private files is rendered
     */
    public static function rendering() : ?array
    {
        return self::parse( request()->attributes->get( self::ATTRIBUTE ) );
    }


    /**
     * Delivers the private file of a signed URL accepted by accepts().
     *
     * @param Request $request Request of the file URL created by url()
     * @param int $expires Unix timestamp until the visitor may get the file
     * @return Response File response
     */
    public static function signed( Request $request, int $expires ) : Response
    {
        $variant = $request->route( 'variant' );

        return self::make(
            (string) $request->route( 'file' ),
            is_numeric( $variant ) ? (int) $variant : null,
            false,
            $expires,
            $request->query->has( 'v' ),
        );
    }


    /**
     * Delivers a private original or preview after validating its File UUID ownership.
     *
     * Local files are returned directly or by the web server if "cms.disks.private.sendfile" is configured.
     * Remote disks use a temporary URL when available and cap its expiry at the page access cookie.
     *
     * @param string $id File UUID
     * @param int|string|null $variant Preview width, or null for the original
     * @param bool $latest Whether editors should receive the latest draft version
     * @param int|null $expires Unix timestamp limiting a remote temporary URL and the browser cache
     * @param bool $versioned Whether the URL changes with the file, so browsers can cache it
     * @return Response File response or redirect to a remote temporary URL
     */
    public static function make( string $id, int|string|null $variant = null,
        bool $latest = false, ?int $expires = null, bool $versioned = false ) : Response
    {
        $file = File::select( 'id', 'tenant_id', 'disk', 'name', 'mime', 'path', 'previews', 'latest_id' )
            ->with( $latest ? ['latest' => fn( $query ) => $query->select( 'id', 'data' )] : [] )
            ->findOrFail( $id );

        if( $file->disk !== 'private' ) {
            abort( 404 );
        }

        $data = $latest ? $file->latest?->data : null;
        $variant = $variant === null ? null : (int) $variant;
        $previews = (array) ( $data->previews ?? $file->previews );
        $path = $variant === null
            ? (string) ( $data->path ?? $file->path )
            : (string) ( $previews[$variant] ?? '' );

        if( !$path || str_starts_with( $path, 'http' )
            || !FileStorage::owns( (string) $file->tenant_id, (string) $file->id, $path ) ) {
            abort( 404 );
        }

        $name = $variant === null
            ? ( (string) ( $data->name ?? '' ) ?: (string) $file->name )
            : $path;
        $mime = $variant === null
            ? ( (string) ( $data->mime ?? '' ) ?: (string) $file->mime ?: 'application/octet-stream' )
            : self::mime( $path );

        // editors get the latest draft which changes without a new URL and
        // browsers must not keep the files longer than the visitor may get them
        $maxage = $versioned && !$latest
            ? max( 0, min( self::lifetime(), $expires === null ? PHP_INT_MAX : $expires - now()->getTimestamp() ) )
            : 0;

        $storage = FileStorage::disk( (string) $file->disk );
        return self::send( $storage, $path, self::headers( $name, $mime, $maxage ), $expires );
    }


    /**
     * Generates the page-aware access URL for a private File.
     *
     * Restricted renders receive a signed URL proving the File belongs to the page, which is accepted together
     * with the cookie from cookie() for the same file revision. The URL doesn't expire, so pages containing it
     * can be cached.
     *
     * The version changes the URL when the file is replaced, so browsers can cache the versioned URLs.
     *
     * @param PageView $page Page authorizing access to the File
     * @param string $file File UUID
     * @param int|string|null $variant Preview width, or null for the original
     * @param string $version Storage path of the file or another value changing with the content
     * @return string Page-aware access URL
     */
    public static function url( PageView $page, string $file, int|string|null $variant = null, string $version = '' ) : string
    {
        $params = ['page' => $page->id, 'file' => $file];

        if( $variant !== null ) {
            $params['variant'] = (int) $variant;
        }

        if( $version !== '' ) {
            $params['v'] = hash( 'crc32b', $version );
        }

        if( Utils::multidomain() ) {
            $params['domain'] = (string) $page->domain;
        }

        if( ( $grant = self::rendering() ) && $grant[0] === (string) $page->id ) {
            $params['r'] = $grant[1];
            return URL::signedRoute( 'cms.asset', $params );
        }

        return route( 'cms.asset', $params );
    }


    /**
     * Returns the headers for delivering the file securely.
     *
     * @param string $name File name for downloading
     * @param string $mime Mime type of the file
     * @param int $maxage Seconds browsers may cache the file, 0 to disable caching
     * @return array<string, string> Response headers
     */
    private static function headers( string $name, string $mime, int $maxage ) : array
    {
        $inline = str_starts_with( $mime, 'image/' ) || str_starts_with( $mime, 'audio/' ) || str_starts_with( $mime, 'video/' );
        // safe basename without control characters
        $filename = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', basename( str_replace( '\\', '/', $name ) ) ) ) ?: 'download';
        $fallback = preg_match( '/^[\x20-\x7E]+$/', $filename ) && !str_contains( $filename, '%' )
            ? $filename : 'download';

        return [
            'Cache-Control' => $maxage > 0 ? 'private, max-age=' . $maxage : 'private, no-store',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? 'inline' : 'attachment',
                $filename,
                $fallback,
            ),
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }


    /**
     * Returns the response delivering the file from the storage.
     *
     * Local files are sent by the web server if configured, storages providing temporary URLs redirect to them,
     * others stream the file.
     *
     * @param FilesystemAdapter $storage Storage containing the file
     * @param string $path Path of the file in the storage
     * @param array<string, string> $headers Response headers
     * @param int|null $expires Expiry time of temporary URLs in seconds
     * @return Response File or redirect response
     */
    private static function send( FilesystemAdapter $storage, string $path, array $headers, ?int $expires ) : Response
    {
        if( $storage->getAdapter() instanceof LocalFilesystemAdapter )
        {
            if( !is_file( $local = $storage->path( $path ) ) ) {
                abort( 404 );
            }

            // the web server sends the file, so no PHP process is occupied while the file is transferred
            if( $sendfile = (string) config( 'cms.disks.private.sendfile', '' ) ) {
                return ( new Response( '', 200, $headers + self::sendfile( $sendfile, $path, $local ) ) )->setPrivate();
            }

            return response()->file( $local, $headers )->setPrivate();
        }

        if( $storage->providesTemporaryUrls() )
        {
            // the temporary URL expires, so browsers must not reuse the redirect
            return redirect()->away( $storage->temporaryUrl(
                $path,
                self::expiry( $expires ),
                [
                    'ResponseCacheControl' => $headers['Cache-Control'],
                    'ResponseContentDisposition' => $headers['Content-Disposition'],
                    'ResponseContentType' => $headers['Content-Type'],
                ],
            ) )->withHeaders( ['Cache-Control' => 'private, no-store'] + $headers )->setPrivate();
        }

        if( !$storage->exists( $path ) ) {
            abort( 404 );
        }

        return $storage->response( $path, null, $headers )->setPrivate();
    }


    /**
     * Returns the configured private URL expiry capped by the access cookie.
     *
     * @param int|null $expires Unix timestamp inherited from the access cookie
     * @return Carbon Expiration time for the generated temporary URL
     */
    private static function expiry( ?int $expires = null ) : Carbon
    {
        $expiration = now()->addSeconds( max( 1, (int) config( 'cms.disks.private.ttl', 300 ) ) );

        return $expires === null
            ? $expiration
            : $expiration->setTimestamp( min( $expiration->getTimestamp(), $expires ) );
    }


    /**
     * Returns the header telling the web server which file to send.
     *
     * A value starting with a slash is the internal location of Nginx mapped to the disk root, so the
     * X-Accel-Redirect header gets the URL of the file below. Otherwise, the value is the header name
     * which gets the absolute path (e.g. X-Sendfile of Apache).
     *
     * @param string $sendfile Internal location or header name
     * @param string $path Path of the file in the storage
     * @param string $local Absolute path of the file
     * @return array<string, string> Header name and value
     */
    private static function sendfile( string $sendfile, string $path, string $local ) : array
    {
        if( str_starts_with( $sendfile, '/' ) ) {
            $url = rtrim( $sendfile, '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
            return ['X-Accel-Redirect' => $url];
        }

        return [$sendfile => $local];
    }


    /**
     * Returns a safe MIME type inferred from a preview path extension.
     *
     * @param string $path Preview storage path
     * @return string Supported image MIME type or application/octet-stream
     */
    private static function mime( string $path ) : string
    {
        return match( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
            'gif' => 'image/gif',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }


    /**
     * Returns the sorted IDs of the private files in the published page and its elements.
     *
     * Only the eager loaded relations are used, so no query is executed.
     *
     * @param PageView $page Published page with its files and the files of its elements
     * @return list<string> IDs of the private files
     */
    private static function ids( PageView $page ) : array
    {
        return array_values( $page->files->concat( $page->elements->flatMap->files )
            ->where( 'disk', 'private' )
            ->map( fn( $file ) => (string) $file->id )
            ->unique()->sort()->all() );
    }
}
