<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms;

use Aimeos\Cms\Events\LinkChanged;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Nestedset\NestedSet;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Cookie;


/**
 * Temporary access links granting visitors without account access to restricted pages.
 *
 * The links are signed URLs which aren't stored. Opening a link adds a grant for the page,
 * optionally including its sub-pages, to a signed cookie until the link expires. The cookie
 * is read without session, so cached pages can be served to visitors with links before the
 * session is started. All links of a tenant are revoked at once by storing the time before
 * which links are invalid.
 */
class Links
{
    /** Cookie of the redeemed links as [tenant => ['page'|'tree' => [page ID => [expires, issued]]]] */
    public const COOKIE = 'cms_links';

    /** Default number of days the links are valid, like in the admin panel */
    private const DAYS = 7;

    /** Maximum number of page and of sub-tree grants of all tenants kept in the cookie */
    private const MAX = 10;

    /** Internal tenant value containing the time in milliseconds before which links are invalid */
    private const REVOKED = 'cms.links.revoked';


    /**
     * Creates a signed link granting access to a page and optionally its sub-pages.
     *
     * @param string $id Page ID
     * @param string|null $lang Language of the variant the link redirects to, NULL for the source variant
     * @param bool $descendants TRUE to grant access to the sub-pages too
     * @param int|null $days Number of days the link is valid, NULL for 7 days
     * @param Authenticatable|null $user User creating the link
     * @return string Absolute signed URL
     * @throws Exception If the link can't be created or the lifetime is invalid
     */
    public static function create( string $id, ?string $lang = null, bool $descendants = false,
        ?int $days = null, ?Authenticatable $user = null ) : string
    {
        Permission::check( 'page:access', $user );

        if( !Route::has( 'cms.page' ) ) {
            throw new Exception( __( 'Access links require the page route of the theme package.' ) );
        }

        $max = max( 1, (int) config( 'cms.links.maxdays', 30 ) );
        $days ??= min( $max, self::DAYS );

        if( $days < 1 || $days > $max ) {
            throw new Exception( __( 'Access links must be valid for 1 to :max days.', ['max' => $max] ) );
        }

        // the source language is read by a subquery, so only one statement is required
        $variant = PageVariant::select( 'id', 'page_id', 'domain' )
            ->where( 'page_id', $id )
            ->where( 'lang', $lang ?? Page::select( 'source' )->whereKey( $id ) )
            ->firstOrFail();

        $expires = now()->addDays( $days );
        $params = [
            'variant' => $variant->id,
            'sub' => (int) $descendants,
            'iat' => now()->getTimestampMs(),
        ];

        if( Utils::multidomain() ) {
            $params['domain'] = $variant->domain ?: request()->getHost();
        }

        $url = URL::temporarySignedRoute( 'cms.link', $expires, $params );

        Watch::dispatch( LinkChanged::class, fn() => self::audit( 'create', $user,
            (string) $variant->page_id, (string) $variant->id, $descendants, $expires->getTimestamp() ) );

        return $url;
    }


    /**
     * Revokes all access links of the current tenant including the ones already opened.
     *
     * @param Authenticatable|null $user User revoking the links
     */
    public static function revoke( ?Authenticatable $user = null ) : void
    {
        Permission::check( 'page:access', $user );

        Settings::persist( self::REVOKED, now()->getTimestampMs(), $user );

        Watch::dispatch( LinkChanged::class, fn() => self::audit( 'revoke', $user ) );
    }


    /**
     * Returns the cookie with the grant of an opened link added to the existing grants.
     *
     * The link must be checked by valid() before.
     *
     * @param string $page ID of the shared page
     * @param bool $descendants Whether the link also grants access to the sub-pages
     * @param int $expires Unix timestamp when the link expires
     * @param int $issued Time in milliseconds when the link was created
     * @return Cookie Cookie to add to the response
     */
    public static function grant( string $page, bool $descendants, int $expires, int $issued ) : Cookie
    {
        $tenant = Tenancy::value();
        $type = $descendants ? 'tree' : 'page';
        $links = SignedCookie::get( self::COOKIE );

        // invalid grants are dropped here and ignored when reading, so the cookie isn't sent on each request
        $grants = array_filter( (array) ( $links[$tenant][$type] ?? [] ), fn( $grant ) => self::valid( ...$grant ) );
        $grant = [max( $expires, $grants[$page][0] ?? 0 ), $issued];
        unset( $grants[$page] );
        arsort( $grants ); // latest expiry first

        // the opened link is always kept, the other grants expiring first are dropped
        $links[$tenant][$type] = [$page => $grant] + array_slice( $grants, 0, self::MAX - 1, true );

        // the cookie is shared by the tenants of the host and must not exceed the size limit of the browsers,
        // so the grants of the current tenant are kept first and the ones of the other tenants are dropped
        $left = ['page' => self::MAX, 'tree' => self::MAX];
        $result = [];

        foreach( [$tenant => $links[$tenant]] + $links as $name => $types ) {
            foreach( $left as $kind => $count ) {
                if( $list = array_slice( (array) ( ( (array) $types )[$kind] ?? [] ), 0, $count, true ) ) {
                    $result[$name][$kind] = $list;
                    $left[$kind] -= count( $list );
                }
            }
        }

        return SignedCookie::make( self::COOKIE, $result, self::expires( $result ) );
    }


    /**
     * Tests if the visitor has opened valid access links for the current tenant.
     */
    public static function granted() : bool
    {
        return self::grants() !== [[], []];
    }


    /**
     * Returns the time when the first valid access link of the current tenant expires.
     *
     * @return int|null Unix timestamp or NULL if the visitor has no valid links
     */
    public static function expiry() : ?int
    {
        $grants = (array) ( SignedCookie::get( self::COOKIE )[Tenancy::value()] ?? [] );
        $times = [];

        foreach( ['page', 'tree'] as $type ) {
            foreach( (array) ( $grants[$type] ?? [] ) as $grant ) {
                if( self::valid( ...$grant ) ) {
                    $times[] = (int) $grant[0];
                }
            }
        }

        return $times ? min( $times ) : null;
    }


    /**
     * Tests if a link of the current tenant is neither expired nor revoked.
     *
     * @param int $expires Unix timestamp when the link expires
     * @param int $issued Time in milliseconds when the link was created
     */
    public static function valid( int $expires, int $issued ) : bool
    {
        return $expires > now()->getTimestamp() && $issued > (int) Settings::internal( self::REVOKED, 0 );
    }


    /**
     * Returns the hash of the pages and sub-trees the valid grants in the cookie give access to.
     *
     * Visitors with the same grants see the same pages and navigation, so they can share rendered pages.
     */
    public static function scope() : string
    {
        return hash( 'sha256', json_encode( self::grants(), JSON_THROW_ON_ERROR ) );
    }


    /**
     * Returns the subquery of the page IDs the opened access links grant access to.
     *
     * Only reads the cookie, the query is executed as part of the access rules.
     *
     * @return Builder|null Subquery selecting the page IDs or NULL if there are no valid links
     */
    public static function pages() : ?Builder
    {
        [$direct, $roots] = self::grants();

        if( !$direct && !$roots ) {
            return null;
        }

        $query = Page::select( 'id' )->whereKey( $direct )->toBase(); // no direct pages must match no pages

        if( $roots ) {
            // starts from the sub-tree roots so only their sub-trees are read, and matches the current
            // tree bounds, so the grant follows moved pages; deleted_at enables the
            // (deleted_at, tenant_id, _lft) index, otherwise the _lft range of all tenants is read
            $table = ( new Page() )->getTable();
            $query->union( $query->newQuery()->from( $table, 'root' )
                ->join( $table . ' as sub', fn( $join ) => $join->on( 'sub.tenant_id', '=', 'root.tenant_id' )
                    ->whereNull( 'sub.deleted_at' )
                    ->on( 'sub.' . NestedSet::LFT, '>=', 'root.' . NestedSet::LFT )
                    ->on( 'sub.' . NestedSet::LFT, '<=', 'root.' . NestedSet::RGT )
                )
                ->where( 'root.tenant_id', Tenancy::value() )
                ->whereIn( 'root.id', $roots )
                ->select( 'sub.id' )
            );
        }

        return $query;
    }


    /**
     * Creates the audit event of a created or revoked access link.
     */
    private static function audit( string $action, ?Authenticatable $user, string $page = '', string $variant = '',
        bool $descendants = false, int $expires = 0 ) : LinkChanged
    {
        $request = app()->bound( 'request' ) ? app( 'request' ) : null;

        return new LinkChanged(
            action: $action,
            actorEmail: (string) data_get( $user, 'email' ),
            pageId: $page,
            variantId: $variant,
            descendants: $descendants,
            expires: $expires,
            ip: (string) ( $request?->ip() ?? '' ),
            userAgent: (string) ( $request?->userAgent() ?? '' ),
            tenant: Tenancy::value(),
        );
    }


    /**
     * Returns the time when the last grant in the cookie expires.
     *
     * The cookie also contains the grants of other tenants, so it lasts until the last grant of all tenants expires.
     *
     * @param array<array-key, mixed> $links Grants as stored in the cookie
     * @return int Unix timestamp
     */
    private static function expires( array $links ) : int
    {
        $max = 0;

        foreach( $links as $types ) {
            foreach( (array) $types as $list ) {
                foreach( (array) $list as $item ) {
                    $max = max( $max, (int) ( $item[0] ?? 0 ) );
                }
            }
        }

        return $max;
    }


    /**
     * Returns the IDs of the pages and sub-tree roots of the valid grants in the cookie.
     *
     * @return array{0: list<array-key>, 1: list<array-key>} Page IDs and sub-tree root IDs
     */
    private static function grants() : array
    {
        $grants = (array) ( SignedCookie::get( self::COOKIE )[Tenancy::value()] ?? [] );
        $result = [];

        foreach( ['page', 'tree'] as $type ) {
            $valid = array_keys( array_filter( (array) ( $grants[$type] ?? [] ), fn( $grant ) => self::valid( ...$grant ) ) );
            sort( $valid, SORT_STRING ); // same grants in any order give the same scope
            $result[] = $valid;
        }

        return $result;
    }
}
