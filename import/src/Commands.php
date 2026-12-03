<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Concerns\ChangesAccess;
use Aimeos\Cms\Concerns\CommitsInBatches;
use Aimeos\Cms\Concerns\ImportsFiles;
use Aimeos\Cms\Concerns\ReadsOptions;
use Aimeos\Cms\Concerns\ReportsResults;
use Aimeos\Cms\Concerns\SavesVariants;
use Aimeos\Cms\Concerns\WritesDates;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Replace;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Import\Tally;
use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;


abstract class Commands extends Command
{
    use ChangesAccess;
    use CommitsInBatches;
    use ImportsFiles;
    use ReadsOptions;
    use ReportsResults;
    use SavesVariants;
    use WritesDates;

    /** Maximum number of pages and files kept by prefetchPages() and prefetchFiles() */
    protected const PREFETCH_SIZE = DB::IN_SIZE * 4;
    /** Maximum number of files downloaded before the records using them are imported */
    protected const DOWNLOAD_SIZE = 50;
    /** Page attributes kept by slim() */
    protected const SLIM_KEYS = ['id', 'variant_id', 'parent_id', 'tenant_id', 'lang', 'domain', 'path'];
    /** Message shown at the end of a dry run */
    protected const DRY_RUN = 'Dry run complete. No changes were made.';

    protected string $connection;
    protected string $domain;
    protected string $editor;
    protected string $fileBase;
    protected string $lang;
    /** @var Collection<int|string, string> Packed IDs, language and URL of the imported pages by source record ID */
    protected Collection $createdPages;
    /** @var array<int|string, string>|null Previous entries of the imported pages replaced during guard() by source record ID or NULL outside of guard() */
    protected ?array $replacedPages = null;
    /** TRUE to keep the imported pages for looking them up by the ID of their source record */
    protected bool $keepPages = true;
    /** FALSE to keep only the source record IDs of the imported pages if createdPage() and createdPath() aren't used */
    protected bool $slimPages = true;
    /** @var array<string, bool> IDs of the pages created or updated by this import */
    protected array $usedPages = [];
    /** @var array<string, array<string, PageView|null>> Pages fetched at once by domain and URL path without slashes, NULL if no page uses the URL, each one is used once */
    protected array $domainPages = [];
    /** @var array<string, Page> Nodes of the parent pages the pages were created or moved below by page ID */
    protected array $parentNodes = [];
    /** TRUE if the root page was created by this import */
    protected bool $newRoot = false;
    /** TRUE if the records replace the redirect pages of previous imports which use their URL now, like the source CMS shows the record instead */
    protected bool $replacesRedirects = false;
    /** Counts the saved pages of the imported records */
    protected Tally $tally;


    /**
     * Initializes the lists which are used by transaction() before init() is called.
     */
    public function __construct()
    {
        parent::__construct();

        $this->createdPages = Collection::make();
        $this->tally = new Tally();
    }


    /**
     * Reads the common options, sets up the tenant and checks the source database connection.
     *
     * @param string $label Name of the source system
     * @param string $prefix Prefix of the database environment variables, the upper case label if empty
     * @return bool TRUE if the source database is available, FALSE if not
     */
    protected function init( string $label, string $prefix = '' ): bool
    {
        $this->connection = $this->stringOption( 'connection' );
        $this->domain = $this->stringOption( 'domain' );
        $this->lang = $this->stringOption( 'lang' );
        $this->editor = $this->stringOption( 'editor' );
        $this->fileBase = rtrim( $this->stringOption( 'file-base' ), '/' );
        $this->createdPages = Collection::make();
        $this->resetAccess();
        $this->resetDates();
        $this->resetFiles();
        $this->resetReports();
        $this->resetVariants();
        $this->domainPages = $this->usedPages = $this->parentNodes = [];
        $this->replacedPages = null;
        $this->newRoot = false;
        $this->tally = new Tally();

        if( $tenant = $this->stringOption( 'tenant' ) ) {
            Tenancy::set( $tenant );
        }

        if( ( $reason = Database::check( $this->connection ) ) === null ) {
            return true;
        }

        $this->connectionHelp( $label, $prefix ?: strtoupper( $label ), strtolower( $label ), $reason );
        return false;
    }


    /**
     * Writes the dates of the source records and keeps the lists of the created and reused files small before the batch is committed.
     */
    protected function committing(): void
    {
        $this->writeDates();
        $this->forgetFiles();
    }


    /**
     * Shows the error and an example of the source database connection.
     *
     * @param string $label Name of the source CMS, e.g. "WordPress"
     * @param string $prefix Prefix of the environment variables, e.g. "WP"
     * @param string $db Default database name
     * @param string $reason Error message of the failed connection
     */
    protected function connectionHelp( string $label, string $prefix, string $db, string $reason ): void
    {
        $conn = $this->connection;

        $this->error( "Cannot connect to {$label} database using connection \"{$conn}\": {$reason}" );
        $this->error( "Add a \"{$conn}\" connection to config/database.php, e.g.:" );
        $this->line( "  '{$conn}' => [" );
        $this->line( "      'driver' => 'mysql'," );
        $this->line( "      'host' => env('{$prefix}_DB_HOST', '127.0.0.1')," );
        $this->line( "      'database' => env('{$prefix}_DB_DATABASE', '{$db}')," );
        $this->line( "      'username' => env('{$prefix}_DB_USERNAME', 'root')," );
        $this->line( "      'password' => env('{$prefix}_DB_PASSWORD', '')," );
        $this->line( "  ]" );
    }


    /**
     * Creates the page below the parent and publishes its first version.
     *
     * @param array<string, mixed> $pageData Page data from pageData()
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>} $content Content elements, file IDs, shared element IDs and meta data
     * @param PageView|null $parent Parent page or NULL for a root page
     * @param string|null $created Creation date of the source record
     */
    protected function createPage( array $pageData, array $content, ?PageView $parent = null, ?string $created = null ): PageView
    {
        if( $parent ) {
            // consecutive pages are mostly created below the same parent, so its tree node is loaded once
            $parent->setRelation( 'page', $this->parentNode( $parent ) );
        }

        // the new page is stored with the content and meta data published by createVersion()
        $page = Pages::create( $pageData, $content['elements'], $parent, $created, $content['meta'] ?? [] );
        // a page prefetched for the URL before is outdated
        $path = trim( (string) ( $pageData['path'] ?? '' ), '/' );
        unset( $this->domainPages[(string) ( $pageData['domain'] ?? '' )][$path] );
        $this->createVersion( $page, $pageData, $content );

        return $page;
    }


    /**
     * Creates and publishes a page version with its files.
     *
     * @param array<string, mixed> $pageData Page data from pageData()
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>} $content Content elements, file IDs, shared element IDs and meta data
     */
    protected function createVersion( PageView $page, array $pageData, array $content ): void
    {
        $aux = Pages::aux( $content['elements'], $content['meta'] ?? [] );

        Pages::publish( $page, $pageData, $aux, $content['fileIds'], $content['elementIds'] ?? [], (string) ( $pageData['lang'] ?? $this->lang ), $this->editor );
    }


    /**
     * Creates the page below the parent or updates the one of a previous import with the same URL.
     *
     * Pages of previous imports are restored if they are trashed, moved below the parent and get
     * no new version if nothing changed. Pages saved before by this import aren't overwritten.
     *
     * @param string $slug URL path of the page
     * @param array<string, mixed> $pageData Page data from pageData()
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>} $content Content elements, file IDs, shared element IDs and meta data
     * @param PageView $parent Parent page
     * @param string|null $created Creation date of the source record for new pages
     * @return array{page: PageView, status: Status} Saved page and its status
     * @throws \RuntimeException If the URL is used by a page which wasn't imported, was changed since or was saved by this import
     */
    protected function savePage( string $slug, array $pageData, array $content, PageView $parent, ?string $created = null ): array
    {
        return $this->storePage( $this->previousPage( $slug ), $pageData, $content, $parent, $created );
    }


    /**
     * Creates the page below the parent or moves the existing page below and publishes a new version if anything changed.
     *
     * @param PageView|null $page Existing page already marked as used or NULL to create a new one
     * @param array<string, mixed> $pageData Page data from pageData()
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>} $content Content elements, file IDs, shared element IDs and meta data
     * @param PageView $parent Parent page
     * @param string|null $created Creation date of the source record for new pages
     * @return array{page: PageView, status: Status} Saved page and its status
     */
    protected function storePage( ?PageView $page, array $pageData, array $content, PageView $parent, ?string $created = null ): array
    {
        if( !$page )
        {
            $page = $this->createPage( $pageData, $content, $parent, $created );
            $this->markUsed( $page );

            return ['page' => $page, 'status' => Status::Imported];
        }

        $this->moveBelow( $page, $parent );

        return ['page' => $page, 'status' => $this->updateVersion( $page, $pageData, $content )];
    }


    /**
     * Creates the link page below the parent or updates the one of a previous import with the same URL.
     *
     * Only link pages saved by an import with the same editor and language which weren't saved by this
     * import before are updated, see storeLink(). Redirects also replace the page of a record imported
     * before the record became a redirect, e.g. after it was renamed.
     *
     * @param string $slug URL path of the page, looked up in the domain of the page data
     * @param array<string, mixed> $pageData Page data from pageData() including the link target
     * @param PageView $parent Parent page
     * @param Replace $replace Pages of previous imports which become the link page
     * @return array{page: PageView, status: Status}|null Saved page and its status or NULL if the URL is used by another page
     */
    protected function saveLink( string $slug, array $pageData, PageView $parent, Replace $replace = Replace::Links ): ?array
    {
        $domain = is_string( $pageData['domain'] ?? null ) ? $pageData['domain'] : null;
        $page = $this->pageByPath( $slug, $domain );

        if( $page ? !$this->linkReplaceable( $page, $pageData, $parent, $replace ) : $this->usedByTranslation( $slug, $domain ) ) {
            return null;
        }

        return $this->storeLink( $pageData, $parent, $page );
    }


    /**
     * Tests if the page using the URL of the link page can become the link page, see saveLink().
     *
     * Pages saved by this import before are never replaced. Imported pages which aren't link pages are
     * only replaced if allowed by $replace, link pages only if they are owned by the import, see linkOwned().
     *
     * @param PageView $page Page using the URL path of the link page
     * @param array<string, mixed> $pageData Page data from pageData() including the link target
     * @param PageView $parent Parent page of the link page
     * @param Replace $replace Pages of previous imports which become the link page
     */
    protected function linkReplaceable( PageView $page, array $pageData, PageView $parent, Replace $replace ): bool
    {
        if( isset( $this->usedPages[$page->id ?? ''] ) ) {
            return false;
        }

        if( $replace !== Replace::Links && $page->to === '' ) {
            return $this->isImported( $page, is_string( $pageData['lang'] ?? null ) ? $pageData['lang'] : null ) && ( $replace !== Replace::Children || $page->parent_id === $parent->id );
        }

        return $this->linkOwned( $page, $pageData );
    }


    /**
     * Saves the redirect page in its own transaction, counts it and reports it or warns if its URL is used by another page.
     *
     * @param string $path URL path of the redirect
     * @param array<string, mixed> $data Page data from pageData() including the link target
     * @param PageView $parent Parent page
     * @param Tally $tally Counts of the saved redirects
     * @param string $note Additional information shown in the messages, e.g. the domain
     * @param Replace $replace Pages of previous imports which become the redirect page, see saveLink()
     */
    protected function importRedirectPage( string $path, array $data, PageView $parent, Tally $tally, string $note = '', Replace $replace = Replace::Links ): void
    {
        $result = $this->transaction( "redirect /{$path}", fn() => $this->saveLink( $path, $data, $parent, $replace ) ?? false );

        if( $result === false ) {
            $this->warn( "  Skipped redirect: /{$path} (" . ( $note !== '' ? "{$note}, " : '' ) . 'URL is used by another page)' );
        } elseif( $result ) {
            $tally->add( $result['status'] );
            $this->info( '  ' . $result['status']->label() . ": Redirect /{$path} to {$data['to']}" . ( $note !== '' ? " ({$note})" : '' ) );
        }
    }


    /**
     * Tests if the page is a link page saved by an import with the same editor and language, so it can be updated.
     *
     * @param PageView $page Page using the URL path of the link page
     * @param array<string, mixed> $pageData Page data from pageData() including the link target
     */
    protected function linkOwned( PageView $page, array $pageData ): bool
    {
        return $page->to !== '' && $this->isImported( $page, is_string( $pageData['lang'] ?? null ) ? $pageData['lang'] : null );
    }


    /**
     * Creates the link page below the parent or updates the link page of a previous import.
     *
     * Existing pages must be tested by linkOwned() before, they are restored if they are trashed and
     * get no new version if nothing changed.
     *
     * @param array<string, mixed> $pageData Page data from pageData() including the link target
     * @param PageView $parent Parent page
     * @param PageView|null $page Link page using the URL path or NULL to create a new one
     * @return array{page: PageView, status: Status} Saved page and its status
     */
    protected function storeLink( array $pageData, PageView $parent, ?PageView $page ): array
    {
        if( $page )
        {
            $this->markUsed( $page );
            $page = $this->restore( $page );
        }

        return $this->storePage( $page, $pageData, Elements::merge(), $parent );
    }


    /**
     * Returns the page imported before for the record which wasn't changed since the date of the --since option.
     *
     * The page is only moved below the parent page, records without page imported before are imported. Records whose
     * pages are disabled, e.g. by Vanished, or are redirects, e.g. of former URLs, are imported again, see keepable().
     *
     * @param int|string $id ID of the source record
     * @param string $slug URL path of the page
     * @param bool $links TRUE if the records can be imported as link pages, so pages with redirect target are kept too
     * @return array{page: PageView, status: Status}|null Kept page and its status or NULL if the record must be imported
     * @throws \RuntimeException If the URL is used by a page which wasn't imported, was changed since or was saved by this import
     */
    protected function keepPage( int|string $id, string $slug, PageView $parent, bool $links = false ): ?array
    {
        $prefetched = $this->isPrefetched( $slug );

        if( !$this->unchangedSince( $id ) || !( $page = $this->pageByPath( $slug ) ) ) {
            return null;
        }

        if( !$this->keepable( $page, $links ) )
        {
            // the import of the record uses the prefetched page again
            if( $prefetched ) {
                $this->domainPages[$this->domain][trim( $slug, '/' )] = $page;
            }

            return null;
        }

        $page = $this->claim( $page, $slug );
        $this->moveBelow( $page, $parent );

        return ['page' => $page, 'status' => Status::Unchanged];
    }


    /**
     * Tests if the page of a record not changed since the --since date can be kept as imported before.
     *
     * Disabled pages are enabled again by the import of the record, e.g. if Vanished disabled them in an earlier run, and
     * redirects using the URL of the record, e.g. of a former URL, are replaced by its page.
     *
     * @param PageView $page Page using the URL path of the record
     * @param bool $links TRUE if the records can be imported as link pages, so pages with redirect target are kept too
     */
    protected function keepable( PageView $page, bool $links = false ): bool
    {
        return (int) $page->status !== Pages::STATUS_DISABLED && ( $links || (string) $page->to === '' );
    }


    /**
     * Moves the page below the parent page if it's not already one of its children.
     */
    protected function moveBelow( PageView $page, PageView $parent ): void
    {
        if( $page->parent_id !== $parent->id ) {
            $page->page->appendToNode( $this->parentNode( $parent ) )->save();
        }
    }


    /**
     * Returns the tree node of the parent page, which is reused for all pages below the same parent.
     *
     * The nested set refreshes the bounds of the node before it inserts or moves a page below.
     */
    protected function parentNode( PageView $parent ): Page
    {
        if( !isset( $this->parentNodes[$id = (string) $parent->id] ) ) {
            // the nodes stay valid after commits, only the number of nodes is limited for large imports
            $this->parentNodes = Database::limit( $this->parentNodes + [$id => Page::findOrFail( $id )], static::PREFETCH_SIZE );
        }

        return $this->parentNodes[$id];
    }


    /**
     * Returns the page which uses the URL path in the domain of the imported pages including trashed ones.
     *
     * Pages prefetched by prefetchPages() are used once, all others are looked up.
     *
     * @param string $path URL path with or without leading slash
     * @param string|null $domain Domain of the page or NULL for the domain of the imported pages
     */
    protected function pageByPath( string $path, ?string $domain = null ): ?PageView
    {
        $path = trim( $path, '/' );
        $domain ??= $this->domain;

        if( array_key_exists( $path, $this->domainPages[$domain] ?? [] ) )
        {
            $page = $this->domainPages[$domain][$path];
            // the page is outdated after the record using it was saved
            unset( $this->domainPages[$domain][$path] );

            return $page;
        }

        return PageView::withTrashed()->where( 'domain', $domain )->whereIn( 'path', [$path, '/' . $path] )->first();
    }


    /**
     * Fetches the pages which use the URL paths in the domain at once for pageByPath().
     *
     * @param array<int, string> $paths URL paths with or without leading slash
     * @param string|null $domain Domain of the pages or NULL for the domain of the imported pages
     */
    protected function prefetchPages( array $paths, ?string $domain = null ): void
    {
        $domain ??= $this->domain;

        if( ( $pages = Pages::byPaths( $domain, $paths ) ) === [] ) {
            return;
        }

        // pages fetched again are moved to the end, so they aren't the first ones removed by the limit
        $this->domainPages[$domain] = Database::limit( array_diff_key( $this->domainPages[$domain] ?? [], $pages ) + $pages, static::PREFETCH_SIZE, count( $pages ) );
    }


    /**
     * Tests if the page using the URL path in the domain of the imported pages was prefetched, also if no page uses it.
     *
     * @param string $path URL path with or without leading slash
     */
    protected function isPrefetched( string $path ): bool
    {
        return array_key_exists( trim( $path, '/' ), $this->domainPages[$this->domain] ?? [] );
    }


    /**
     * Returns the page prefetched for the URL path in the domain of the imported pages without using it up like pageByPath().
     *
     * @param string $path URL path with or without leading slash
     * @return PageView|null Prefetched page or NULL if no page uses the URL or it wasn't prefetched
     */
    protected function prefetchedPage( string $path ): ?PageView
    {
        return $this->domainPages[$this->domain][trim( $path, '/' )] ?? null;
    }


    /**
     * Returns the IDs of the prefetched pages using the URL paths in the domain of the imported pages.
     *
     * @param iterable<int|string, string> $paths URL paths with or without leading slash
     * @return list<string> IDs of the existing pages
     */
    protected function prefetchedIds( iterable $paths ): array
    {
        $ids = [];

        foreach( $paths as $path )
        {
            if( $page = $this->prefetchedPage( $path ) ) {
                $ids[] = (string) $page->id;
            }
        }

        return $ids;
    }


    /**
     * Fetches the pages of the records and the variants of the existing pages of the translated records at once.
     *
     * The prefetched variants replace the ones fetched before, see prefetchVariants().
     *
     * @param array<int|string, string> $paths URL paths of the pages by record ID
     * @param \Closure(int|string): bool $translated Returns TRUE if the record with the given ID has translations
     */
    protected function prefetchPagesWithVariants( array $paths, \Closure $translated ): void
    {
        $this->prefetchPages( array_values( $paths ) );
        $this->prefetchVariants( $this->prefetchedIds( array_filter( $paths, $translated, ARRAY_FILTER_USE_KEY ) ) );
    }


    /**
     * Returns TRUE if the page was saved by an import with the same editor and language and wasn't changed since.
     *
     * @param string|null $lang Language the page is imported with or NULL for the language of the imported pages
     */
    protected function isImported( PageView $page, ?string $lang = null ): bool
    {
        return $page->editor === $this->editor && $page->lang === ( $lang ?? $this->lang );
    }


    /**
     * Returns TRUE if the page was imported by a previous run and isn't saved by this import yet, so the record can update it.
     *
     * @param string|null $lang Language the page is imported with or NULL for the language of the imported pages
     */
    protected function claimable( PageView $page, ?string $lang = null ): bool
    {
        return $this->isImported( $page, $lang ) && !isset( $this->usedPages[$page->id ?? ''] );
    }


    /**
     * Returns the page imported by a previous run which uses the URL path.
     *
     * Redirect pages of previous imports are replaced too if $replacesRedirects is TRUE.
     *
     * @param string $path URL path of the page
     * @return PageView|null Page restored if it was trashed or NULL if no page uses the URL
     * @throws \RuntimeException If the URL is used by a page which wasn't imported, was changed since or was saved by this import
     */
    protected function previousPage( string $path ): ?PageView
    {
        if( $page = $this->pageByPath( $path ) ) {
            return $this->claim( $page, $path );
        }

        if( $this->usedByTranslation( $path ) ) {
            throw new \RuntimeException( "URL /" . trim( $path, '/' ) . " is used by a page which wasn't imported or was changed since" );
        }

        return null;
    }


    /**
     * Tests if a translation of a page uses the URL path, which isn't found by pageByPath() but can't be used by another page.
     *
     * @param string $path URL path with or without leading slash
     * @param string|null $domain Domain of the page or NULL for the domain of the imported pages
     */
    protected function usedByTranslation( string $path, ?string $domain = null ): bool
    {
        $path = trim( $path, '/' );

        return PageVariant::withTrashed()->where( 'domain', $domain ?? $this->domain )->whereIn( 'path', [$path, '/' . $path] )->exists();
    }


    /**
     * Returns the page of a previous import using the URL path for the record, see previousPage().
     *
     * @param PageView $page Page using the URL path
     * @param string $path URL path of the page
     * @return PageView Page restored if it was trashed
     * @throws \RuntimeException If the URL is used by a page which wasn't imported, was changed since, was saved by this import or is a redirect which isn't replaced
     */
    protected function claim( PageView $page, string $path ): PageView
    {
        if( $this->claimable( $page ) && ( $page->to === '' || $this->replacesRedirects ) )
        {
            $this->markUsed( $page );
            return $this->restore( $page );
        }

        if( !$this->isImported( $page ) ) {
            throw new \RuntimeException( "URL /{$path} is used by a page which wasn't imported or was changed since" );
        }

        // records with the same URL must not overwrite each other
        if( isset( $this->usedPages[$page->id ?? ''] ) ) {
            throw new \RuntimeException( "URL /{$path} is used by another page of this import" );
        }

        throw new \RuntimeException( "URL /{$path} is used by a redirect of a previous import" );
    }


    /**
     * Remembers the page as saved by this import, so other records with the same URL don't overwrite it.
     */
    protected function markUsed( PageView $page ): void
    {
        $this->usedPages[$page->id ?? ''] = true;
    }


    /**
     * Publishes a new version of the page imported by a previous run if its data, content or meta data changed.
     *
     * @param array<string, mixed> $pageData Page data
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds?: array<int, string>, meta?: array<string, mixed>} $content Content elements, file IDs, shared element IDs and meta data
     * @return Status Updated or unchanged
     */
    protected function updateVersion( PageView $page, array $pageData, array $content ): Status
    {
        if( Pages::unchanged( $page, $pageData, Pages::aux( $content['elements'], $content['meta'] ?? [] ) ) ) {
            return Status::Unchanged;
        }

        $this->createVersion( $page, $pageData, $content );
        return Status::Updated;
    }


    /**
     * Restores the page if it's trashed.
     */
    protected function restore( PageView $page ): PageView
    {
        return $page->trashed() ? Pages::find( ['id' => $page->id, 'variant_id' => $page->variant_id] ) ?? $page : $page;
    }


    /**
     * Remembers the imported page, counts it and reports the import.
     *
     * @param int|string $id ID of the source record
     * @param Status $status Status of the saved page
     * @param string $note Additional information appended to the output, e.g. the domain
     */
    protected function imported( int|string $id, PageView $page, string $title, string $slug, Status $status = Status::Imported, string $note = '' ): PageView
    {
        if( $this->keepPages )
        {
            // replaced entries keep their position, so they are restored if the callback of guard() fails
            if( $this->replacedPages !== null && $this->createdPages->has( $id ) ) {
                $this->replacedPages[$id] ??= (string) $this->createdPages->get( $id );
            }

            $this->createdPages->put( $id, $this->slimPages ? $this->slim( $page ) : '' );
        }

        $this->tally->add( $status );
        $this->info( '  ' . $status->label() . ": {$title} (/{$slug}){$note}" );

        return $page;
    }


    /**
     * Returns the page imported for the source record with its IDs, language and URL only.
     *
     * The tree node is loaded again if the page is used as parent of another imported page.
     *
     * @param int|string $id ID of the source record
     */
    protected function createdPage( int|string $id ): ?PageView
    {
        return ( $packed = $this->createdPages->get( $id ) ) ? $this->slimPage( $packed ) : null;
    }


    /**
     * Returns the URL path of the page imported for the source record.
     *
     * @param int|string $id ID of the source record
     */
    protected function createdPath( int|string $id ): ?string
    {
        return ( $packed = $this->createdPages->get( $id ) ) ? $this->unpack( $packed )['path'] : null;
    }


    /**
     * Returns the IDs, language and URL of the page packed into a string to keep many imported pages in memory.
     *
     * @return string Packed page attributes, NULL values as "\0"
     */
    protected function slim( PageView $page ): string
    {
        $attributes = $page->getAttributes();
        $values = array_map( fn( $key ) => isset( $attributes[$key] ) ? (string) $attributes[$key] : "\0", static::SLIM_KEYS );

        return implode( "\x1F", $values );
    }


    /**
     * Returns the page with the attributes kept by slim().
     *
     * The tree node is loaded again if the page is used as parent of another imported page.
     *
     * @param string $packed Page attributes packed by slim()
     */
    protected function slimPage( string $packed ): PageView
    {
        return ( new PageView() )->newFromBuilder( $this->unpack( $packed ) );
    }


    /**
     * Returns the page attributes packed by slim().
     *
     * @param string $packed Page attributes packed by slim()
     * @return array<string, string|null> Page attributes
     */
    protected function unpack( string $packed ): array
    {
        $values = array_map( fn( $value ) => $value === "\0" ? null : $value, explode( "\x1F", $packed ) );

        return array_combine( static::SLIM_KEYS, $values );
    }


    /**
     * Gets or creates the root page.
     *
     * @param string|null $domain Domain of the root page or NULL for the root page of any domain
     */
    protected function getOrCreateRoot( ?string $domain = null ): PageView
    {
        $page = Pages::root( $domain );
        $this->newRoot = !$page;

        if( $page ) {
            $this->info( "Using existing root page: {$page->name}" );
        } else {
            $page = $this->createPage( $this->pageData( 'Home', '/', Pages::STATUS_PUBLISHED, Pages::TAG_ROOT ), Elements::merge() );
            $this->info( 'Created root page.' );
        }

        // records without URL must not overwrite the root page
        $this->markUsed( $page );
        return $page;
    }


    /**
     * Returns the data of an imported page.
     *
     * @param string $title Page name and title
     * @param string $slug URL path of the page
     * @param int $status Page status, one of the Pages::STATUS_* constants
     * @param string $tag Page tag, Pages::TAG_PAGE or Pages::TAG_ROOT
     * @param array{lang: string, domain: string}|null $language Language and domain of the page or NULL for the ones of the imported pages
     * @return array<string, mixed> Page data
     */
    protected function pageData( string $title, string $slug, int $status, string $tag = Pages::TAG_PAGE, ?array $language = null ): array
    {
        return [
            'name' => $title,
            'title' => $title,
            'path' => trim( $slug, '/' ),
            'tag' => $tag,
            'domain' => $language['domain'] ?? $this->domain,
            'lang' => $language['lang'] ?? $this->lang,
            'status' => $status,
            'editor' => $this->editor,
        ];
    }


    /**
     * Executes the callback within a transaction and passes the exception to the error handler on failure.
     *
     * Files created by the failed callback are rolled back too, so they are forgotten and created again
     * when they are used by another record. The same applies to the pages saved by the callback, the
     * imported pages, source dates, access values and pending versions it remembered and its counts. After every batch of records, the import is committed.
     *
     * @template T
     * @param \Closure(): T $fn Callback
     * @param \Closure(\Exception): void $failed Error handler
     * @return T|null Result of the callback or NULL on failure
     */
    protected function guard( \Closure $fn, \Closure $failed ): mixed
    {
        // the lists only get new entries during the callback, so the ones added by it are at the end
        $files = $this->createdFiles->count();
        $pages = $this->createdPages->count();
        $named = count( $this->namedFiles );
        $used = count( $this->usedPages );
        // the dates of one batch and the counts are small enough to be copied
        $dates = $this->dates;
        $tally = clone $this->tally;
        // copied on write, so only records changing the access values copy them
        $access = $this->accessValues;
        // the page variants with pending versions of commands using PendingVersions, whose changes are rolled back too
        $pending = property_exists( $this, 'pendingVariants' ) ? $this->pendingVariants : null;
        $replaced = $this->replacedPages;
        $this->replacedPages = [];

        try {
            return DB::connection()->transaction( $fn );
        } catch( \Exception $e ) {
            // the record isn't rolled back by Laravel and the database may have rolled back the whole batch
            if( $this->causedByConcurrencyError( $e ) ) {
                $this->abortBatch();
                throw $e;
            }

            // removing only the added entries avoids copying the large lists on every failure
            while( $this->createdFiles->count() > $files ) {
                $this->createdFiles->pop();
            }

            /** @var array<int|string, string> $restore Entries replaced by imported() within the callback */
            $restore = $this->replacedPages;

            // replacing keeps the position, so entries added by the callback and replaced again are removed below
            foreach( $restore as $id => $packed ) {
                $this->createdPages->put( $id, $packed );
            }

            while( $this->createdPages->count() > $pages ) {
                $this->createdPages->pop();
            }

            // renamed files must be renamed again if they are used later because the new name is rolled back too
            self::truncate( $this->namedFiles, $named );
            self::truncate( $this->usedPages, $used );
            $this->dates = $dates;
            $this->tally = $tally;
            $this->accessValues = $access;

            if( property_exists( $this, 'pendingVariants' ) ) {
                $this->pendingVariants = $pending;
            }

            // the nodes may be pages created by the rolled back callback
            $this->parentNodes = [];
            $failed( $e );
        } finally {
            // replaced entries of nested calls are restored by the outer call too if it fails
            $this->replacedPages = $replaced === null ? null : $replaced + $this->replacedPages;
            $this->commitBatch();
        }

        return null;
    }


    /**
     * Removes the entries added to the end of the list after it had the given number of entries.
     *
     * @param array<array-key, mixed> $list List whose last entries are removed
     * @param int $count Number of entries which are kept
     */
    protected static function truncate( array &$list, int $count ): void
    {
        while( count( $list ) > $count ) {
            array_pop( $list );
        }
    }


    /**
     * Disables the variants of a page together, so a failure leaves the page and its variants enabled.
     *
     * Variants without published version can't be disabled and are skipped.
     * A later import of the source record enables the variants again.
     *
     * @param string $path URL path of the page used in the error message
     * @param iterable<int, PageView> $variants Variants of the page in their languages
     * @param array<string, array{version: \Aimeos\Cms\Models\Version, files: array<int, string>, elements: array<int, string>}> $published Published versions by variant ID from Pages::publishedVersions()
     * @return array<int, PageView> Disabled variants, empty if none was disabled or disabling failed
     */
    protected function disablePage( string $path, iterable $variants, array $published ): array
    {
        return $this->transaction( "page {$path}", function() use ( $variants, $published ) {
            $disabled = [];

            foreach( $variants as $variant )
            {
                if( $version = $published[(string) $variant->variant_id] ?? null )
                {
                    Pages::disable( $variant, $version['version'], $version['files'], $version['elements'], $this->editor );
                    $disabled[] = $variant;
                }
            }

            return $disabled;
        } ) ?? [];
    }


    /**
     * Executes the import within a transaction and reports failures.
     *
     * @template T
     * @param string $label Label of the imported record in the error message
     * @param \Closure(): T $fn Import function
     * @return T|null Result of the import function or NULL on failure
     */
    protected function transaction( string $label, \Closure $fn ): mixed
    {
        return $this->guard( $fn, fn( \Exception $e ) => $this->failedImport( $label, $e ) );
    }
}
