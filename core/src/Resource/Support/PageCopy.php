<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Resource\Support;

use Aimeos\Cms\Action;
use Aimeos\Cms\Database\PageLangs;
use Aimeos\Cms\DB;
use Aimeos\Cms\Exceptions\ConflictException;
use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Tenancy;
use Aimeos\Nestedset\NestedSet;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;


/**
 * Copies a page and its sub-pages with all language variants, use a new instance for each copy.
 *
 * @internal Use Pages::copy() which checks the permission, locks the page tree and updates the search index
 *
 * @phpstan-type CopyRecords array{variant: array<string, mixed>, version: array<string, mixed>, refs: array<string, array<int, string>>}
 */
final class PageCopy
{
    /** @var array<int, array<string, mixed>> Records of the copied pages waiting for their insert */
    private array $inserts = [];

    /** @var array<string, array<string, bool>> Used paths by domain including the ones of the copies */
    private array $known = [];

    /** @var array<string, array<string, string>> Languages by domain and path whose candidates are all in $known */
    private array $loaded = [];

    /** @var array<string, int> Next free left values by original page ID */
    private array $next = [];

    /** @var array<string, array<string, mixed>> Records of all copied pages by original page ID */
    private array $nodes = [];

    /** @var array<int, CopyRecords> Records of the copied variants waiting for their insert */
    private array $rows = [];


    /**
     * Initializes the copy.
     *
     * @param \Closure(PageView, string|null, string|null): Page $create Inserts the copy of the root page before the sibling or below the parent page
     * @param string $editor Name of the editor
     * @param Authenticatable|null $user Authenticated user for the references of variants without versions
     */
    public function __construct( private \Closure $create, private string $editor, private ?Authenticatable $user )
    {
    }


    /**
     * Copies the page and its sub-pages with all language variants.
     *
     * Only the copy of the root page is placed by the nested set, the sub-pages are inserted in
     * bulk into the gap opened once for the whole subtree.
     *
     * @param string $id Page UUID
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @return array{0: PageView, 1: array<int, string>} Copy of the root page and IDs of the copied pages
     */
    public function tree( string $id, ?string $ref, ?string $parent ) : array
    {
        [$rootId, $pages, $variants, $sizes] = $this->subtree( $id );
        [$this->known, $this->loaded] = Paths::known( $variants->collapse() );
        $copy = null;

        // the latest versions with the content are loaded and the copies inserted per chunk to limit the memory
        foreach( $pages->chunk( Base::CHUNK ) as $chunk )
        {
            $versions = $this->versions( $variants->only( $chunk->pluck( 'id' )->all() )->collapse() );

            foreach( $chunk as $orig )
            {
                $oid = (string) $orig->id;
                $list = $variants->get( $oid );

                // pages whose parent isn't copied would be placed at the target position otherwise
                if( !$list || !isset( $sizes[$oid] ) ) {
                    continue;
                }

                $page = null;

                // the source variant first because the page gets its language as source, otherwise the first one
                foreach( $list->sortBy( fn( $v ) => $v->lang !== $orig->source ) as $variant )
                {
                    [$data, $aux, $refs] = $this->data( $variant, $versions->get( (string) $variant->latest_id ) );

                    if( !$page && $oid === $rootId )
                    {
                        $copy = $page = $this->root( $oid, $variant, $data, $aux, $refs, $sizes[$oid], $ref, $parent );
                        continue;
                    }

                    if( !$page ) {
                        $this->node( $variant->lang, $oid, (string) $orig->parent_id, $sizes[$oid] );
                    }

                    $this->rows[] = $row = $this->row( (string) $this->nodes[$oid]['id'], $variant, $data, $aux, $refs );

                    if( !$page )
                    {
                        $page = ( new PageView() )->newFromBuilder( ['id' => $this->nodes[$oid]['id'], 'latest_id' => $row['version']['id']] );
                        $page->setRelation( 'latest', ( new Version() )->newFromBuilder( $row['version'] ) );
                    }
                }

                $page?->announce( Action::Added, $this->editor );
            }

            $this->flush();
        }

        if( !$copy ) {
            throw new ConflictException( __( 'Page ":id" has not been copied', ['id' => $id] ) );
        }

        $ids = array_map( fn( $node ) => (string) $node['id'], $this->nodes );

        $this->access( $ids );

        return [$copy, array_values( $ids )];
    }


    /**
     * Copies the access restrictions of the pages to their copies.
     *
     * @param array<string, string> $ids IDs of the copied pages as values and the IDs of the original pages as keys
     */
    private function access( array $ids ) : void
    {
        $rows = [];
        $now = now()->startOfSecond();
        $tenant = Tenancy::value();

        foreach( array_chunk( array_keys( $ids ), PageAccess::CHUNK_SIZE ) as $chunk )
        {
            foreach( PageAccess::select( 'page_id', 'value' )->whereIn( 'page_id', $chunk )->toBase()->get() as $access )
            {
                $rows[] = [
                    'page_id' => $ids[(string) $access->page_id],
                    'tenant_id' => $tenant,
                    'value' => (string) $access->value,
                    'editor' => $this->editor,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::insertRows( PageAccess::query()->toBase(), $rows );
    }


    /**
     * Returns the version data, content and references of the copy of a page variant.
     *
     * @param PageVariant $variant Original page variant
     * @param Version|null $version Latest version of the variant with its file and element references
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, array<int, string>>} Data, aux and references
     */
    private function data( PageVariant $variant, ?Version $version ) : array
    {
        $data = (array) ( $version->data ?? $variant->only( PageVariant::DATA_FIELDS ) );
        $aux = (array) ( $version->aux ?? PageVariant::select( 'id', 'content', 'meta', 'config' )
            ->findOrFail( $variant->id )->only( ['content', 'meta', 'config'] ) );
        $domain = (string) ( $data['domain'] ?? $variant->domain );

        $data['lang'] = $variant->lang;
        $data['domain'] = $domain;
        $data['path'] = Paths::unique( $domain, (string) ( $data['path'] ?? $variant->path ), $variant->lang, $this->known, $this->loaded );

        $refs = $version ? [
            'files' => $version->files->pluck( 'id' )->all(),
            'elements' => $version->elements->pluck( 'id' )->all(),
        ] : Refs::page( $aux, $this->user );

        return [$data, $aux, $refs];
    }


    /**
     * Inserts the copied pages, their variants, versions and the references of the versions and resets the lists.
     */
    private function flush() : void
    {
        if( empty( $this->rows ) ) {
            return;
        }

        $pivots = [];
        $version = new Version();

        foreach( $this->rows as $row )
        {
            foreach( $row['refs'] as $relation => $ids )
            {
                $rel = $version->reference( $relation );

                foreach( array_unique( $ids ) as $refId ) {
                    $pivots[$rel->getTable()][] = [$rel->getForeignPivotKeyName() => $row['version']['id'], $rel->getRelatedPivotKeyName() => $refId];
                }
            }
        }

        // the pages first because of the foreign keys of the variants and versions before their references
        DB::insertRows( Page::withoutGlobalScopes()->toBase(), $this->inserts );
        DB::insertRows( Version::query()->toBase(), array_column( $this->rows, 'version' ) );
        DB::insertRows( PageVariant::query()->toBase(), array_column( $this->rows, 'variant' ) );
        PageLangs::sync( array_column( array_column( $this->rows, 'variant' ), 'page_id' ) );

        foreach( $pivots as $table => $list ) {
            DB::insertRows( $version->getConnection()->table( $table ), $list );
        }

        $this->inserts = $this->rows = [];
    }


    /**
     * Adds the record of a copied page to insert into the gap of the copied subtree.
     *
     * @param string $lang Source language of the copied page
     * @param string $id ID of the original page
     * @param string $pid ID of the original parent page
     * @param int $size Number of copied pages in the subtree of the page including itself
     */
    private function node( string $lang, string $id, string $pid, int $size ) : void
    {
        $parent = $this->nodes[$pid];
        $lft = $this->next[$pid];
        $this->next[$pid] = $lft + 2 * $size;
        $this->next[$id] = $lft + 1;

        $node = ( new Page() )->forceFill( [
            'id' => ( new Page() )->newUniqueId(),
            'tenant_id' => Tenancy::value(),
            'source' => $lang,
        ] );
        $node->rawNode( $lft, $lft + 2 * $size - 1, (string) $parent['id'], (int) $parent[NestedSet::DEPTH] + 1 );
        $node->updateTimestamps();

        $this->inserts[] = $this->nodes[$id] = $node->getAttributes();
    }


    /**
     * Inserts the copy of the root page at the target position and opens the gap for its copied sub-pages.
     *
     * @param string $id ID of the original root page
     * @param PageVariant $variant Source variant of the root page
     * @param array<string, mixed> $data Version data of the copied variant
     * @param array<string, mixed> $aux Content, meta and config of the copied variant
     * @param array<string, array<int, string>> $refs File and element IDs referenced by the version
     * @param int $size Number of copied pages in the subtree including the root page
     * @param string|null $ref Sibling page ID to insert before
     * @param string|null $parent Parent page ID to append to
     * @return PageView Copied page
     */
    private function root( string $id, PageVariant $variant, array $data, array $aux, array $refs,
        int $size, ?string $ref, ?string $parent ) : PageView
    {
        $page = new PageView();
        // copies are disabled until published because the live columns come from the draft
        $page->forceFill( ['status' => 0] + PageRows::data( $data ) + [
            'source' => $variant->lang,
            'hashes' => $variant->hashes,
            'stale' => $variant->stale,
            'editor' => $this->editor,
        ] );

        $node = ( $this->create )( $page, $ref, $parent );

        if( $size > 1 && ( $rgt = $node->getRgt() ) !== null )
        {
            $node->newNestedSetQuery()->makeGap( $rgt, 2 * ( $size - 1 ) );
            $node->refreshNode();
            $page->synced( $node );
        }

        $this->nodes[$id] = $node->getAttributes();
        $this->next[$id] = (int) $this->nodes[$id][NestedSet::LFT] + 1;

        return PageRows::addVersion( $page, $data, $aux, $this->editor, $refs );
    }


    /**
     * Returns the records of the page variant copy and its first version.
     *
     * @param string $pageId ID of the copied page
     * @param PageVariant $variant Original page variant
     * @param array<string, mixed> $data Version data of the copied variant
     * @param array<string, mixed> $aux Content, meta and config of the copied variant
     * @param array<string, array<int, string>> $refs File and element IDs referenced by the version
     * @return CopyRecords Records to insert
     */
    private function row( string $pageId, PageVariant $variant, array $data, array $aux, array $refs ) : array
    {
        $copy = PageRows::row( $pageId, ['status' => 0] + PageRows::data( $data ) + [
            'hashes' => (array) $variant->hashes,
            'stale' => (bool) $variant->stale,
            'editor' => $this->editor,
        ] );

        // same as the "saving" event of the versions which isn't fired for bulk inserts
        $version = ( new Version() )->forceFill( [
            'tenant_id' => Tenancy::value(),
            'versionable_type' => PageVariant::class,
            'versionable_id' => $copy['id'],
            'lang' => $data['lang'] ?? $variant->lang,
            'data' => array_replace( $data, ['scheduled' => 0] ),
            'aux' => $aux,
            'editor' => $this->editor,
        ] );
        $version->setUniqueIds();
        $version->setCreatedAt( $version->freshTimestamp() );

        $copy['latest_id'] = $version->id;

        return ['variant' => $copy, 'version' => $version->getAttributes(), 'refs' => array_filter( $refs )];
    }


    /**
     * Returns the number of copied pages in the subtree of each page copied below the root page.
     *
     * Pages are only copied if they have variants and their parent page is copied too.
     *
     * @param Collection<int, PageView> $pages Pages of the subtree in tree order
     * @param array<string, mixed> $available IDs of the pages with variants as keys
     * @param string $rootId ID of the root page of the subtree
     * @return array<string, int> Number of copied pages including the page itself by page ID
     */
    private function sizes( Collection $pages, array $available, string $rootId ) : array
    {
        $sizes = [];

        foreach( $pages as $page )
        {
            $id = (string) $page->id;

            if( isset( $available[$id] ) && ( $id === $rootId || isset( $sizes[(string) $page->parent_id] ) ) ) {
                $sizes[$id] = 1;
            }
        }

        foreach( $pages->reverse() as $page )
        {
            $id = (string) $page->id;

            if( $id !== $rootId && isset( $sizes[$id], $sizes[(string) $page->parent_id] ) ) {
                $sizes[(string) $page->parent_id] += $sizes[$id];
            }
        }

        return $sizes;
    }


    /**
     * Loads the pages and variants of the subtree and the number of copied pages per page.
     *
     * @param string $id ID of the root page of the subtree
     * @return array{0: string, 1: Collection<int, PageView>, 2: Collection<array-key, Collection<int, PageVariant>>, 3: array<string, int>}
     *  Root ID, pages in tree order, variants by page ID and copy sizes
     * @throws ConflictException If the root page has no variants
     */
    private function subtree( string $id ) : array
    {
        $root = PageView::select( 'id', 'tenant_id', NestedSet::LFT, NestedSet::RGT )->findOrFail( $id );
        $rootId = (string) $root->id;

        $pages = PageRows::views( PageView::select( 'id', 'parent_id', 'source', NestedSet::LFT, NestedSet::RGT, NestedSet::DEPTH )
            ->where( NestedSet::LFT, '>=', $root->getLft() )
            ->where( NestedSet::RGT, '<=', $root->getRgt() )
            ->orderBy( NestedSet::LFT )
            ->get() );

        PageView::checkBulk( $pages->count() );

        $variants = PageVariant::select( ['id', 'page_id', 'lang', 'latest_id', 'hashes', 'stale', ...PageVariant::DATA_FIELDS] )
            ->whereIn( 'page_id', $pages->pluck( 'id' )->all() )
            ->orderBy( 'lang' )->get();

        $sizes = $this->sizes( $pages, $variants->pluck( 'page_id', 'page_id' )->all(), $rootId );

        if( !isset( $sizes[$rootId] ) ) {
            throw new ConflictException( __( 'Page ":id" has no variants', ['id' => $id] ) );
        }

        return [$rootId, $pages, $variants->toBase()->groupBy( 'page_id' ), $sizes];
    }


    /**
     * Returns the latest versions of the page variants with their file and element references.
     *
     * @param Collection<int, PageVariant> $variants Page variants
     * @return Collection<string, Version> Versions by ID
     */
    private function versions( Collection $variants ) : Collection
    {
        return $variants->pluck( 'latest_id' )->filter()->chunk( DB::IN_SIZE )
            ->flatMap( fn( $chunk ) => Version::with( ['files:id', 'elements:id'] )->whereIn( 'id', $chunk->all() )->get() )
            ->keyBy( 'id' );
    }
}
