<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Commands;
use Aimeos\Cms\Concerns\Drupal\Access;
use Aimeos\Cms\Concerns\Drupal\Changes;
use Aimeos\Cms\Concerns\Drupal\Drafts;
use Aimeos\Cms\Concerns\Drupal\Menu;
use Aimeos\Cms\Concerns\Drupal\Prune;
use Aimeos\Cms\Concerns\Drupal\Redirects;
use Aimeos\Cms\Access as CmsAccess;
use Aimeos\Cms\Import\Drupal;
use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\SharedElements;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\DB as CmsDB;
use Illuminate\Database\Connection;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Tables;
use Aimeos\Cms\Import\Tally;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Models\PageView;


class DrupalImport extends Commands
{
    use Access;
    use Changes;
    use Drafts;
    use Menu;
    use Prune;
    use Redirects;

    /**
     * Command name
     */
    protected $signature = 'cms:drupal-import
        {--connection=drupal : Database connection name for the Drupal 7 or newer database}
        {--domain= : Domain name for the imported pages}
        {--drupal-domain= : Machine name or ID of the Domain Access domain whose nodes are imported, import each domain separately with its own --domain}
        {--lang=en : Language code for the imported pages}
        {--tenant= : Tenant ID for multi-tenant setups}
        {--editor=drupal-import : Editor name for imported records}
        {--file-base= : Base URL for Drupal files (e.g. https://example.com/sites/default/files)}
        {--types=page,article,book : Comma-separated list of Drupal content types to import}
        {--menu= : Machine name of the Drupal menu used for the page hierarchy, "main" by default and "main-menu" for Drupal 7}
        {--language=* : Drupal language code imported as page translation with its code and optional URL of a separate domain (e.g. --language=de:de or --language=fr:fr:https://example.fr/)}
        {--unpublished : Import unpublished nodes and translations as disabled pages}
        {--node-redirects : Create redirects from the /node/{nid} paths to the imported pages}
        {--role=* : Drupal role imported as page access value with another name (e.g. --role=premium_member:premium)}
        {--prune : Move the pages, translations, shared elements and files of previous imports which were not updated to the trash, use the same options as before}
        {--since= : Only render the nodes changed since the date (e.g. 2026-01-31), the pages of the others are kept as imported before, can not be used with --prune. Changed menu links, terms and blocks of Drupal 7 are detected by comparing them to the last import}
        {--terms= : Comma-separated list of Drupal vocabularies whose terms with URL alias are imported as hidden pages listing their newest 100 nodes}
        {--dry-run : Show what would be imported without making changes}';

    /**
     * Command description
     */
    protected $description = 'Imports Drupal 7+ nodes into Pagible CMS pages';

    /** Number of nodes whose translations are fetched at once */
    protected const TRANSLATION_SIZE = 250;

    /** @var array<int, string> Drupal language codes of the imported translations */
    protected array $langcodes = [];
    /** @var Collection<int|string, mixed> */
    protected Collection $nodes;
    /** @var array<int, array<string, string>> Titles of the node translations in the known languages by Drupal language code and node ID */
    protected array $translated = [];
    /** @var array<int, list<mixed>> Translations of the nodes imported next by node ID */
    protected array $translationRows = [];

    /** Reads the Drupal database */
    protected Drupal\Reader $reader;
    /** Returns the access values of the pages from the view grants of Drupal's node access modules */
    protected Drupal\Access $access;
    /** Renders the fields of the Drupal entities as content elements */
    protected Drupal\Content $content;
    /** Reads and caches the configuration, entities, field values and files of the Drupal database */
    protected Drupal\Data $data;
    /** Configuration, field storages and tables of the Drupal database */
    protected Drupal\Schema $schema;
    /** Maps the Drupal language codes to the languages, domains and URL path prefixes of the imported pages */
    protected Drupal\Languages $languages;
    /** Maps the Drupal nodes and terms to the URLs of the imported pages */
    protected Drupal\Urls $urls;
    /** Imports the files of the Drupal site */
    protected Drupal\Files $files;
    /** Imports the meta data of the nodes */
    protected Drupal\Meta $meta;
    /** Imports the custom blocks as shared elements */
    protected Drupal\Blocks $blocks;
    /** Collects the redirects of the Redirect module, the front page and the node paths */
    protected Drupal\Redirects $redirects;
    /** Page hierarchy of the nodes from the menu, the book outlines and the URL aliases */
    protected Drupal\Tree $tree;
    /** Page displays of the Drupal Views which menu links can refer to */
    protected Drupal\Views $views;
    /** Machine name of the imported Domain Access domain or empty string for all nodes */
    protected string $drupalDomain = '';
    /** @var array<int, string> Vocabularies from the --terms option whose terms are imported as pages */
    protected array $vocabularies = [];


    /**
     * Execute command
     *
     * @return int Exit code of the command, Command::FAILURE if the options are invalid or anything failed
     */
    public function handle(): int
    {
        if( !$this->init( 'Drupal' ) ) {
            return self::FAILURE;
        }

        if( !$this->sinceOption() || ( $roles = $this->roleOption( 'Drupal' ) ) === null ) {
            return self::FAILURE;
        }

        $this->access = new Drupal\Access( $this->reader, $this->schema, app( CmsAccess::class ), $roles,
            fn( int $nid ) => $this->nextNodes( $nid, static::PREFETCH_SIZE ),
            fn( object $node ) => $this->restricted[$node->nid] = $this->urls->slug( $node, true ),
            fn( string $msg ) => $this->warn( $msg ),
            fn( string $key, string $msg ) => $this->warnOnce( $key, $msg )
        );

        if( !$this->schema->hasTable( 'node_field_data' ) ) {
            $this->error( 'Tables "node_field_data" or "node" and "field_config_instance" not found, only Drupal 7 and newer are supported.' );
            return self::FAILURE;
        }

        if( !$this->domainAccess() ) {
            return self::FAILURE;
        }

        $nodes = $this->reader->nodes( $this->listOption( 'types' ), (bool) $this->option( 'unpublished' ), $this->drupalDomain );

        if( $nodes->isEmpty() ) {
            $this->warn( 'No Drupal nodes found.' );
            return self::SUCCESS;
        }

        $this->info( "Found {$nodes->count()} Drupal nodes." );

        $this->setup( Variants::options( (array) $this->option( 'language' ), 'Drupal' ) );
        $this->translated = $this->loadTranslations( $nodes );
        $this->nodes = $nodes->keyBy( 'nid' );
        $this->prepare();

        if( !$this->fileBase ) {
            $this->warn( 'No --file-base given, imported files only have relative paths and can\'t be downloaded.' );
        }

        if( $this->option( 'dry-run' ) ) {
            $this->printDryRun( $nodes );
            return self::SUCCESS;
        }

        // the root page of the domain if the nodes of a Domain Access domain are imported
        $this->importNodes( $this->getOrCreateRoot( $this->drupalDomain !== '' ? $this->domain : null ) );

        return $this->summary();
    }


    /**
     * Sets the time of the --since option.
     *
     * @param \DateTimeZone|null $timezone Time zone of dates without time zone or NULL for the one of the application
     * @return bool TRUE if the option is valid or not given, FALSE if not
     */
    #[\Override]
    protected function sinceOption( ?\DateTimeZone $timezone = null ): bool
    {
        if( !parent::sinceOption( $timezone ) ) {
            return false;
        }

        // pages of nodes which aren't rendered would be pruned otherwise
        if( $this->since !== null && $this->option( 'prune' ) ) {
            $this->error( 'The --since option can not be used together with --prune.' );
            return false;
        }

        return true;
    }


    /**
     * Returns the titles of the node translations in the known languages by language code and node ID.
     *
     * The translations are read in chunks and only their titles are kept because there can be many.
     * The other columns are fetched for the nodes imported next by nodeTranslations().
     *
     * @param Collection<int, \stdClass> $nodes Imported nodes
     * @return array<int, array<string, string>> Titles of the first translation in each language by Drupal language code and node ID
     */
    protected function loadTranslations( Collection $nodes ): array
    {
        $unpublished = (bool) $this->option( 'unpublished' );
        $translated = $unknown = [];
        $count = 0;

        foreach( array_chunk( $nodes->pluck( 'nid' )->map( fn( $id ) => (int) $id )->unique()->values()->all(), CmsDB::IN_SIZE ) as $chunk )
        {
            ['rows' => $rows, 'unknown' => $codes] = $this->languages->known( $this->reader->translations( $chunk, $unpublished ) );
            $unknown = array_merge( $unknown, $codes );

            foreach( $rows as $row )
            {
                $translated[(int) $row->nid][(string) $row->langcode] ??= (string) $row->title;
                $count++;
            }
        }

        if( $unknown !== [] ) {
            $this->warn( Variants::unknown( array_unique( $unknown ), 'Drupal', '<langcode>' ) );
        }

        if( $count ) {
            $this->info( "Found {$count} Drupal node translations." );
        }

        return $translated;
    }


    /**
     * Returns the translations of the node in the known languages ordered by language.
     *
     * The translations of the next nodes in the import order are fetched at once and replace the ones fetched before.
     *
     * @param int $nid Node ID
     * @return list<mixed> Translations of the node
     */
    protected function nodeTranslations( int $nid ): array
    {
        if( !isset( $this->translated[$nid] ) ) {
            return [];
        }

        if( !isset( $this->translationRows[$nid] ) )
        {
            $nids = array_values( array_filter( $this->nextNodes( $nid, static::TRANSLATION_SIZE ), fn( $id ) => isset( $this->translated[$id] ) ) );
            $this->translationRows = array_fill_keys( $nids, [] );

            foreach( $this->reader->translations( $nids, (bool) $this->option( 'unpublished' ) ) as $row )
            {
                // only translations in the known languages are imported like found by loadTranslations()
                if( isset( $this->translated[(int) $row->nid][(string) $row->langcode] ) ) {
                    $this->translationRows[(int) $row->nid][] = $row;
                }
            }
        }

        return $this->translationRows[$nid];
    }


    /**
     * Checks the --drupal-domain option against the domains of the Domain Access module.
     *
     * Uses the hostname of the Drupal domain as domain of the imported pages if no --domain is given.
     *
     * @return bool TRUE if the import can continue, FALSE if not
     */
    protected function domainAccess(): bool
    {
        $used = $this->schema->hasTable( 'node__field_domain_access' );

        if( $this->drupalDomain === '' )
        {
            if( $used ) {
                $this->warn( 'Drupal uses the Domain Access module, the nodes of all domains are imported into one site. Use --drupal-domain and --domain to import each domain separately.' );
            }

            return true;
        }

        if( !$used ) {
            $this->error( "The --drupal-domain option requires the Domain Access module but its table \"node__field_domain_access\" doesn't exist." );
            return false;
        }

        if( !( $record = $this->schema->config( "domain.record.{$this->drupalDomain}" ) ) ) {
            $this->error( "Domain Access domain \"{$this->drupalDomain}\" not found." );
            return false;
        }

        $host = (string) ( $record['hostname'] ?? '' );

        if( $this->domain === '' && $host !== '' )
        {
            $this->domain = $host;
            $this->info( "Using the hostname of the Domain Access domain as --domain={$host}." );
        }

        return true;
    }


    /**
     * Returns the content, meta data and custom blocks of the node in the given language.
     *
     * @param object{nid: int, type: string, title: string} $node
     * @param string $langcode Drupal language code of the content
     * @param bool $fallback TRUE to use field values of another language if none exist for the language
     * @param int|null $vid Revision ID of a draft to render or NULL for the current revision
     * @param string|null $title Title of the draft for tokens like "[node:title]" or NULL for the node title
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>, meta: array<string, mixed>}
     */
    protected function nodeContent( object $node, string $langcode, bool $fallback, ?int $vid = null, ?string $title = null ): array
    {
        [[$content, $meta], $referenced] = $this->blocks->collect( fn() => $this->revision( $node->nid, $vid, $title, fn() => [
            $this->content->render( $node, $langcode, $fallback, $vid ),
            $this->meta->build( $node, $langcode, $fallback ),
        ] ) );
        $this->content->removed( "[{$node->nid}] " . ( $title ?? $node->title ) . " [{$langcode}]" );
        $blocks = $this->blocks->placed( $node, $langcode );

        return [
            'elements' => [...$blocks['before'], ...$content['elements'], ...$blocks['elements']],
            'fileIds' => array_values( array_unique( [...$content['fileIds'], ...array_merge( ...array_values( array_column( $meta, 'files' ) ) )] ) ),
            'elementIds' => array_values( array_unique( [...$blocks['elementIds'], ...$referenced] ) ),
            'meta' => $meta,
        ];
    }


    /**
     * Executes the function while the fields and the title of the node are read from the draft revision.
     *
     * @template T
     * @param int $nid Node ID
     * @param int|null $vid Revision ID of the draft or NULL for the current revision
     * @param string|null $title Title of the draft for tokens like "[node:title]" or NULL for the node title
     * @param \Closure(): T $fn Function to execute
     * @return T Result of the function
     */
    protected function revision( int $nid, ?int $vid, ?string $title, \Closure $fn ): mixed
    {
        return $this->data->revision( $nid, $vid, fn() => $this->meta->title( $nid, $title, $fn ) );
    }


    /**
     * Reads the common options, sets up the reader for the Drupal version and resets the state of the previous execution.
     *
     * The command instance can be executed several times, e.g. by Artisan::call().
     *
     * @param string $label Name of the source system
     * @param string $prefix Prefix of the database environment variables, the upper case label if empty
     * @return bool TRUE if the options are valid, FALSE if not
     */
    protected function init( string $label, string $prefix = '' ): bool
    {
        if( !parent::init( $label, $prefix ) ) {
            return false;
        }

        $this->drupalDomain = $this->stringOption( 'drupal-domain' );
        $this->vocabularies = $this->listOption( 'terms' );
        $this->reader = $this->createReader( DB::connection( $this->connection ) );
        $this->data = new Drupal\Data( $this->reader, $this->drupalDomain );
        $this->schema = $this->data->schema();

        $this->langcodes = $this->translationRows = [];

        $this->resetVersions();
        $this->resetMenu();
        $this->resetSaved();
        $this->resetDrafts();
        $this->resetRestricted();

        return true;
    }


    /**
     * Creates the objects which map the languages and find the views.
     *
     * @param array<string, array{lang: string, domain: string}|null> $languages Languages by Drupal language code from the --language option
     */
    protected function setup( array $languages ): void
    {
        $this->languages = new Drupal\Languages( $this->schema, $languages );
        $this->views = new Drupal\Views( $this->schema );
    }


    /**
     * Creates the objects which import the URLs, files, meta data, content and blocks of the imported nodes and translations.
     */
    protected function prepare(): void
    {
        $warn = fn( string $msg ) => $this->warn( $msg );
        $warnOnce = fn( string $key, string $msg ) => $this->warnOnce( $key, $msg );

        $this->urls = new Drupal\Urls( $this->reader, $this->data, $this->languages, $this->lang, $this->nodes, $this->translated,
            $this->drupalDomain, $this->vocabularies );
        $site = new Drupal\Site( $this->fileBase, $this->domain, $this->languages->domains(), $this->reader->publicPath() );

        // absolute links to the Drupal site in the Drupal 7 texts point to the converted nodes and terms too
        if( $this->reader instanceof Drupal\V7 ) {
            $this->reader->setSite( $site );
        }

        $this->files = new Drupal\Files( $this->data, $site, fn( string $mime, string $name, string $path, bool $rename = true ) => $this->createFile( $mime, $name, $path, $rename ),
            $warnOnce, fn( array $paths ) => $this->prefetchFiles( $paths ) );
        $this->meta = new Drupal\Meta( $this->data, $this->files );
        $this->content = Drupal\Content::create( $this->data, $this->languages, $this->urls, $site, $this->files, $this->meta,
            fn( int $id, string $langcode, bool $fallback, int $depth ) => $this->blocks->render( $id, $langcode, $fallback, $depth ), $warn, $warnOnce,
            // the grants of the nodes fetched for embeds and references are fetched together
            fn( int $nid, string $langcode ) => $this->access->restricted( $nid, $langcode, fn() => $this->data->prefetched( 'node_field_data', 'nid' ) ) );
        $this->blocks = new Drupal\Blocks( $this->reader, $this->data, $this->content, $this->languages, $this->urls, $this->menuName(), $this->drupalDomain,
            fn( string $name, string $lang, array $element, array $fileIds ) => SharedElements::save( $name, $lang, $element, $fileIds, $this->editor ), $warn, $warnOnce );
        $this->redirects = new Drupal\Redirects( $this->reader, $this->schema, $this->languages, $this->urls, $this->nodes, $site );
        $this->tree = new Drupal\Tree( $this->reader, $this->schema, $this->urls, $this->nodes, $this->reader->menu( $this->menuName() ) );
    }


    /**
     * Returns the reader for the Drupal 7 or Drupal 8+ database.
     */
    protected function createReader( Connection $db ): Drupal\Reader
    {
        $warn = fn( string $msg ) => $this->warn( $msg );
        // the tables are listed once for the version check and the reader
        $tables = new Tables( $db );

        return Drupal\V7::is( $tables )
            ? new Drupal\V7( $db, $warn, fn( string $key, string $msg ) => $this->warnOnce( $key, $msg ), $tables )
            : new Drupal\V8( $db, $warn, $tables );
    }


    /**
     * Returns the name of the Drupal menu used for the page hierarchy.
     */
    protected function menuName(): string
    {
        return $this->stringOption( 'menu' ) ?: $this->reader->defaultMenu();
    }


    /**
     * Imports a single Drupal node including its translations as a Pagible page.
     *
     * Pages imported by a previous run are updated and moved below the new parent page.
     *
     * @param object{title: string, status: int, nid: int, created: int, changed?: int, type: string, langcode?: string} $node
     */
    protected function importNode( object $node, PageView $parent ): PageView
    {
        // before rendering, so pages of restricted nodes which fail to import are known
        $access = $this->nodeAccess( $node );
        $slug = $this->urls->slug( $node, true );
        $this->prefetchNodePages( $node->nid, $slug );

        // nodes not changed since the given date aren't rendered again
        if( $this->unchangedSince( $node->nid ) && ( $page = $this->previousPage( $slug ) ) ) {
            return $this->keep( $node, $page, $parent, $slug, $access );
        }

        ['page' => $page, 'status' => $status] = $this->saveNode( $node, $slug, $access,
            fn( array $data, array $content ) => $this->savePage( $slug, $data, $content, $parent ) );

        return $this->imported( $node->nid, $page, $node->title, $slug, $status );
    }


    /**
     * Returns the access values of the page of the node.
     *
     * Unpublished nodes keep the access of their pages, the access of published ones is checked
     * before rendering, so pages of restricted nodes which fail to import are known.
     *
     * @param object{title: string, status: int, nid: int, langcode?: string} $node
     * @return array<int, string>|false|null Access values, NULL for public pages or FALSE to keep the access
     */
    protected function nodeAccess( object $node ): array|false|null
    {
        return empty( $node->status ) ? false : $this->access->node( $node );
    }


    /**
     * Renders the node in its own language and saves it with its access values, pending draft and translations.
     *
     * @param object{title: string, status: int, nid: int, created: int, changed?: int, type: string, langcode?: string} $node
     * @param string $slug URL path of the page
     * @param array<int, string>|false|null $access Access values from Drupal\Access::node() or FALSE to keep the access
     * @param \Closure(array<string, mixed>, array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>, meta: array<string, mixed>}): array{page: PageView, status: Status} $save Saves the page data and content as page
     * @param array<string, mixed> $replace Page data replacing the one of the node, e.g. the tag of the root page
     * @return array{page: PageView, status: Status} Saved page and its status
     */
    protected function saveNode( object $node, string $slug, array|false|null $access, \Closure $save, array $replace = [] ): array
    {
        $content = $this->nodeContent( $node, $node->langcode ?? '', true );
        $data = array_replace( $this->nodePageData( $node, $slug, true ), $replace );

        ['page' => $page, 'status' => $status] = $result = $save( $data, $content );

        $this->touch( $page, $node );
        $this->setAccess( $page, $access );
        $this->pending( $page, $node, $data, $content, true );
        $this->saveTranslations( $node, $page, $status === Status::Imported );

        return $result;
    }


    /**
     * Imports the node with its book or alias parents first if it isn't part of the menu.
     *
     * A node in a book outline of the Book module is imported below its parent in the book,
     * otherwise a node with the alias "/about/team" is imported below the node with the alias "/about".
     *
     * @param array<int, bool> $seen Node IDs already visited to avoid loops
     */
    protected function importByAlias( int $nid, PageView $root, array $seen = [] ): void
    {
        if( $this->createdPages->has( $nid ) || isset( $this->failedNodes[$nid] ) || !$this->nodes->has( $nid ) ) {
            return;
        }

        $parentNid = $this->tree->parent( $nid );

        if( $parentNid && !isset( $seen[$parentNid] ) ) {
            $this->importByAlias( $parentNid, $root, $seen + [$nid => true] );
        }

        $this->importTree( $nid, $parentNid ? $this->createdPage( $parentNid ) ?? $root : $root );
    }


    /**
     * Imports all nodes, using menu and alias hierarchy when available.
     *
     * The Drupal front page is imported into the root page if the root page was created by the import.
     */
    protected function importNodes( PageView $root ): void
    {
        $nids = $this->nodes->keys()->map( fn( $nid ) => (int) $nid )->all();
        // the front page is imported into the root page and uses its URL if the root page was created by the import
        $this->urls->setRootNode( $this->isImported( $root ) ? $this->urls->configuredFront() : null );

        // menu link pages get variants in all languages of the imported translations
        $codes = [];

        foreach( $this->translated as $titles ) {
            $codes += $titles;
        }

        $this->langcodes = Collection::make( array_keys( $codes ) )->map( fn( $code ) => (string) $code )
            ->filter( fn( $code ) => ( $this->languages->language( $code )['lang'] ?? $this->lang ) !== $this->lang )->sort()->values()->all();

        if( $this->since !== null ) {
            $this->changed = $this->fetchChanged( $nids, $this->since );
            $this->refreshBlocks();
        }

        $sequence = array_values( $this->tree->sequence() );
        $this->data->sequence( $sequence, $this->unchangedSince( ... ), $this->nodes->map( fn( $node ) => (string) $node->type )->all() );

        $this->importFront( $root );

        foreach( $this->tree->roots() as $link ) {
            $this->importLink( $link, $root );
        }

        foreach( $sequence as $nid ) {
            $this->importByAlias( $nid, $root );
        }

        $this->protect();

        $this->totals( $this->nodes->count(), 'nodes' );

        $this->subtotals( $this->linkTally, 'menu links' );

        $this->importTerms( $root );
        $this->reportViews();
        $this->importRedirects( $root );
        $this->reportStale();
    }


    /**
     * Lists the Drupal nodes which would be imported, only the ones changed since the --since date if given.
     *
     * @param Collection<int, \stdClass> $nodes Drupal nodes
     */
    protected function printDryRun( Collection $nodes ): void
    {
        $this->changed = $this->since !== null ? $this->fetchChanged( $nodes->pluck( 'nid' )->all(), $this->since ) : [];

        foreach( $nodes as $node )
        {
            if( !$this->unchangedSince( $node->nid ) ) {
                $this->line( "  [{$node->nid}] {$node->title} ({$node->type})" );
            }
        }

        $this->info( static::DRY_RUN );
    }


    /**
     * Fetches the pages of the node and the next nodes in the import order and their variants at once if the page of the node isn't fetched yet.
     *
     * @param int $nid Node ID
     * @param string $slug URL path of the node
     */
    protected function prefetchNodePages( int $nid, string $slug ): void
    {
        if( $this->isPrefetched( $slug ) ) {
            return;
        }

        $slugs = [$nid => $slug];

        foreach( array_slice( $this->nextNodes( $nid, CmsDB::IN_SIZE ), 1 ) as $id )
        {
            if( $next = $this->nodes->get( $id ) ) {
                $slugs[$id] = $this->urls->slug( $next, true );
            }
        }

        // the variants of the existing pages of translated nodes are fetched at once for keep() and saveTranslations()
        $this->prefetchPagesWithVariants( $slugs, fn( $id ) => isset( $this->translated[$id] ) );
    }


    /**
     * Returns the ID of the node and the IDs of the next nodes in the import order which aren't imported yet.
     *
     * @param int $nid Node ID
     * @param int $count Maximum number of node IDs
     * @return array<int, int> Node IDs, the given one first
     */
    protected function nextNodes( int $nid, int $count ): array
    {
        return $this->data->next( $nid, $count, fn( int $id ) => !$this->createdPages->has( $id ) && !isset( $this->failedNodes[$id] ) && $this->nodes->has( $id ) );
    }


    /**
     * Returns the data of the page for the node using the menu link title as page name and the Metatag title.
     *
     * @param object{nid: int, type: string, title: string, status: int, langcode?: string} $node
     * @param bool $fallback TRUE to use the body of another language for the summary token if none exists for the language
     * @return array<string, mixed>
     */
    protected function nodePageData( object $node, string $slug, bool $fallback ): array
    {
        $data = $this->pageData( $node->title, $slug, (int) $node->status );
        $titles = $this->tree->names( $node->nid );
        $langcode = $node->langcode ?? '';

        // translations without translated menu link keep their own title
        $default = ( $this->nodes->get( $node->nid )->langcode ?? null ) === $langcode;

        if( $name = $titles[$langcode] ?? ( $default ? reset( $titles ) : '' ) ) {
            $data['name'] = $name;
        }

        if( $title = $this->metaTitle( $node, $langcode, $fallback ) ) {
            $data['title'] = $title;
        }

        return $data;
    }


    /**
     * Returns the Metatag title of the node shortened to the maximum length of page titles.
     *
     * @param object{nid: int, type: string, title: string} $node
     * @param string $langcode Drupal language code
     * @param bool $fallback TRUE to use field values of another language if none exist for the language
     * @return string Meta title or empty string if there's none
     */
    protected function metaTitle( object $node, string $langcode, bool $fallback ): string
    {
        $title = (string) ( $this->meta->tags( $node, $langcode, $fallback )['title'] ?? '' );

        return $title !== '' ? Str::limit( $title, Elements::TITLE_SIZE, '…', true ) : '';
    }


    /**
     * Creates or updates the variants of the page from the node translations.
     *
     * @param object{nid: int, type: string} $node
     * @param bool $created TRUE if the page was created by this import, so it has no variants yet
     */
    protected function saveTranslations( object $node, PageView $page, bool $created = false ): void
    {
        $translations = $this->nodeTranslations( $node->nid );
        $rows = $this->translationRows( $translations, fn( $translation ) => (string) $translation->langcode,
            fn( $translation, array $language ) => ['language' => $language, 'title' => (string) $translation->title, 'translation' => $translation] );

        // the variants of all languages including trashed ones are fetched at once, pages created by this import have none
        $this->saveVariants( count( $translations ) && !$created ? $this->variants( $page ) : [], $rows, function( array $row, ?PageView $existing ) use ( $node, $page )
        {
            $translation = $row['translation'];
            $content = $this->nodeContent( $translation, $translation->langcode, false );
            // translations of the front page use the language prefix or the root of the domain of their language, e.g. "/de"
            $slug = $this->urls->translationSlug( $translation );

            $data = $this->nodePageData( $translation, $slug, false );

            // the access of the page applies to all variants, so translations restricted further aren't published
            if( !empty( $data['status'] ) && $this->access->stricter( $node, (string) $translation->langcode ) )
            {
                $this->warn( "  Disabled translation [{$node->nid}] {$translation->title} [{$translation->langcode}] because its Drupal node access is restricted further than the one of the page" );
                $data['status'] = 0;
            }

            // term pages don't link to translations which are unpublished or restricted further
            if( empty( $data['status'] ) ) {
                $this->hiddenTranslations[$node->nid][(string) $translation->langcode] = true;
            } else {
                unset( $this->hiddenTranslations[$node->nid][(string) $translation->langcode] );
            }

            if( $variant = $this->saveVariant( $page, $row['language'], $slug, $data, $content, $existing ) )
            {
                $this->touch( $variant, $translation );
                $this->pending( $variant, $translation, $data, $content, false );
            }

            return $variant;
        } );
    }


    /**
     * Returns the rows saved as variants by saveVariants() for the translations in the imported languages.
     *
     * Translations in unknown languages and in the language of the imported pages are skipped.
     *
     * @template T
     * @template R of array{language: array{lang: string, domain: string}, title: string}
     * @param iterable<T> $items Translations of a node, term or menu link
     * @param \Closure(T): string $langcode Returns the Drupal language code of the translation
     * @param \Closure(T, array{lang: string, domain: string}): R $row Returns the row with the given language, the title and the other values of the translation
     * @return list<R> Rows of the translations
     */
    protected function translationRows( iterable $items, \Closure $langcode, \Closure $row ): array
    {
        $rows = [];

        foreach( $items as $item )
        {
            if( ( $language = $this->languages->language( $langcode( $item ) ) ) && $language['lang'] !== $this->lang ) {
                $rows[] = $row( $item, $language );
            }
        }

        return $rows;
    }


    /**
     * Sets the creation and last modification dates of the page to the ones of the Drupal node.
     *
     * The page variant is also remembered as saved by this import. The dates are written
     * together for all pages of the batch before it's committed, see sourceDates().
     *
     * @param object{created?: int, changed?: int} $node
     */
    protected function touch( PageView $page, object $node ): void
    {
        $this->markSaved( $page->variant_id );

        $this->sourceDates( $page,
            ( $node->created ?? 0 ) > 0 ? date( 'Y-m-d H:i:s', (int) $node->created ) : null,
            ( $node->changed ?? 0 ) > 0 ? date( 'Y-m-d H:i:s', (int) $node->changed ) : null
        );
    }


    /**
     * Remembers the saved translation as saved by this import, so it's not reported as stale.
     */
    #[\Override]
    protected function variantSaved( PageView $variant ): void
    {
        $this->markSaved( $variant->variant_id );
    }


    /**
     * Imports the Drupal front page node into the root page.
     *
     * The front page is configured in "system.site" as node path (e.g. "/node/1") or alias.
     * Root pages which weren't created by the import, were changed since or are in another language aren't overwritten,
     * the front page is imported as normal page then.
     */
    protected function importFront( PageView $root ): void
    {
        /** @var object{title: string, status: int, nid: int, created: int, changed?: int, type: string, langcode?: string}|null $node */
        $node = ( $nid = $this->urls->configuredFront() ) ? $this->nodes->get( $nid ) : null;

        if( !$node ) {
            return;
        }

        if( !$this->isImported( $root ) ) {
            $this->warn( "  Imported front page [{$node->nid}] {$node->title} as normal page because the root page already exists" );
            return;
        }

        $page = $this->transaction( "[{$node->nid}] {$node->title}", function() use ( $node, $root ) {
            $access = $this->nodeAccess( $node );

            // the root page is only updated, so it has variants already
            ['status' => $status] = $this->saveNode( $node, '/', $access,
                fn( array $data, array $content ) => ['page' => $root, 'status' => $this->updateVersion( $root, $data, $content )],
                ['tag' => Pages::TAG_ROOT, 'status' => Pages::STATUS_PUBLISHED] );

            return $this->imported( $node->nid, $root, $node->title, '', $this->newRoot ? Status::Imported : $status );
        } );
        $this->data->forget( $node->nid );

        if( !$page )
        {
            $this->urls->setRootNode( null );

            if( isset( $this->restricted[$node->nid] ) ) {
                $this->warn( "  Check the access of the root page, the access of the front page [{$node->nid}] {$node->title} is restricted in Drupal" );
            }

            return;
        }

        $this->importChildren( Drupal\Tree::nodeKey( $node->nid ), $root );
    }


    /**
     * Imports the taxonomy terms of the vocabularies from the --terms option as hidden pages.
     *
     * Only terms with URL alias are imported. Their pages contain the term description and links to
     * the imported pages of the newest 100 nodes tagged with the term, newest first. Translations of the terms
     * in the imported languages become translations of their pages.
     */
    protected function importTerms( PageView $root ): void
    {
        $tally = new Tally();
        $terms = new Drupal\Terms( $this->reader, $this->schema, $this->languages, $this->urls, $this->content, $this->nodes, fn( string $msg ) => $this->warn( $msg ) );

        foreach( LazyCollection::make( fn() => $terms->all( $this->vocabularies ) )->chunk( CmsDB::IN_SIZE ) as $items )
        {
            // the pages of the terms and the variants of the pages of translated terms are fetched at once
            $this->prefetchPagesWithVariants( $items->map( fn( $item ) => (string) $item['slug'] )->all(), fn( $key ) => !empty( $items->get( (int) $key )['translations'] ) );

            foreach( $items as $item )
            {
                // term pages are public and only link to the pages of the imported nodes which aren't restricted
                $nids = array_values( array_filter( $item['nids'], fn( $nid ) => $this->createdPages->has( $nid ) && !isset( $this->restricted[$nid] ) ) );

                $tally->add( $this->transaction( "term [{$item['term']->tid}] {$item['term']->name}",
                    fn() => $this->importTerm( $terms, $item['term'], $item['slug'], $nids, $root, $item['translations'] ) ) );
            }
        }

        $this->subtotals( $tally, 'term pages' );
    }


    /**
     * Imports the taxonomy term as hidden page below the root page.
     *
     * @param Drupal\Terms $terms Renders the content of the term pages
     * @param \stdClass $term Record of the taxonomy_term_field_data table
     * @param string $slug URL path of the page
     * @param array<int, int> $nids IDs of the imported nodes tagged with the term
     * @param array<int, array{term: \stdClass, slug: string}> $translations Translations of the term and their URL paths
     * @return Status Status of the term page
     */
    protected function importTerm( Drupal\Terms $terms, \stdClass $term, string $slug, array $nids, PageView $root, array $translations = [] ): Status
    {
        $content = $terms->content( $term, $this->visibleNids( $nids, (string) $term->langcode ) );
        $data = $this->pageData( (string) $term->name, $slug, Pages::STATUS_HIDDEN );

        ['page' => $page, 'status' => $status] = $this->savePage( $slug, $data, $content, $root );

        $this->markSaved( $page->variant_id );
        $this->info( '  ' . $status->label() . ': ' . $data['name'] . " (/{$slug})" );

        $rows = $this->translationRows( $translations, fn( $translation ) => (string) $translation['term']->langcode,
            fn( $translation, array $language ) => ['language' => $language, 'title' => (string) $translation['term']->name, 'term' => $translation['term'], 'slug' => $translation['slug']] );

        // the variants of all languages including trashed ones are fetched at once
        $this->saveVariants( $translations ? $this->variants( $page ) : [], $rows, fn( array $row, ?PageView $existing ) => $this->saveVariant( $page, $row['language'], $row['slug'],
            $this->pageData( $row['title'], $row['slug'], Pages::STATUS_HIDDEN ), $terms->content( $row['term'], $this->visibleNids( $nids, (string) $row['term']->langcode ) ), $existing ) );

        return $status;
    }


    /**
     * Returns the IDs of the nodes whose translations in the language aren't imported as disabled variants.
     *
     * The titles of unpublished translations and of translations restricted further than their
     * pages must not be shown on the public term pages in the language of the translation.
     *
     * @param array<int, int> $nids IDs of the imported nodes tagged with the term
     * @param string $langcode Drupal language code of the term or its translation
     * @return array<int, int> IDs of the nodes linked on the term page in the language
     */
    protected function visibleNids( array $nids, string $langcode ): array
    {
        return array_values( array_filter( $nids, fn( $nid ) => !isset( $this->hiddenTranslations[$nid][$langcode] ) ) );
    }
}
