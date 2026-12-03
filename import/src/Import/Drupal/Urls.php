<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Utils;
use Illuminate\Support\Collection;


/**
 * Maps the Drupal languages, nodes and terms to the URLs of the imported pages.
 */
class Urls
{
    /** Link URI of the front page */
    public const FRONT = 'internal:/<front>';
    /** Route URI of the front page */
    public const FRONT_ROUTE = 'route:<front>';
    /** Link URI of menu links without target */
    public const NOLINK = 'route:<nolink>';
    /** Link URIs of menu links without own target */
    public const NO_TARGET = [self::NOLINK, 'route:<none>', 'route:<button>'];
    /** Prefix of the URIs of internal paths */
    public const INTERNAL = 'internal:/';
    /** Prefix of the URIs of unrouted paths relative to the Drupal root, e.g. "base:sites/default/files/manual.pdf" */
    public const BASE = 'base:';
    /** System path of the nodes before their ID */
    protected const NODE_PATH = '/node/';
    /** System path of the taxonomy terms before their ID */
    protected const TERM_PATH = '/taxonomy/term/';

    /** Node ID of the imported Drupal front page configured in "system.site" */
    protected ?int $configuredFront;
    /** Node ID of the Drupal front page imported into the root page or NULL if none is imported */
    protected ?int $rootNode = null;

    /** @var array<int, array<string, string>> URL aliases of the imported nodes by node ID and Drupal language code, only the first one per language */
    protected array $aliases = [];
    /** @var array<int, array<string, string>>|null URL aliases of the terms imported as pages by term ID and Drupal language code, only the first one per language */
    protected ?array $termAliases = null;
    /** @var array<string, int> Node IDs by the URL aliases of the imported nodes in all languages, the first alias record wins */
    protected array $aliasNids = [];


    /**
     * Initializes the object and fetches the URL aliases of the imported nodes.
     *
     * @param Reader $reader Reader for the Drupal database
     * @param Data $data Configuration and entities of the Drupal database
     * @param Languages $languages Languages and URL path prefixes of the Drupal language codes
     * @param string $lang Language code of the imported pages
     * @param Collection<int|string, mixed> $nodes Imported nodes by node ID
     * @param array<int, array<string, string>> $translated Titles of the imported node translations by Drupal language code and node ID
     * @param string $drupalDomain Machine name of the imported Domain Access domain or empty string for all nodes
     * @param array<int, string> $vocabularies Vocabularies whose terms are imported as pages
     */
    public function __construct(
        protected Reader $reader,
        protected Data $data,
        protected Languages $languages,
        protected string $lang,
        protected Collection $nodes,
        protected array $translated,
        protected string $drupalDomain = '',
        protected array $vocabularies = []
    ) {
        // only the alias strings used for the URLs and links are kept instead of all alias records
        $this->aliases = $this->reduce( $nodes->pluck( 'nid' )->all(), self::NODE_PATH, true );

        $this->configuredFront = $this->findFront();
    }


    /**
     * Returns the node ID of the imported Drupal front page configured in "system.site".
     *
     * @return int|null Node ID or NULL if no front page is configured or it isn't imported
     */
    public function configuredFront(): ?int
    {
        return $this->configuredFront;
    }


    /**
     * Returns the node ID of the Drupal front page imported into the root page, whose page uses the root URL.
     *
     * @return int|null Node ID or NULL if none is imported into the root page
     */
    public function rootNode(): ?int
    {
        return $this->rootNode;
    }


    /**
     * Sets the node ID of the Drupal front page imported into the root page.
     *
     * @param int|null $nid Node ID or NULL if none is imported into the root page
     */
    public function setRootNode( ?int $nid ): void
    {
        $this->rootNode = $nid;
    }


    /**
     * Returns the URL alias of the node in the language, without language or of any language.
     *
     * @param int $nid Node ID
     * @param string $langcode Drupal language code
     * @param bool $fallback TRUE to return the alias of another language if none exists for the language
     * @return string|null URL alias, e.g. "/about/team", or NULL if none is available
     */
    public function alias( int $nid, string $langcode, bool $fallback = false ): ?string
    {
        return $this->pick( $this->aliases[$nid] ?? [], $langcode, $fallback );
    }


    /**
     * Returns the URL alias of the term in the language, without language or of any language.
     *
     * @param int $tid Term ID of a term from the vocabularies imported as pages
     * @param string $langcode Drupal language code
     * @param bool $fallback TRUE to return the alias of another language if none exists for the language
     * @return string|null URL alias, e.g. "/tags/news", or NULL if none is available
     */
    public function termAlias( int $tid, string $langcode, bool $fallback = false ): ?string
    {
        return $this->pick( $this->termAliases()[$tid] ?? [], $langcode, $fallback );
    }


    /**
     * Returns the alias in the language, without language or of any language.
     *
     * @param array<string, string> $list URL aliases by Drupal language code in the order of the alias records
     * @param string $langcode Drupal language code
     * @param bool $fallback TRUE to return the alias of another language if none exists for the language
     * @return string|null URL alias or NULL if none is available
     */
    protected function pick( array $list, string $langcode, bool $fallback ): ?string
    {
        if( isset( $list[$langcode] ) ) {
            return $list[$langcode];
        }

        foreach( $list as $code => $alias )
        {
            if( in_array( $code, Languages::NEUTRAL, true ) ) {
                return $alias;
            }
        }

        return $fallback && $list ? reset( $list ) : null;
    }


    /**
     * Returns the URL path for a Drupal node from its URL alias or title.
     *
     * The complete alias is used to keep the URLs of the Drupal site, e.g. "about/team", including
     * the language prefix if Drupal detects the language by the URL path, e.g. "de/ueber-uns".
     *
     * @param object{nid: int, title: string, langcode?: string} $node
     * @param bool $fallback TRUE to use an alias of another language if none exists for the node language
     */
    public function slug( object $node, bool $fallback = false ): string
    {
        $path = trim( $this->alias( (int) $node->nid, $node->langcode ?? '', $fallback ) ?? '', '/' );
        $prefix = $this->languages->prefix( $node->langcode ?? '' );

        return ltrim( $prefix . '/' . ( $path !== '' ? $path : Utils::slugify( $node->title ) ), '/' );
    }


    /**
     * Returns the URL path of the page variant of the node translation.
     *
     * @param object{nid: int, title: string, langcode?: string} $translation Node translation
     * @return string URL path without slashes, see frontSlug() and slug()
     */
    public function translationSlug( object $translation ): string
    {
        return (int) $translation->nid === $this->rootNode ? $this->frontSlug( $translation ) : $this->slug( $translation );
    }


    /**
     * Returns the URL path of the translation of the front page imported into the root page.
     *
     * Translations of the front page use the language prefix, e.g. "de", and languages with their own domain
     * the root of their domain. Languages without both would share the URL of the root page, so they use the
     * alias or the title like other translations, see slug().
     *
     * @param object{nid: int, title: string, langcode?: string} $translation Translation of the front page
     * @return string URL path without slashes, empty for the root of the domain of the language
     */
    public function frontSlug( object $translation ): string
    {
        $langcode = (string) ( $translation->langcode ?? '' );

        if( ( $prefix = $this->languages->prefix( $langcode ) ) !== '' || ( $this->languages->language( $langcode )['domain'] ?? '' ) !== '' ) {
            return $prefix;
        }

        return $this->slug( $translation );
    }


    /**
     * Returns the URL of the imported node in the given language.
     *
     * Uses the translation of the node if available, otherwise the node in its default language.
     *
     * @param int $nid Node ID
     * @param string $langcode Drupal language code of the linking content
     * @return string|null URL path or NULL if the node isn't imported
     */
    public function node( int $nid, string $langcode ): ?string
    {
        $node = $this->nodes->get( $nid );

        if( !$node ) {
            return null;
        }

        $title = $this->translation( $nid, $node, $langcode );

        if( $nid === $this->rootNode ) {
            return '/' . ( $title !== null ? $this->frontSlug( (object) ['nid' => $nid, 'langcode' => $langcode, 'title' => $title] ) : '' );
        }

        return '/' . ( $title !== null ? $this->slug( (object) ['nid' => $nid, 'langcode' => $langcode, 'title' => $title] ) : $this->slug( $node, true ) );
    }


    /**
     * Returns the title of the imported node in the given language.
     *
     * Uses the title of the translation if available, otherwise the title of the node in its default language.
     *
     * @param int $nid Node ID
     * @param string $langcode Drupal language code
     * @return string|null Title or NULL if the node isn't imported
     */
    public function title( int $nid, string $langcode ): ?string
    {
        $node = $this->nodes->get( $nid );

        return $node ? $this->translation( $nid, $node, $langcode ) ?? (string) $node->title : null;
    }


    /**
     * Returns the URL of the page imported for the taxonomy term like importTerms() creates it.
     *
     * @param int $tid Term ID
     * @param string $langcode Drupal language code
     * @return string|null URL path or NULL if the term isn't imported as page
     */
    public function term( int $tid, string $langcode ): ?string
    {
        // terms without alias have no pages, so they aren't fetched
        if( !isset( $this->termAliases()[$tid] ) || !( $default = $this->data->entity( 'taxonomy_term_field_data', 'tid', $tid ) )
            || ( $base = trim( (string) $this->termAlias( $tid, (string) $default->langcode, true ), '/' ) ) === ''
        ) {
            return null;
        }

        $term = $this->data->entity( 'taxonomy_term_field_data', 'tid', $tid, $langcode );
        $language = $this->languages->language( $langcode );

        // translations are imported as variants with their own alias or the alias of the term
        if( $term && $term !== $default && ( $term->langcode ?? '' ) === $langcode && ( !isset( $term->status ) || $term->status )
            && $language && $language['lang'] !== $this->lang
        ) {
            return '/' . $this->termSlug( $tid, $langcode, $base );
        }

        return '/' . $this->termSlug( $tid, (string) $default->langcode, $base );
    }


    /**
     * Returns the URL path of the term page in the language like importTerms() creates it.
     *
     * Translations without own alias use the alias of the term with the language prefix like in Drupal.
     *
     * @param int $tid Term ID
     * @param string $langcode Drupal language code of the term or its translation
     * @param string $base URL alias of the term in its default language without surrounding slashes
     * @return string URL path without leading slash, e.g. "de/tags/news"
     */
    public function termSlug( int $tid, string $langcode, string $base ): string
    {
        $own = trim( (string) $this->termAlias( $tid, $langcode ), '/' );
        return ltrim( $this->languages->prefix( $langcode ) . '/' . ( $own ?: $base ), '/' );
    }


    /**
     * Returns the node ID of the front page configured in "system.site" as node path (e.g. "/node/1") or alias.
     *
     * @return int|null Node ID or NULL if no front page is configured or it isn't imported
     */
    protected function findFront(): ?int
    {
        $front = trim( (string) ( $this->data->schema()->config( 'system.site' )['page']['front'] ?? '' ), '/' );

        if( preg_match( '/^node\/(\d+)$/', $front, $m ) ) {
            $nid = (int) $m[1];
        } else {
            // the last node is used if several nodes have the same alias
            $nid = (int) $this->nodes->filter( fn( $node ) => ( $alias = $this->alias( (int) $node->nid, $node->langcode ?? '', true ) ) !== null
                && trim( $alias, '/' ) === $front )->keys()->last();
        }

        return $this->nodes->has( $nid ) ? $nid : null;
    }


    /**
     * Returns the URL aliases of the published terms of the vocabularies from the --terms option.
     *
     * @return array<int, array<string, string>> URL aliases by term ID and Drupal language code
     */
    protected function termAliases(): array
    {
        if( $this->termAliases !== null ) {
            return $this->termAliases;
        }

        $tids = $this->vocabularies && $this->data->schema()->hasTable( 'taxonomy_term_field_data' )
            ? $this->reader->termIds( $this->vocabularies )
            : [];

        return $this->termAliases = $this->reduce( $tids, self::TERM_PATH );
    }


    /**
     * Returns the first URL alias per language of the system paths.
     *
     * The alias records are fetched in chunks and only the alias strings are kept, so the records
     * of all paths aren't in memory at once.
     *
     * @param array<int, int|string> $ids Entity IDs
     * @param string $prefix System path before the ID, e.g. "/node/"
     * @param bool $index TRUE to map all aliases to the node IDs for the links to the nodes
     * @return array<int, array<string, string>> URL aliases by entity ID and Drupal language code in the order of the alias records
     */
    protected function reduce( array $ids, string $prefix, bool $index = false ): array
    {
        $paths = array_map( fn( $id ) => $prefix . $id, $ids );
        $result = [];

        foreach( array_chunk( $paths, \Aimeos\Cms\DB::IN_SIZE ) as $chunk )
        {
            foreach( $this->reader->aliases( $chunk, $this->drupalDomain ) as $path => $rows )
            {
                $id = (int) substr( (string) $path, strlen( $prefix ) );

                foreach( $rows as $row )
                {
                    $alias = (string) ( $row->alias ?? '' );
                    $result[$id][(string) ( $row->langcode ?? '' )] ??= $alias;

                    if( $index ) {
                        $this->aliasNids['/' . trim( rawurldecode( $alias ), '/' )] ??= $id;
                    }
                }
            }
        }

        return $result;
    }


    /**
     * Extracts a node ID from a menu link's link__uri field.
     *
     * Supports "entity:node/42", "internal:/node/42", "route:entity.node.canonical;node=42"
     * and "internal:/<alias>" links to aliases of imported nodes.
     */
    public function linkNid( \stdClass $link ): ?int
    {
        $uri = $link->link__uri ?? '';

        if( $node = self::nodeUri( $uri ) ) {
            return $node[0];
        }

        if( ( $path = self::internalPath( $uri ) ) !== null ) {
            return $this->aliasNid( $path );
        }

        return null;
    }


    /**
     * Returns the ID of the imported node using the URL alias in any language.
     *
     * If several nodes use the same alias, the node of the first alias record wins like for the URLs of the nodes,
     * i.e. the alias of the Domain Path domain before the site aliases and the newest site alias before older ones.
     *
     * Like Drupal decodes the request paths, encoded and raw aliases like "/%C3%BCber" and "/über" are the same.
     *
     * @param string $path URL alias with or without surrounding slashes, e.g. "/about/team"
     * @return int|null Node ID or NULL if no imported node uses the alias
     */
    public function aliasNid( string $path ): ?int
    {
        return $this->aliasNids['/' . trim( rawurldecode( $path ), '/' )] ?? null;
    }


    /**
     * Returns the path of an internal Drupal URI without query string, fragment and surrounding slashes.
     *
     * @param string $uri Drupal URI, e.g. "internal:/about/?page=1#top"
     * @return string|null Path like "about" or NULL if the URI isn't internal
     */
    public static function internalPath( string $uri ): ?string
    {
        if( !str_starts_with( $uri, self::INTERNAL ) ) {
            return null;
        }

        // strtok() would skip leading delimiters and return "page=2" for "internal:/?page=2"
        $path = substr( $uri, strlen( self::INTERNAL ) );
        return trim( substr( $path, 0, strcspn( $path, '?#' ) ), '/' );
    }


    /**
     * Returns the node ID and the query string and fragment of a Drupal URI linking to a node.
     *
     * Supports "entity:node/42", "internal:/node/42" and "route:entity.node.canonical;node=42",
     * each optionally followed by "?query" and "#fragment".
     *
     * @param string $uri Drupal URI, e.g. "entity:node/42?page=1#top"
     * @return array{0: int, 1: string}|null Node ID and query string with fragment or empty string, NULL if the URI doesn't link to a node
     */
    public static function nodeUri( string $uri ): ?array
    {
        if( preg_match( '/^(?:entity:node\/|internal:\/node\/|route:entity\.node\.canonical;node=)(\d+)([?#][^;]*)?(?:;|$)/', $uri, $m ) ) {
            return [(int) $m[1], $m[2] ?? ''];
        }

        return null;
    }


    /**
     * Tests if the Drupal URI links to the front page.
     *
     * @param string $uri Drupal URI, e.g. "internal:/<front>" or "route:<front>"
     * @return bool TRUE if the URI links to the front page, FALSE if not
     */
    public static function isFront( string $uri ): bool
    {
        return $uri === self::FRONT || $uri === self::FRONT_ROUTE;
    }


    /**
     * Returns the term ID of a Drupal URI linking to a taxonomy term.
     *
     * @param string $uri Drupal URI, e.g. "entity:taxonomy_term/5" or "internal:/taxonomy/term/5?page=1"
     * @return int|null Term ID or NULL if the URI doesn't link to a term
     */
    public static function termUri( string $uri ): ?int
    {
        return preg_match( '/^(?:entity:taxonomy_term\/|internal:\/taxonomy\/term\/)(\d+)(?:[?#]|$)/', $uri, $m ) ? (int) $m[1] : null;
    }


    /**
     * Returns the target path of a Drupal URI linking to a node, the front page, an internal or an unrouted path.
     *
     * @param string $uri Drupal URI, e.g. "entity:node/42?page=1", "internal:/<front>", "internal:/about" or "base:some/path"
     * @param \Closure(int): ?string $path Returns the URL path of the page created for the node ID or NULL if there's none
     * @return string|null URL path, empty string if the linked node isn't available or NULL for other URIs
     */
    public static function uriTarget( string $uri, \Closure $path ): ?string
    {
        if( $node = self::nodeUri( $uri ) ) {
            return ( $target = $path( $node[0] ) ) !== null ? '/' . ltrim( $target, '/' ) . $node[1] : '';
        }

        if( self::isFront( $uri ) ) {
            return '/';
        }

        if( str_starts_with( $uri, self::INTERNAL ) ) {
            return '/' . ltrim( substr( $uri, strlen( self::INTERNAL ) ), '/' );
        }

        // unrouted paths like files are relative to the Drupal root like internal paths
        if( str_starts_with( $uri, self::BASE ) ) {
            return '/' . ltrim( substr( $uri, strlen( self::BASE ) ), '/' );
        }

        return null;
    }


    /**
     * Returns the title of the imported translation of the node.
     *
     * @param int $nid Node ID
     * @param object $node Drupal node
     * @param string $langcode Drupal language code
     * @return string|null Title or NULL if the language is the one of the node or there's no translation in that language
     */
    protected function translation( int $nid, object $node, string $langcode ): ?string
    {
        return $langcode !== ( $node->langcode ?? '' ) ? $this->translated[$nid][$langcode] ?? null : null;
    }
}
