<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Models;

use Aimeos\Cms\Access;
use Aimeos\Cms\Concerns\Connection;
use Aimeos\Cms\Concerns\Tenancy as HasTenancy;
use Aimeos\Cms\DB;
use Aimeos\Cms\Events\AccessChanged;
use Aimeos\Cms\Exception;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Query\Literal;
use Aimeos\Cms\Invalidation;
use Aimeos\Cms\Links;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Utils;
use Aimeos\Nestedset\NestedSet;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Aimeos\Cms\Tenancy;


/**
 * One explicit frontend access rule for a page.
 *
 * The absence of rows means public access. An empty value allows an authenticated
 * user of the current tenant; otherwise any value granted by Access allows the page
 * to be viewed.
 *
 * @property string $page_id
 * @property string $tenant_id
 * @property string $value
 * @property string $editor
 * @property-read PageView $page
 */
class PageAccess extends Model
{
    use Connection;
    use HasTenancy;

    public const CHUNK_SIZE = 250;
    public $incrementing = false;

    private const MAX_VALUES = 250;

    protected $table = 'cms_page_access';
    protected $fillable = ['page_id', 'value', 'editor'];


    /**
     * Adds frontend access decisions to a page query without loading rule rows.
     *
     * @param Builder<covariant PageView> $query
     */
    public static function flags( Builder $query, ?Authenticatable $user ) : void
    {
        $rules = self::rules( $user );

        self::exists( $query, 'access_exists' );

        // without rules, no page is explicitly allowed and access_allowed stays unset (FALSE)
        if( $rules ) {
            self::exists( $query, 'access_allowed', $rules );
        }
    }


    /**
     * Adds a boolean column telling if the pages have access rules matching the constraints.
     *
     * Replaces withExists() which selects "exists(...)" in Laravel 12, a syntax SQL Server doesn't support.
     *
     * @param Builder<covariant PageView> $query
     * @param string $alias Name of the boolean column
     * @param (\Closure(Builder<self>): void)|null $constraints Additional conditions for the access rules
     */
    public static function exists( Builder $query, string $alias, ?\Closure $constraints = null ) : void
    {
        $sub = self::query()->whereColumn( 'cms_page_access.page_id', $query->qualifyColumn( 'id' ) );

        if( $constraints ) {
            $sub->where( $constraints );
        }

        if( is_null( $query->getQuery()->columns ) ) {
            $query->select( $query->qualifyColumn( '*' ) );
        }

        $grammar = $query->getQuery()->getGrammar();
        $sql = 'case when exists(' . $sub->toSql() . ') then 1 else 0 end as ' . $grammar->wrap( $alias );

        $query->addSelect( new Literal( $sql ) )->addBinding( $sub->getBindings(), 'select' )->withCasts( [$alias => 'bool'] );
    }


    /**
     * Limits a query to pages visible to the frontend user.
     *
     * @param Builder<covariant PageView> $query
     */
    public static function apply( Builder $query, ?Authenticatable $user ) : void
    {
        if( !( $rules = self::rules( $user ) ) ) {
            $query->wherePublic();
            return;
        }

        $query->where( function( Builder $query ) use ( $rules ) {
            $query->whereDoesntHave( 'access' )
                ->orWhereHas( 'access', $rules );
        } );
    }


    /**
     * Rejects the request if the page loaded with flags() is restricted for the frontend user.
     *
     * @throws AuthenticationException If no user is authenticated
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException If the user isn't allowed
     */
    public static function check( PageView $page, ?Authenticatable $user ) : void
    {
        if( $page->access_exists && !$page->access_allowed ) {
            $user ? abort( 403 ) : throw new AuthenticationException();
        }
    }


    /**
     * Returns the page owning this explicit frontend access rule.
     *
     * @return BelongsTo<PageView, $this>
     */
    public function page() : BelongsTo
    {
        return $this->belongsTo( PageView::class, 'page_id' );
    }


    /**
     * Replaces the immediate frontend access state for pages.
     *
     * NULL makes pages public, an empty list requires authentication and a
     * non-empty list grants access through any listed value.
     *
     * @param iterable<string> $ids Page IDs
     * @param array<int, mixed>|null $access Canonical access state
     */
    public static function set( iterable $ids, ?array $access, ?Authenticatable $user = null,
        bool $descendants = false ) : int
    {
        Permission::check( 'page:access', $user );

        $ids = PageView::bulkIds( $ids );
        sort( $ids, SORT_STRING );

        if( $descendants && count( $ids ) !== 1 ) {
            throw new Exception( __( 'Descendant access changes require exactly one root page.' ) );
        }

        $values = $access === null ? null : self::normalize( $access );

        [$pages, $changed, $reindex] = DB::transaction( function() use ( $descendants, $ids, $user, $values ) {
            $root = $descendants ? self::root( $ids[0] ) : null;
            $pages = $root ? self::subtree( $root ) : self::pages( $ids );
            PageView::checkBulk( count( $pages ) );

            [$changed, $reindex, $existing] = self::changes( $pages, $values, $root );

            if( $values !== null && count( $changed ) * max( 1, count( $values ) ) > PageView::MAX_BULK ) {
                throw new Exception( __( 'No more than :max page access assignments may be changed at once.', ['max' => PageView::MAX_BULK] ) );
            }

            if( $changed && $values === null ) {
                self::deleteAccess( $changed );
            }
            elseif( $changed ) {
                self::replaceAccess( $changed, $existing, $values, Utils::editor( $user ) );
            }

            return [$pages, $changed, $reindex];
        } );

        if( $changed )
        {
            Invalidation::routes( self::routes( $changed ) );

            if( Scout::usesExternalSearch() ) {
                Scout::index( PageView::class, $reindex );
            }

            AccessChanged::dispatch( Tenancy::value(), $changed, $values, Utils::editor( $user ) );
        }

        return count( $pages );
    }


    /**
     * Returns the access values used by page restrictions of the current tenant.
     *
     * Rules of trashed pages are included because they apply again when the page is restored.
     *
     * @return array<int, string> Sorted access values without the empty value requiring authentication only
     */
    public static function used() : array
    {
        return self::where( 'value', '!=', '' )->distinct()->orderBy( 'value' )->pluck( 'value' )->map( strval( ... ) )->all();
    }


    /**
     * Returns the canonical frontend access state for explicit rules.
     *
     * @param iterable<int, PageAccess|\stdClass> $rules Rule models or plain rows with the value
     * @return list<string>|null
     */
    public static function values( iterable $rules ) : ?array
    {
        $values = [];

        foreach( $rules as $rule )
        {
            if( ( $value = (string) $rule->value ) === '' ) {
                return [];
            }

            $values[] = $value;
        }

        if( !$values ) {
            return null;
        }

        $values = array_values( array_unique( $values ) );
        sort( $values, SORT_STRING );

        return $values;
    }


    /**
     * Returns the pages whose access state differs from the new one.
     *
     * @param list<string> $pages IDs of the pages to update
     * @param array<int, string>|null $values New access state
     * @param PageView|null $root Root page if the pages are its subtree
     * @return array{0: list<string>, 1: list<string>, 2: list<string>} IDs of the changed pages, of the pages switching
     *  between public and restricted and of the changed pages which have access rows
     */
    private static function changes( array $pages, ?array $values, ?PageView $root = null ) : array
    {
        $current = self::currentValues( $pages, $root );
        $restricted = $values !== null;
        $changed = $reindex = $existing = [];

        foreach( $pages as $id )
        {
            if( ( $current[$id] ?? null ) === $values ) {
                continue;
            }

            $changed[] = $id;

            if( array_key_exists( $id, $current ) ) {
                $existing[] = $id;
            }

            if( array_key_exists( $id, $current ) !== $restricted ) {
                $reindex[] = $id;
            }
        }

        return [$changed, $reindex, $existing];
    }


    /**
     * Returns the canonical explicit access state keyed by page ID.
     *
     * Pages without an entry are public and therefore absent from the result.
     *
     * @param list<string> $ids
     * @param PageView|null $root Root page if the IDs are its subtree
     * @return array<string, list<string>>
     */
    private static function currentValues( array $ids, ?PageView $root = null ) : array
    {
        // one query for the subtree range, the IN lists of the ID chunks are slow on SQL Server
        $queries = $root
            ? [self::whereIn( 'page_id', Page::select( 'id' )->whereDescendantOrSelf( $root ) )]
            : array_map( fn( $chunk ) => self::whereIn( 'page_id', $chunk ), array_chunk( $ids, self::CHUNK_SIZE ) );

        $result = [];

        foreach( $queries as $query )
        {
            // plain rows, creating a model for each rule of large subtrees is slow
            foreach( $query->toBase()->get( ['page_id', 'value'] )->groupBy( 'page_id' ) as $id => $rules ) {
                $result[(string) $id] = (array) self::values( $rules );
            }
        }

        return $result;
    }


    /**
     * Deletes access rows for the supplied page IDs in bounded chunks.
     *
     * @param list<string> $ids
     */
    private static function deleteAccess( array $ids ) : void
    {
        foreach( array_chunk( $ids, self::CHUNK_SIZE ) as $chunk ) {
            self::whereIn( 'page_id', $chunk )->delete();
        }
    }


    /**
     * Validates and canonicalizes submitted frontend access values.
     *
     * @param array<int, mixed> $values
     * @return list<string>
     */
    private static function normalize( array $values ) : array
    {
        if( !Permission::has( 'access:view' ) ) {
            throw new Exception( __( 'Frontend access restrictions are not available.' ) );
        }

        $result = Access::normalize( $values );

        if( count( $result ) > self::MAX_VALUES ) {
            throw new Exception( __( 'A page may not require more than :max access values.', ['max' => self::MAX_VALUES] ) );
        }

        if( $unknown = array_diff( $result, app( Access::class )->known( $result ) ) ) {
            throw new Exception( __( 'Unknown frontend access value ":value".', ['value' => reset( $unknown )] ) );
        }

        return $result;
    }


    /**
     * Returns the IDs of the existing pages in bounded chunks.
     *
     * @param list<string> $ids
     * @return list<string>
     */
    private static function pages( array $ids ) : array
    {
        $pages = [];

        foreach( array_chunk( $ids, self::CHUNK_SIZE ) as $chunk ) {
            array_push( $pages, ...Nav::whereIn( 'id', $chunk )->pluck( 'id' )->map( strval( ... ) )->all() );
        }

        // SQL Server sorts UUIDs differently, so sort in PHP for the same order on all databases
        sort( $pages, SORT_STRING );
        return $pages;
    }


    /**
     * Replaces access rows for the supplied pages.
     *
     * @param list<string> $ids
     * @param list<string> $existing IDs of the pages which have access rows
     * @param array<int, string> $values
     */
    private static function replaceAccess( array $ids, array $existing, array $values, string $editor ) : void
    {
        $now = now()->startOfSecond();
        $model = new self();
        $table = $model->getConnection()->table( $model->getTable() );
        $tenant = Tenancy::value();

        self::deleteAccess( $existing );

        $rows = [];

        foreach( $ids as $id )
        {
            foreach( $values ?: [''] as $value )
            {
                $rows[] = [
                    'page_id' => $id,
                    'tenant_id' => $tenant,
                    'value' => $value,
                    'editor' => $editor,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::insertRows( $table, $rows );
    }


    /**
     * Returns the access-rule predicate for a tenant-valid frontend user and the opened access links.
     *
     * @return (\Closure(Builder<PageAccess>): void)|null
     */
    private static function rules( ?Authenticatable $user ) : ?\Closure
    {
        $values = $user && Tenancy::allows( $user, Tenancy::value() ) ? app( Access::class )->allowed( $user ) : null;
        $pages = Links::pages();

        if( $values === null && $pages === null ) {
            return null;
        }

        return function( Builder $query ) use ( $values, $pages ) : void {
            if( $values !== null ) {
                $query->where( 'value', '' );
            }

            if( $values ) {
                $query->orWhereIn( 'value', $values );
            }

            // access links grant the pages regardless of their rules, also the ones for authenticated users only
            if( $pages !== null ) {
                $query->orWhereIn( 'page_id', $pages );
            }
        };
    }


    /**
     * Returns the root page of a recursive access mutation.
     */
    private static function root( string $id ) : PageView
    {
        return PageView::query()
            ->select( 'id', 'tenant_id', NestedSet::LFT, NestedSet::RGT )
            ->whereKey( $id )
            ->firstOrFail();
    }


    /**
     * Returns the page IDs of a bounded subtree for a recursive access mutation.
     *
     * @return list<string>
     */
    private static function subtree( PageView $root ) : array
    {
        return array_values( Nav::query()
            ->whereDescendantOrSelf( $root )
            ->orderBy( NestedSet::LFT )
            ->limit( PageView::MAX_BULK + 1 )
            ->pluck( 'id' )->map( strval( ... ) )->all() );
    }


    /**
     * Returns the routes of all language variants of the pages, whose cached responses must be invalidated.
     *
     * @param list<string> $ids Page IDs
     * @return array<string, list<string>> URL paths grouped by domain
     */
    private static function routes( array $ids ) : array
    {
        $paths = [];

        foreach( array_chunk( $ids, DB::IN_SIZE ) as $chunk )
        {
            // plain rows, creating a model for each variant of large subtrees is slow
            foreach( PageVariant::whereIn( 'page_id', $chunk )->toBase()->get( ['domain', 'path'] ) as $row ) {
                $paths[(string) $row->domain][] = (string) $row->path;
            }
        }

        return $paths;
    }
}
