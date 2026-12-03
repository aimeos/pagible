<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Commands;
use Aimeos\Cms\Concerns\Typo3\Content;
use Aimeos\Cms\Concerns\Typo3\Prefetch;
use Aimeos\Cms\Concerns\Typo3\Redirects;
use Aimeos\Cms\Concerns\Typo3\Translations;
use Aimeos\Cms\Concerns\Typo3\Tree;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Import\Typo3;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;


class T3Import extends Commands
{
    use Content;
    use Prefetch;
    use Redirects;
    use Translations;
    use Tree;

    /**
     * Command name
     */
    protected $signature = 'cms:t3-import
        {--connection=typo3 : Database connection name for the TYPO3 database}
        {--domain=* : Override the detected domain without port, optionally for a root page UID (e.g. --domain=example.com or --domain=example.com:1 --domain=example.de:2)}
        {--lang=en : Language code for the imported pages}
        {--language=* : TYPO3 language UID imported as page translation with its code and optional URL of a separate domain (e.g. --language=1:de or --language=2:fr:https://example.fr/)}
        {--tenant= : Tenant ID for multi-tenant setups}
        {--editor=t3-import : Editor name for imported records}
        {--theme= : Pagible theme name applied to imported pages}
        {--file-base= : Base URL for TYPO3 files (e.g. https://example.com/fileadmin)}
        {--path= : Path to the TYPO3 installation for the site configurations and local files (e.g. /var/www/typo3)}
        {--group=* : Element group of the content elements in the TYPO3 column (e.g. --group=1:sidebar), "main" by default}
        {--page=* : Import or update only the TYPO3 page with this UID (repeatable)}
        {--since= : Only import the pages changed since the date (e.g. 2026-01-31) including their translations and content, the pages of the others are kept as imported before}
        {--dry-run : Show what would be imported without making changes}';

    /**
     * Command description
     */
    protected $description = 'Imports TYPO3 pages into Pagible CMS pages';

    /** Why the pages of previous imports are disabled, see Vanished */
    protected const VANISHED_REASON = "the TYPO3 redirect isn't imported any more, e.g. it was deleted, disabled or expired";

    /** Source records whose pages are disabled in plural, see Vanished */
    protected const VANISHED_SOURCE = 'TYPO3 redirects';

    protected bool $keepPages = false;
    protected string $theme = '';

    /** Maps the TYPO3 language UIDs to the languages of the pages */
    protected Typo3\Languages $languages;

    /** Maps the TYPO3 page trees to their domains */
    protected Typo3\Site $site;

    /** Converts the TYPO3 content elements, created by prepare() */
    protected Typo3\Content $typo3;

    /** Reads the TYPO3 database */
    protected Typo3\Reader $reader;

    /** Imports the TYPO3 file references and fileadmin URLs */
    protected Typo3\Files $files;

    /** Selects the content records of the TYPO3 pages */
    protected Typo3\Records $records;

    /** Resolves the URLs of the TYPO3 pages */
    protected Typo3\Urls $urls;

    /** Builds the meta data of the TYPO3 pages */
    protected Typo3\Meta $meta;

    /** Navigates the TYPO3 page tree */
    protected Typo3\Tree $tree;

    /** @var array<int, string> Element groups by TYPO3 column number */
    protected array $groups = [];

    /** Path to the TYPO3 installation or empty string */
    protected string $path = '';

    /** @var Collection<string, string> URLs of the created files by source path */
    protected Collection $createdFileUrls;


    /**
     * Execute command
     */
    public function handle(): int
    {
        $this->theme = $this->stringOption( 'theme' );
        $this->createdFileUrls = Collection::make();

        if( !$this->init( 'TYPO3', 'T3' ) || !$this->sinceOption() ) {
            return self::FAILURE;
        }

        if( !$this->groupOption() ) {
            return self::FAILURE;
        }

        if( !$this->loadSource() ) {
            return self::FAILURE;
        }

        if( ( $all = $this->reader->pages() )->isEmpty() )
        {
            $this->warn( 'No TYPO3 pages found.' );
            return self::SUCCESS;
        }

        // the languages of the site configurations replace the legacy sys_language records
        $this->languages = new Typo3\Languages( $this->site->languages() + $this->reader->languages(), (array) $this->option( 'language' ), $this->site->sites() );
        $this->tree = new Typo3\Tree( $all->keyBy( fn( $page ) => (int) $page->uid ) );
        $this->site->pages( $this->tree, $this->languages, $this->lang, $this->input->hasParameterOption( '--lang' ) );

        if( $unknown = $this->site->unknownRoots() )
        {
            $this->error( "Unknown TYPO3 root page in --domain value \"{$unknown[0]}\", use <domain>:<root page UID> like --domain=example.com:1, domains have no port" );
            return self::FAILURE;
        }

        // spacers, folders, recyclers and the pages inside recyclers aren't imported
        $pages = $this->tree->importable();
        // the site roots of the pages are known for the languages of their site configurations now
        $translations = $this->loadTranslations( $pages );
        $pageIds = Typo3\Tree::uids( (array) $this->option( 'page' ) );
        $selectedPages = $pageIds === null ? $pages : $this->selectPages( $pageIds );

        $this->info( $pageIds === null
            ? "Found {$pages->count()} TYPO3 pages."
            : "Selected {$selectedPages->count()} of {$pages->count()} TYPO3 pages."
        );

        if( $translations > 0 ) {
            $this->info( "Found {$translations} TYPO3 page translations." );
        }

        if( $this->option( 'dry-run' ) )
        {
            $pageIds === null ? $this->printDryRun( $pages ) : $this->printSelectedDryRun( $selectedPages );
            return self::SUCCESS;
        }

        $this->prepare();

        $pageIds === null ? $this->importPages( $pages ) : $this->importSelectedPages( $selectedPages );

        return $this->summary();
    }


    /**
     * Connects to the TYPO3 database, reads the site configurations and checks if the TYPO3 version is supported.
     *
     * @return bool TRUE if the TYPO3 pages can be imported, FALSE if an error has been printed
     */
    protected function loadSource(): bool
    {
        $this->reader = new Typo3\Reader( DB::connection( $this->connection ) );
        $this->site = new Typo3\Site( (array) $this->option( 'domain' ), fn() => $this->reader->domains() );

        if( ( $this->path = rtrim( $this->stringOption( 'path' ), '/' ) ) !== '' )
        {
            if( !is_dir( $this->path ) )
            {
                $this->error( "TYPO3 installation path \"{$this->path}\" doesn't exist." );
                return false;
            }

            $this->info( "Found {$this->site->configure( $this->path, fn( string $message ) => $this->warn( $message ) )} TYPO3 site configurations." );
        }

        $this->fileBase = $this->site->fileBase( $this->fileBase );

        // the URLs of the pages are only stored in the slug column since TYPO3 9
        if( !$this->reader->hasColumn( 'pages', 'slug' ) )
        {
            $this->error( 'The TYPO3 pages have no URL paths, TYPO3 9 or newer is required, upgrade the installation first.' );
            return false;
        }

        return true;
    }


    /**
     * Parses the --group options which map the TYPO3 columns to element groups.
     */
    protected function groupOption(): bool
    {
        // the groups of a previous run of the command aren't used again
        $this->groups = [];

        foreach( (array) $this->option( 'group' ) as $entry )
        {
            if( !preg_match( '/^(-?\d+):([\w-]+)$/D', (string) $entry, $matches ) )
            {
                $this->error( "Invalid --group value \"{$entry}\", use <column number>:<group> like --group=1:sidebar" );
                return false;
            }

            $this->groups[(int) $matches[1]] = $matches[2];
        }

        return true;
    }


    /**
     * Returns the selected TYPO3 pages which are imported and warns about the ones which aren't.
     *
     * @param list<int> $uids UIDs of the selected TYPO3 pages
     * @return Collection<int, mixed> Selected TYPO3 pages
     */
    protected function selectPages( array $uids ): Collection
    {
        return $this->tree->select( $uids )->filter( function( $page ) {
            if( $this->tree->imported( $page ) ) {
                return true;
            }

            $this->warn( 'Skipped [' . ( $page->uid ?? '' ) . '] ' . ( $page->title ?? '' ) . ' because spacers, folders, recyclers and their subpages are not imported' );
            return false;
        } )->values();
    }


    /**
     * Creates the objects which import the files, URLs and content of the pages.
     */
    protected function prepare(): void
    {
        $this->shared = $this->sharedElements = $this->ogImages = [];
        $this->langUids = $this->languages->imported( $this->site->defaultImportLang() );
        $this->files = new Typo3\Files( $this->reader, $this->fileBase,
            fn( string $mime, string $name, string $path, array $options = [] ) => $this->importFile( $mime, $name, $path, $this->downloadsFile( $path ), $options ),
            fn( string $path ) => $this->createdFileUrls->get( $path ), $this->knownFile( ... ), $this->path, $this->languages,
            $this->site->defaultImportLang(), $this->site->hosts() );
        $this->urls = new Typo3\Urls( $this->tree, $this->translated );
        $this->meta = new Typo3\Meta( $this->urls, $this->ogImage( ... ) );
        $this->typo3 = new Typo3\Content( $this->reader,
            fn( object $ref ) => $this->attempt( $this->refLabel( $ref ), fn() => $this->files->reference( $ref ) ),
            $this->rewriter(),
            fn( object $ref ) => $this->attempt( $this->refLabel( $ref ), fn() => $this->files->online( $ref ) ),
            $this->files->publicPath( ... ),
            fn( string $message ) => $this->warn( '  ' . $message ),
            fn( string $id ) => Files::contents( $id )
        );
        $layouts = new Typo3\Layouts( $this->tree->pages(), $this->reader->backendLayouts(),
            fn( object $record, int $colPos ) => $this->warn( '  Skipped content element [' . ( $record->uid ?? '' ) . "] in column {$colPos} not part of the backend layout" ) );
        $this->records = new Typo3\Records( $this->tree, $this->reader, $layouts, $this->langUids, $this->site,
            fn( string $message ) => $this->warn( '  ' . $message ) );
    }


    /**
     * Executes the callback and skips it on failure.
     *
     * The callback stores its records in nested transactions itself, so a failure doesn't leave partial
     * records behind and no savepoint is required for every content element, file reference and URL.
     *
     * @template T
     * @param string $label Label of the skipped record in the warning
     * @param \Closure(): T $fn Callback
     * @return T|null Result of the callback or NULL on failure
     */
    protected function attempt( string $label, \Closure $fn ): mixed
    {
        try {
            return $fn();
        } catch( \Exception $e ) {
            // the import of the record and its batch can't continue
            if( $this->causedByConcurrencyError( $e ) ) {
                throw $e;
            }

            $this->warn( "  Skipped {$label}: " . $e->getMessage() );
        }

        return null;
    }


    /**
     * Executes the callback within a transaction and forgets the shared elements stored by it on failure.
     *
     * @template T
     * @param \Closure(): T $fn Callback
     * @param \Closure(\Exception): void $failed Error handler
     * @return T|null Result of the callback or NULL on failure
     */
    #[\Override]
    protected function guard( \Closure $fn, \Closure $failed ): mixed
    {
        // shared elements and file URLs are only added during the callback, so the ones stored by it are at the end
        $count = count( $this->shared );
        $urls = $this->createdFileUrls->count();

        return parent::guard( $fn, function( \Exception $e ) use ( $failed, $count, $urls ) {
            self::truncate( $this->shared, $count );

            while( $this->createdFileUrls->count() > $urls ) {
                $this->createdFileUrls->pop();
            }

            $failed( $e );
        } );
    }


    /**
     * Keeps only the URLs of the created files which are still known.
     */
    #[\Override]
    protected function forgetFiles(): void
    {
        parent::forgetFiles();

        if( $this->createdFileUrls->count() > $this->createdFiles->count() ) {
            $this->createdFileUrls = $this->createdFileUrls->only( $this->createdFiles->keys()->all() );
        }
    }


    /**
     * Tests if the file is downloaded by importFile() because it's fetched by its URL instead of referenced by its local path.
     *
     * @param string $path Source URL or path of the file
     */
    #[\Override]
    protected function downloadsFile( string $path ): bool
    {
        return Typo3\Files::isUrl( $path );
    }


    /**
     * Returns the checksum and the crop area of the TYPO3 file, so changed files get a new ID.
     *
     * @param string $path Source URL of the file including the crop area
     * @return array<int, mixed> Checksum and crop area or empty if unknown
     */
    #[\Override]
    protected function fileVersion( string $path ): array
    {
        return $this->files->version( $path );
    }


    /**
     * Remembers the URL of the file created by importFile(), URLs of rolled back files are overwritten when the file is created again.
     *
     * @param string $path Source URL or path of the file
     * @param File $file Created file
     */
    #[\Override]
    protected function importedFile( string $path, File $file ): void
    {
        $this->createdFileUrls->put( $path, Files::stored( $file ) );
    }


    /**
     * Returns the label of the file reference in the warnings.
     *
     * @param object $ref sys_file_reference record
     */
    protected function refLabel( object $ref ): string
    {
        $data = get_object_vars( $ref );
        $label = fn( string $key ) => is_scalar( $data[$key] ?? null ) ? (string) $data[$key] : '?';

        return "file reference [{$label( 'uid' )}] of {$label( 'tablenames' )} [{$label( 'uid_foreign' )}]";
    }


    /**
     * Returns the redirect target of the TYPO3 external URL or shortcut page and warns about invalid external URLs.
     */
    protected function redirect( object $t3Page ): string
    {
        $to = $this->urls->redirect( $t3Page );

        if( $to === '' && (int) ( $t3Page->doktype ?? 0 ) === Typo3\Tree::EXTERNAL && trim( (string) ( $t3Page->url ?? '' ) ) !== '' ) {
            $this->warn( '  Skipped invalid external URL of [' . ( $t3Page->uid ?? '' ) . '] ' . ( $t3Page->title ?? '' ) . ', only http(s) URLs and paths are allowed' );
        }

        return $to;
    }


    /**
     * Builds the page data array.
     *
     * @return array<string, mixed>
     */
    protected function buildPageData( object $t3Page, string $slug, string $domain, string $to = '' ): array
    {
        // Pagible can't restrict pages to TYPO3 frontend users or publish them later
        if( ( $reason = $this->tree->restriction( $t3Page ) ) !== null && empty( $t3Page->hidden ) ) {
            $this->warn( '  Disabled [' . ( $t3Page->uid ?? '' ) . '] ' . ( $t3Page->title ?? '' ) . " because {$reason}" );
        }

        $status = !empty( $t3Page->hidden ) || $reason !== null ? Pages::STATUS_DISABLED : ( !empty( $t3Page->nav_hide ) ? Pages::STATUS_HIDDEN : Pages::STATUS_PUBLISHED );
        $tag = $this->site->isRoot( $t3Page ) ? Pages::TAG_ROOT : Pages::TAG_PAGE;

        return [
            'name' => ( $t3Page->nav_title ?? null ) ?: ( $t3Page->title ?? null ),
            'title' => trim( (string) ( $t3Page->seo_title ?? '' ) ) ?: ( $t3Page->title ?? null ),
            'to' => $to,
            'theme' => $this->theme,
        ] + $this->pageData( '', $slug, $status, $tag, ['lang' => $this->site->langOf( $t3Page ), 'domain' => $domain] );
    }


    /**
     * Gets, updates or creates the root page for a domain.
     *
     * Root pages which weren't imported or were changed since are used as they are.
     */
    protected function getRootPage( object $t3Root, string $domain ): PageView
    {
        $page = Pages::find( ['tag' => Pages::TAG_ROOT, 'domain' => $domain] );

        if( $page && !$this->isImported( $page, $this->site->langOf( $t3Root ) ) )
        {
            $this->info( "Using existing root page: {$page->name} ({$domain})" );
        }
        else
        {
            $slug = Typo3\Urls::slug( $t3Root->slug ?? null );
            ['page' => $page, 'status' => $status] = $this->save( $t3Root, ['tag' => Pages::TAG_ROOT] + $this->buildPageData( $t3Root, $slug, $domain ), $page );
            $this->info( ( $status === Status::Imported ? 'Created' : $status->label() ) . ' root page: ' . ( $t3Root->title ?? '' ) . " ({$domain})" );
        }

        $this->markUsed( $page );
        return $page;
    }


    /**
     * Imports only explicitly selected pages, updating matching destination
     * routes with a new published version and creating missing pages when their
     * destination parent already exists.
     *
     * @param Collection<int, mixed> $selectedPages
     */
    protected function importSelectedPages( Collection $selectedPages ): void
    {
        $processed = Collection::make();

        // parents are imported before their children and new pages are added at the end of the page tree
        $selectedPages = $selectedPages->sortBy( fn( $page ) => $this->tree->order( $page ), SORT_STRING )->values();

        // the existing pages of the parents which aren't selected are fetched together with the ones of the selected pages
        $selected = $selectedPages->keyBy( fn( $page ) => (int) $page->uid );
        $parents = $selectedPages->map( fn( $page ) => $this->tree->parent( $page ) )->filter( fn( $page ) => $page
            && !$selected->has( (int) $page->uid ) && !$this->site->isRoot( $page )
        )->keyBy( fn( $page ) => (int) $page->uid )->values();

        $destinations = new Typo3\Destinations( $selectedPages->concat( $parents ), $this->site->domainOf( ... ), $this->site->isRoot( ... ) );
        $this->sequence( $selectedPages->all() );

        foreach( $selectedPages as $t3Page )
        {
            // trashed pages are only restored within the transaction of the page, so they stay trashed if its import fails
            $this->preload( $t3Page, $destinations->find( $t3Page, $this->site->domainOf( $t3Page ), false ) );
            $result = $this->transaction( "[{$t3Page->uid}] {$t3Page->title}",
                fn() => $this->importSelectedPage( $t3Page, $processed, $destinations )
            );

            if( !$result )
            {
                // the page may have been changed by the failed import
                $destinations->forget( $t3Page );

                continue;
            }

            $this->report( $t3Page, $result['page'], $result['path'], $result['domain'], $result['status'] );

            // the imported pages are only used as parents or to detect duplicate URLs, so only their IDs and URLs are kept
            $slim = $this->slim( $result['page'] );
            $processed->put( (int) $t3Page->uid, $slim );
            $destinations->put( $result['domain'], $result['path'], $this->slimPage( $slim ) );
            unset( $result );
        }

        $this->totals( $selectedPages->count(), 'pages' );
    }


    /**
     * Imports or updates one selected TYPO3 page.
     *
     * @param Collection<int|string, string> $processed Imported pages packed by slim() by TYPO3 page UID
     * @param Typo3\Destinations $destinations Existing pages of the selected TYPO3 pages
     * @return array{page: PageView, status: Status, path: string, domain: string}
     * @throws \RuntimeException If the URL is used by a page which wasn't imported, was changed since or was saved by this import
     */
    protected function importSelectedPage( object $t3Page, Collection $processed, Typo3\Destinations $destinations ): array
    {
        $domain = $this->site->domainOf( $t3Page );
        $path = Typo3\Urls::slug( $t3Page->slug ?? null );
        $pageData = $this->buildPageData( $t3Page, $path, $domain, $this->redirect( $t3Page ) );
        $isRoot = $this->site->isRoot( $t3Page );
        $page = $destinations->find( $t3Page, $domain );
        $parent = null;

        // pages with the same URL must not overwrite each other
        if( $page && !$this->claimable( $page, $this->site->langOf( $t3Page ) ) )
        {
            throw new \RuntimeException( isset( $this->usedPages[$page->id ?? ''] )
                ? "URL /{$path} is used by another page of this import"
                : "URL /{$path} is used by a page which wasn't imported or was changed since" );
        }

        if( !$page && !$isRoot )
        {
            if( !( $parentRecord = $this->tree->parent( $t3Page ) ) ) {
                throw new \RuntimeException( 'TYPO3 parent page is missing from the source tree.' );
            }

            $packed = $processed->get( (int) $parentRecord->uid );
            $parent = $packed ? $this->slimPage( $packed ) : $destinations->find( $parentRecord, $domain );

            if( !$parent ) {
                throw new \RuntimeException( sprintf( 'Destination parent page [%d] %s has not been imported.', (int) $parentRecord->uid, (string) $parentRecord->title ) );
            }
        }

        $saved = $this->save( $t3Page, $pageData, $page, $parent );
        $this->markUsed( $saved['page'] );

        return $saved + ['path' => $path, 'domain' => $domain];
    }


    /**
     * Creates or updates a page from a TYPO3 page record and publishes its content.
     *
     * Pages of previous imports get no new version if nothing changed.
     *
     * @param array<string, mixed> $pageData
     * @return array{page: PageView, status: Status} Saved page and its status
     * @throws \RuntimeException If the URL of a new page is used by a translation of another page
     */
    protected function save( object $t3Page, array $pageData, ?PageView $page = null, ?PageView $parent = null ): array
    {
        // pages not changed since the given date are kept as imported before including their translations
        if( $page && $this->unchangedPage( $t3Page ) ) {
            return ['page' => $page, 'status' => Status::Unchanged];
        }

        // translations aren't found by the path of the page but their URLs can't be used by new pages
        if( !$page && $parent && $this->usedByTranslation( $path = (string) ( $pageData['path'] ?? '' ), (string) ( $pageData['domain'] ?? '' ) ) ) {
            throw new \RuntimeException( "URL /" . trim( $path, '/' ) . " is used by a page which wasn't imported or was changed since" );
        }

        $this->prefetchContent( $t3Page );
        $this->currentPage = $t3Page;
        $content = $this->withMeta( $this->buildContent( $this->records->page( $t3Page ), $this->typo3, (string) ( $pageData['lang'] ?? $this->site->langOf( $t3Page ) ) ), $t3Page );
        $created = $parent && (int) ( $t3Page->crdate ?? 0 ) > 0 ? date( 'Y-m-d H:i:s', (int) ( $t3Page->crdate ?? 0 ) ) : null;

        if( $page ) {
            $status = $this->updateVersion( $page, $pageData, $content );
        } else {
            $page = $this->createPage( $pageData, $content, $parent, $created );
            $status = Status::Imported;
        }

        $this->saveTranslations( $t3Page, $page, $pageData, $status === Status::Imported );

        return ['page' => $page, 'status' => $status];
    }


    /**
     * Adds the meta data of the TYPO3 page to the content.
     *
     * @param array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>} $content Content of the page
     * @param array{uid: int, source: string}|null $translation TYPO3 language of the translation or NULL for the source page
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>, meta: array<string, mixed>}
     */
    protected function withMeta( array $content, object $t3Page, ?array $translation = null ): array
    {
        ['meta' => $meta, 'fileIds' => $fileIds] = $this->meta->build( $t3Page, $translation );
        return ['fileIds' => array_values( array_unique( [...$content['fileIds'], ...$fileIds] ) ), 'meta' => $meta] + $content;
    }


    /**
     * Imports all pages recursively following the TYPO3 page hierarchy.
     *
     * @param Collection<int, mixed> $pages
     */
    protected function importPages( Collection $pages ): void
    {
        // site roots with own domain inside the page tree are imported as root pages of their domain
        $rootPages = $pages->filter( fn( $page ) => $this->site->isRoot( $page ) )->values();
        $pageMap = $pages->filter( fn( $page ) => !$this->site->isRoot( $page ) )->groupBy( fn( $page ) => (int) $this->tree->pid( $page ) );
        $this->sequence( $this->treeOrder( $pageMap, $rootPages ) );

        $roots = [];

        foreach( $rootPages as $t3Root )
        {
            $domain = $this->site->domain( $t3Root );
            $root = $this->getRootPage( $t3Root, $domain );
            $this->info( "Importing tree: {$t3Root->title} ({$domain})" );

            $this->importChildren( $pageMap, $t3Root->uid, $root, $domain );
            $slim = $this->slimPage( $this->slim( $root ) );

            // redirects of the domains of translations are saved below the root page too
            foreach( $this->site->hostsOf( $t3Root ) as $host => $lang ) {
                $roots[$host] ??= ['page' => $slim, 'lang' => $lang, 'translation' => $this->site->hostTranslation( $t3Root, $host )];
            }
        }

        // root pages aren't counted
        $this->totals( $pages->count() - $rootPages->count(), 'child pages' );
        $this->importRedirects( $roots, $pages );
    }


    /**
     * Counts the page and reports the result of its import including the domain.
     */
    protected function report( object $t3Page, PageView $page, string $path, string $domain, Status $status ): void
    {
        $note = " [{$domain}]" . ( $status === Status::Reused ? " (URL is used by a page which wasn't imported, was changed since or was saved by this import)" : '' );
        $this->imported( (int) ( $t3Page->uid ?? 0 ), $page, (string) ( $t3Page->title ?? '' ), $path, $status, $note );
    }


    /**
     * Prints a dry run summary of page hierarchy.
     *
     * @param Collection<int, mixed> $pages
     */
    protected function printDryRun( Collection $pages ): void
    {
        $pageMap = $pages->groupBy( fn( $page ) => (int) $this->tree->pid( $page ) );

        $printTree = function( int $pid, int $depth ) use ( &$printTree, $pageMap ) {
            foreach( $pageMap->get( $pid, Collection::make() ) as $page )
            {
                $this->line( str_repeat( '  ', $depth ) . $this->dryRunLine( $page ) );
                $printTree( $page->uid, $depth + 1 );
            }
        };

        $printTree( 0, 0 );
        $this->printRedirects( $pages );
        $this->info( static::DRY_RUN );
    }


    /**
     * Prints explicitly selected pages for a dry run.
     *
     * @param Collection<int, mixed> $pages
     */
    protected function printSelectedDryRun( Collection $pages ): void
    {
        foreach( $pages as $page ) {
            $this->line( $this->dryRunLine( $page ) );
        }

        $this->info( static::DRY_RUN );
    }


    /**
     * Returns the line of the TYPO3 page printed by the dry run.
     */
    protected function dryRunLine( object $page ): string
    {
        $type = (int) ( $page->doktype ?? 0 ) === Typo3\Tree::SHORTCUT ? ' [shortcut]' : '';
        $hidden = !empty( $page->hidden ) ? ' [hidden]' : '';

        return '[' . ( $page->uid ?? '' ) . '] ' . ( $page->title ?? '' ) . ' (' . ( $page->slug ?? '' ) . "){$type}{$hidden}";
    }
}
