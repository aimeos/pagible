<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Commands;
use Aimeos\Cms\Concerns\PendingVersions;
use Aimeos\Cms\Concerns\Statamic\Entries;
use Aimeos\Cms\Concerns\Statamic\Index;
use Aimeos\Cms\Concerns\Statamic\Redirects;
use Aimeos\Cms\Concerns\Statamic\Translations;
use Aimeos\Cms\Concerns\Vanished;
use Aimeos\Cms\Import\Html;
use Aimeos\Cms\Import\Statamic\Assets;
use Aimeos\Cms\Import\Statamic\Content;
use Aimeos\Cms\Import\Statamic\Meta;
use Aimeos\Cms\Import\Statamic\Reader;
use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Illuminate\Support\Facades\DB;


class StatamicImport extends Commands
{
    use PendingVersions;
    use Entries;
    use Index;
    use Redirects;
    use Translations;
    use Vanished;

    /** Maximum number of entry IDs listed in warnings */
    protected const LIST_SIZE = 10;

    /** Number of tree nodes whose entries are fetched and imported at once */
    protected const TREE_SIZE = 100;

    /** Number of entries whose data is fetched and decoded at once */
    protected const CHUNK_SIZE = 100;

    /** Fields of the entries containing the featured image, asset fields with a single asset of the blueprint are used too */
    protected const IMAGE_FIELDS = ['featured_image', 'hero_image', 'image', 'cover'];

    /** Fields of the entries containing the social media image, which aren't used as featured image */
    protected const META_IMAGE_FIELDS = ['og_image', 'twitter_image'];

    /** Why the pages of previous imports are disabled, see Vanished */
    protected const VANISHED_REASON = "its Statamic entry isn't imported any more, e.g. it was deleted or unpublished or its collection isn't imported";

    /** Source records whose pages are disabled in plural, see Vanished */
    protected const VANISHED_SOURCE = 'Statamic entries';

    /**
     * Command name
     */
    protected $signature = 'cms:statamic-import
        {--connection=statamic : Database connection name for the Statamic database}
        {--domain= : Domain name for the imported pages}
        {--lang= : Language code for the imported pages, the language of the site by default or "en"}
        {--tenant= : Tenant ID for multi-tenant setups}
        {--editor=statamic-import : Editor name for imported records}
        {--file-base=* : Base URL of the assets, for all containers (e.g. https://example.com/assets) or per container (e.g. --file-base=images=https://cdn.example.com/images)}
        {--container= : Handle of the asset container of asset fields without container, the only container of the asset_containers table or "assets" by default}
        {--collections=pages : Comma-separated list of Statamic collections to import}
        {--fields= : Comma-separated list of the entry fields containing the content}
        {--site= : Statamic site handle to import, the first site by default or "default"}
        {--language=* : Statamic site handle imported as page translation, with its language code and optional URL of a separate domain or URL path of the site if the sites aren\'t stored in the database (e.g. --language=de, --language=de:de, --language=de:de:/de/ or --language=fr:fr:https://example.fr/)}
        {--since= : Only import the entries changed since the date (e.g. 2026-01-31), the pages of the others are kept as imported before}
        {--dry-run : Show what would be imported without making changes}';

    /**
     * Command description
     */
    protected $description = 'Imports Statamic entries into Pagible CMS pages';

    protected Assets $assets;
    protected Content $content;
    protected Meta $meta;
    protected Reader $reader;
    protected bool $replacesRedirects = true;
    protected ?PageView $root = null;
    protected string $container = 'assets';
    /** Handle of the imported Statamic site */
    protected string $site = '';
    /** ID of the entry imported as root page */
    protected int|string|null $homeId = null;
    /** If the root page wasn't imported or was changed since, so the home entry isn't imported into it */
    protected bool $homeSkipped = false;
    /** @var array<string, array{lang: string, domain: string}> Languages of the translations by site handle */
    protected array $languages = [];
    /** @var array<int|string, true> IDs of the entries whose import was attempted, they aren't imported again */
    protected array $attempted = [];
    /** @var array<string, string> Base URLs of the assets by container handle */
    protected array $fileBases = [];
    /** @var array<string, array{lang: string, url: string}> Language and URL of the Statamic sites by handle if they are stored in the database */
    protected array $sites = [];
    /** @var array<string, string> URL path prefixes of the translated sites like "de" by site handle */
    protected array $prefixes = [];
    /** @var array<string, string> URL schemes like "http" of the sites by handle if their URLs contain one */
    protected array $schemes = [];


    /**
     * Uses the content fields of the converter as default of the --fields option.
     */
    public function __construct()
    {
        $this->signature = str_replace( '{--fields= ', '{--fields=' . implode( ',', Content::FIELDS ) . ' ', $this->signature );
        parent::__construct();
    }


    /**
     * Execute command
     */
    public function handle(): int
    {
        if( !$this->init( 'Statamic' ) || !$this->sinceOption() || !$this->siteOptions() ) {
            return self::FAILURE;
        }

        $this->reader = new Reader( DB::connection( $this->connection ), $this->site, $this->listOption( 'collections' ), count( $this->sites ) );
        $this->parseOptions();

        $warn = fn( string $key, string $msg ) => $this->warnOnce( $key, '  ' . $msg );

        $this->assets = new Assets( $this->reader, $this->knownFile( ... ), fn( string $mime, string $name, string $url, string $alt ) => $this->createFile(
            $mime, $name, $url, options: $alt !== '' ? ['description' => [$this->lang => $alt]] : []
        ), $this->fileBases, $this->fileBase, $warn );
        // the default of the option is set by the constructor, an empty "--fields=" option also uses the default fields
        $this->content = new Content( $this->assets->import( ... ), $this->reference( ... ), $this->container,
            $this->listOption( 'fields' ) ?: Content::FIELDS, $warn );
        $this->meta = new Meta( fn( string $asset ) => $this->assets->import( $asset ), $this->container, $warn );
        $this->root = null;
        $this->resetVersions();

        $this->index();
        $this->checkSource();

        if( $this->entries === [] ) {
            $this->warn( 'No Statamic entries found.' );
            return self::SUCCESS;
        }

        $this->info( 'Found ' . count( $this->entries ) . ' Statamic entries.' );

        if( $this->option( 'dry-run' ) ) {
            $this->printDryRun();
            return self::SUCCESS;
        }

        $this->importCollections();
        $this->disableVanished();

        return $this->summary();
    }


    /**
     * Shows warnings about the Statamic data which isn't imported or only partly.
     */
    protected function checkSource(): void
    {
        foreach( $this->unroutable as $collection => $count ) {
            $this->warn( "Skipped {$count} entries of the \"{$collection}\" collection because the collection has no route for the \"{$this->site}\" site, so they have no URLs" );
        }

        $collections = array_values( array_unique( $this->collectionOf ) );

        foreach( $collections as $collection )
        {
            if( !$this->reader->hasSettings( $collection ) ) {
                $this->warn( "The settings of the \"{$collection}\" collection aren't stored in the database, so its routes, tree, mount, date behavior and protection are ignored. "
                    . 'Move them to the database by "php please eloquent:import-collections" in your Statamic installation' );
            } elseif( $this->reader->isStructured( $collection ) && !isset( $this->trees[$collection] ) ) {
                $this->warn( "The tree of the \"{$collection}\" collection isn't stored in the database for the \"{$this->site}\" site, so its entries aren't ordered and nested. "
                    . 'Move it to the database by "php please eloquent:import-collections" in your Statamic installation' );
            } elseif( isset( $this->parentTrees[$collection] ) ) {
                $this->warn( "The tree of the \"{$collection}\" collection isn't stored in the database for the \"{$this->site}\" site, so its entries are nested by their parents but not ordered like in the tree. "
                    . 'Move it to the database by "php please eloquent:import-collections" in your Statamic installation' );
            }
        }

        foreach( $collections as $collection )
        {
            if( !$this->reader->blueprints->has( $collection ) ) {
                $this->warn( "The blueprints of the \"{$collection}\" collection aren't stored in the database, so the settings of its Markdown, Text, asset and Grid fields are unknown and guessed from the field names. "
                    . 'Move them to the database by "php please eloquent:import-blueprints" in your Statamic installation' );
            }
        }

        $skipped = $this->languages !== [] ? $this->reader->unrelated( array_keys( $this->languages ) ) : ['unrelated' => [], 'unpublished' => []];
        $reasons = [
            'unrelated' => "they aren't localizations of entries in the \"{$this->site}\" site",
            'unpublished' => "their entries in the \"{$this->site}\" site aren't published",
        ];

        foreach( array_filter( $skipped ) as $reason => $ids )
        {
            $list = implode( ', ', array_slice( $ids, 0, static::LIST_SIZE ) ) . ( count( $ids ) > static::LIST_SIZE ? ', …' : '' );
            $this->warn( 'Skipped ' . count( $ids ) . " entries of the translated sites because {$reasons[$reason]}: {$list}" );
        }
    }


    /**
     * Returns the URL paths of all imported entries for disableVanished().
     *
     * @return array<string, bool> URL paths without slashes as keys
     */
    protected function importedPaths(): array
    {
        // the generated paths are in the paths of the entries too, their keys aren't paths
        $paths = ['' => true];

        foreach( $this->paths as $path )
        {
            if( $path !== null ) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }


    /**
     * Reads the asset container, the base URLs of the assets and the languages of the translations.
     */
    protected function parseOptions(): void
    {
        // Statamic uses the only asset container for asset fields without container
        $containers = $this->reader->containerHandles() ?? [];
        $this->container = $this->stringOption( 'container' ) ?: ( count( $containers ) === 1 ? $containers[0] : 'assets' );
        $this->fileBases = [];
        $this->fileBase = '';

        foreach( (array) $this->option( 'file-base' ) as $value )
        {
            if( !is_string( $value ) || ( $value = trim( $value ) ) === '' ) {
                continue;
            }

            // base URLs of containers are prefixed by the container handle, e.g. "images=https://cdn.example.com/images"
            if( preg_match( '/^([\w-]+)=(.+)$/s', $value, $match ) ) {
                $this->fileBases[$match[1]] = rtrim( $match[2], '/' );
            } else {
                $this->fileBase = rtrim( $value, '/' );
            }
        }

        $values = [];
        $this->prefixes = [];
        $this->schemes = [];

        // absolute URLs to the pages of the imported site use the scheme of the site URL
        if( preg_match( '#^(https?)://#i', $this->sites[$this->site]['url'] ?? '', $match ) ) {
            $this->schemes[$this->site] = strtolower( $match[1] );
        }

        foreach( (array) $this->option( 'language' ) as $value )
        {
            $value = $this->siteLanguage( $value );

            if( is_string( $value ) && count( $parts = explode( ':', trim( $value ), 3 ) ) >= 2 )
            {
                // the URL path of the site like "/de/" prefixes the URLs of its entries in Statamic
                $this->prefixes[$parts[0]] = $this->prefix( $parts[2] ?? $this->sites[$parts[0]]['url'] ?? '' );

                // URLs without domain like "/de/" only set the path of the site
                if( isset( $parts[2] ) && preg_match( '#^/(?!/)#', $parts[2] ) ) {
                    $value = $parts[0] . ':' . $parts[1];
                }

                // the URLs of sites with an own domain keep their scheme
                if( isset( $parts[2] ) && preg_match( '#^(https?)://#i', $parts[2], $match ) ) {
                    $this->schemes[$parts[0]] = strtolower( $match[1] );
                }
            }

            $values[] = $value;
        }

        $this->languages = Variants::options( $values, 'Statamic' );
    }


    /**
     * Returns the URL path prefix of a Statamic site from its URL.
     *
     * Antlers tags like "{{ config:app:url }}" in the URL are removed, e.g. "{{ config:app:url }}/de/" is "de".
     *
     * @param string $url Absolute or relative URL of the site like "https://example.com/de/" or "/de/"
     * @return string URL path without slashes, empty if the site has no path
     */
    protected function prefix( string $url ): string
    {
        $url = trim( (string) preg_replace( '/\{\{.*?\}\}/s', '', $url ) );
        $url = (string) preg_replace( '~^(?:' . Html::SCHEME . ')?//[^/?#]*~i', '', $url );
        $path = strtok( $url, '?#' );

        return is_string( $path ) ? trim( $path, '/' ) : '';
    }


    /**
     * Prints the entries which would be imported and the pages which would be disabled.
     */
    protected function printDryRun(): void
    {
        $listed = [];

        // the entries are listed in import order like by importCollections(), the tree entries of each collection first,
        // so entries with the same title get the same generated paths as by the import, entries without URL aren't imported
        foreach( $this->order( $this->listOption( 'collections' ), $this->reader->mounts() ) as $handle )
        {
            $ids = [];

            foreach( $this->flatten( $this->trees[$handle] ?? [], $this->reader->expectsRoot( $handle ) ) as $nodes ) {
                $ids = array_merge( $ids, array_column( $nodes, 'entry' ) );
            }

            foreach( $this->chunks( $handle ) as $chunk ) {
                $ids = array_merge( $ids, $chunk );
            }

            $ids = array_filter( array_unique( $ids ), fn( $id ) => $id !== null && !isset( $listed[$id] ) );
            $listed += array_fill_keys( $ids, true );

            // the data containing the titles is fetched for a chunk of entries at once
            foreach( array_chunk( $ids, static::CHUNK_SIZE ) as $chunk )
            {
                foreach( $this->reader->withData( $this->rows( $chunk ) ) as $entry )
                {
                    $title = $this->reader->title( $entry, $this->reader->data( $entry ) );
                    $path = $this->entryPath( $entry->id, $title );

                    $this->line( "  [{$entry->id}] ({$entry->collection}) {$title} (/{$path})" );
                }
            }
        }

        $this->printVanished();
        $this->info( static::DRY_RUN );
    }


    /**
     * Returns the --language option value with the language and domain of the site stored in the database.
     *
     * Values like "de" only containing the site handle are completed by the language of the site and its
     * URL if the site is on another domain than the imported site.
     *
     * @param mixed $value Option value like "site", "site:lang" or "site:lang:url"
     * @return mixed Option value like "site:lang" or "site:lang:url" or the unchanged value
     */
    protected function siteLanguage( mixed $value ): mixed
    {
        if( !is_string( $value ) || str_contains( $value, ':' ) || !isset( $this->sites[$value = trim( $value )] ) || ( $lang = $this->sites[$value]['lang'] ) === '' ) {
            return $value;
        }

        $url = (string) preg_replace( '#^//#', 'https://', $this->sites[$value]['url'] );
        $host = is_string( $host = parse_url( $url, PHP_URL_HOST ) ) && preg_match( '#^https?://#i', $url ) && !str_contains( $url, '{{' ) ? strtolower( $host ) : null;
        // relative URLs of the imported site like "/" are at the domain of the imported pages or of the application, hosts are case insensitive
        $own = is_string( $own = parse_url( $this->sites[$this->site]['url'] ?? '', PHP_URL_HOST ) ) && !str_contains( $own, '{{' )
            ? [$own] : array_filter( [$this->domain, parse_url( (string) config( 'app.url' ), PHP_URL_HOST )], 'is_string' );
        $own = array_map( 'strtolower', $own );
        $authority = strtok( (string) preg_replace( '#^(?:' . Html::SCHEME . ')?//#i', '', $url ), '/' );

        // Antlers tags like "{{ env:DE_HOST }}" in the host can't be resolved, only the app URL is known
        if( is_string( $authority ) && str_contains( $authority, '{{' ) && !preg_match( '/^\{\{\s*(?:config:app:url|env:APP_URL|site:url)\s*\}\}$/', $authority ) ) {
            $this->warnOnce( "site-host:{$value}", "The host of the \"{$value}\" site URL \"{$url}\" contains Antlers tags, so its translations are imported for the domain of the imported site. Use --language={$value}:{$lang}:https://… if the site is on another domain" );
        }

        return $value . ':' . $lang . ( $host !== null && !in_array( $host, $own, true ) ? ':' . $url : '' );
    }


    /**
     * Reads the imported site and its language from the options or the sites stored in the database.
     *
     * @return bool TRUE if the site exists, FALSE if not
     */
    protected function siteOptions(): bool
    {
        $sites = Reader::sites( DB::connection( $this->connection ) );
        $this->sites = $sites ?? [];
        $this->site = $this->stringOption( 'site' ) ?: ( (string) array_key_first( $this->sites ) ?: 'default' );

        if( $this->sites !== [] && !isset( $this->sites[$this->site] ) )
        {
            $this->error( "Statamic site \"{$this->site}\" doesn't exist, available sites: " . implode( ', ', array_keys( $this->sites ) ) );
            return false;
        }

        // the language of the site is used if no language is given
        if( $this->lang === '' ) {
            $lang = $this->sites[$this->site]['lang'] ?? '';
            $this->lang = $lang !== '' && Utils::isValidLang( $lang ) ? $lang : 'en';
        }

        return true;
    }
}
