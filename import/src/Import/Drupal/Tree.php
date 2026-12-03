<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Illuminate\Support\Collection;


/**
 * Determines the page hierarchy of the Drupal nodes from the menu, the book outlines and the URL aliases.
 */
class Tree
{
    /** @var array{roots: array<int, array{nid: int|null, uuid: string, title: string, uri: string}>, children: array<string, array<int, array{nid: int|null, uuid: string, title: string, uri: string}>>} Menu links by parent key */
    protected array $menu = ['roots' => [], 'children' => []];
    /** @var array<int, array<string, string>> Menu link titles by node ID and Drupal language code */
    protected array $titles = [];
    /** @var array<string, array<string, string>> Translated menu link titles by link UUID and Drupal language code */
    protected array $linkTitles = [];
    /** @var array<int, int>|null Parent node IDs of the nodes in the book outlines by node ID */
    protected ?array $books = null;
    /** @var array<int, int> Weights of the nodes in the book outlines by node ID */
    protected array $bookWeights = [];


    /**
     * Initializes the object.
     *
     * @param Reader $reader Reader for the Drupal database
     * @param Schema $schema Configuration of the Drupal database
     * @param Urls $urls URL aliases of the imported nodes
     * @param Collection<int|string, mixed> $nodes Imported nodes by node ID
     * @param Collection<int, \stdClass> $links Menu links of all languages, also the disabled ones
     */
    public function __construct( protected Reader $reader, protected Schema $schema, protected Urls $urls, protected Collection $nodes, Collection $links )
    {
        $links = self::shown( $links );
        $this->menu = $this->map( $links->filter( fn( $link ) => !empty( $link->default_langcode ) )->values() );
        $this->titles = $this->linkNames( $links );

        foreach( $links->filter( fn( $link ) => empty( $link->default_langcode ) && trim( (string) $link->title ) !== '' ) as $link ) {
            $this->linkTitles[(string) $link->uuid][(string) $link->langcode] = trim( (string) $link->title );
        }
    }


    /**
     * Returns the key of the menu link used by children(), the one of the node for links to nodes.
     *
     * @param int|null $nid ID of the linked node or NULL for links to other targets
     * @param string $uuid UUID of the menu link
     * @return string Key of the menu link, e.g. "node:42" or "link:<uuid>"
     */
    public static function key( ?int $nid, string $uuid ): string
    {
        return $nid ? self::nodeKey( $nid ) : self::linkKey( $uuid );
    }


    /**
     * Returns the key of the menu links to the node used by children().
     *
     * @param int $nid Node ID
     * @return string Key of the node, e.g. "node:42"
     */
    public static function nodeKey( int $nid ): string
    {
        return 'node:' . $nid;
    }


    /**
     * Returns the key of the menu link to a target other than a node used by children().
     *
     * @param string $uuid UUID of the menu link
     * @return string Key of the menu link, e.g. "link:<uuid>"
     */
    public static function linkKey( string $uuid ): string
    {
        return 'link:' . $uuid;
    }


    /**
     * Returns the menu links shown at the top level.
     *
     * @return array<int, array{nid: int|null, uuid: string, title: string, uri: string}>
     */
    public function roots(): array
    {
        return $this->menu['roots'];
    }


    /**
     * Returns the menu links below the parent menu link.
     *
     * @param string $key Key of the parent menu link, e.g. "node:42" or "link:<uuid>"
     * @return array<int, array{nid: int|null, uuid: string, title: string, uri: string}>
     */
    public function children( string $key ): array
    {
        return $this->menu['children'][$key] ?? [];
    }


    /**
     * Returns the menu link titles of the node.
     *
     * @return array<string, string> Titles by Drupal language code
     */
    public function names( int $nid ): array
    {
        return $this->titles[$nid] ?? [];
    }


    /**
     * Returns the translated title of the menu link.
     *
     * @param string $uuid UUID of the menu link
     * @param string $langcode Drupal language code
     */
    public function title( string $uuid, string $langcode ): ?string
    {
        return $this->linkTitles[$uuid][$langcode] ?? null;
    }


    /**
     * Returns the IDs of the nodes in the order of the menu and the book outlines.
     *
     * @return array<int, int> Node IDs, the ones of the menu depth-first first
     */
    public function order(): array
    {
        $nids = $expanded = [];
        $links = array_reverse( $this->menu['roots'] );

        // depth-first like importLink(), the next link is at the end of the stack
        while( $link = array_pop( $links ) )
        {
            if( $link['nid'] ) {
                $nids[] = $link['nid'];
            }

            // links to the same node share their children, which may link to the node again
            if( isset( $expanded[$key = self::key( $link['nid'], $link['uuid'] )] ) ) {
                continue;
            }

            $expanded[$key] = true;
            array_push( $links, ...array_reverse( $this->children( $key ) ) );
        }

        return [...$nids, ...$this->bookOrder()];
    }


    /**
     * Returns the IDs of the nodes in the order they are imported: the front page, the nodes in the menu and all others.
     *
     * @return array<int, int> Unique node IDs of the imported nodes
     */
    public function sequence(): array
    {
        $order = [];

        foreach( [...array_filter( [$this->urls->configuredFront()] ), ...$this->order(), ...$this->nodes->keys()->all()] as $nid )
        {
            if( is_int( $nid ) && $this->nodes->has( $nid ) && !isset( $order[$nid] ) ) {
                $order[$nid] = count( $order );
            }
        }

        return array_keys( $order );
    }


    /**
     * Returns the ID of the parent node in the book outline or the one of the parent alias.
     *
     * @return int|null Node ID or NULL if the node has no parent
     */
    public function parent( int $nid ): ?int
    {
        return $this->bookParent( $nid ) ?? $this->aliasParent( $nid );
    }


    /**
     * Returns the menu links Drupal shows, without the disabled links and the links below them.
     *
     * Like Drupal, the subtrees of disabled links aren't shown, their children don't move up. Parents which
     * aren't links of the menu, e.g. the static menu links of modules, don't hide their children.
     *
     * @param Collection<int, \stdClass> $links Menu links of all languages, also the disabled ones
     * @return Collection<int, \stdClass> Shown menu links of all languages
     */
    protected static function shown( Collection $links ): Collection
    {
        $byKey = $links->filter( fn( $link ) => !empty( $link->default_langcode ) )->keyBy( fn( $link ) => 'menu_link_content:' . $link->uuid );
        $hidden = [];

        $isHidden = function( string $key ) use ( &$isHidden, &$hidden, $byKey ): bool
        {
            if( isset( $hidden[$key] ) || !( $link = $byKey->get( $key ) ) ) {
                return $hidden[$key] ?? false;
            }

            // links pointing back to their descendants aren't hidden by the loop
            $hidden[$key] = false;
            return $hidden[$key] = !(int) ( $link->enabled ?? 1 ) || !empty( $link->parent ) && $isHidden( (string) $link->parent );
        };

        return $links->reject( fn( $link ) => $isHidden( 'menu_link_content:' . $link->uuid ) )->values();
    }


    /**
     * Builds a menu map with the root links and the child links by parent key.
     *
     * Links without target like "<nolink>" and links to the front page aren't imported,
     * their child links are added to the next parent link instead.
     *
     * @param Collection<int, \stdClass> $menuTree Menu links in the default language
     * @return array{roots: array<int, array{nid: int|null, uuid: string, title: string, uri: string}>, children: array<string, array<int, array{nid: int|null, uuid: string, title: string, uri: string}>>}
     */
    protected function map( Collection $menuTree ): array
    {
        $map = ['roots' => [], 'children' => []];
        $byUuid = $menuTree->keyBy( fn( $link ) => 'menu_link_content:' . $link->uuid );
        $nids = $menuTree->mapWithKeys( fn( $link ) => [(string) $link->uuid => $this->urls->linkNid( $link )] );
        $skip = fn( \stdClass $link ) => Urls::isFront( $uri = $link->link__uri ?? '' ) || in_array( $uri, Urls::NO_TARGET, true );

        foreach( $menuTree as $link )
        {
            if( $skip( $link ) ) {
                continue;
            }

            $parent = !empty( $link->parent ) ? $byUuid->get( $link->parent ) : null;

            for( $seen = []; $parent && $skip( $parent ) && !isset( $seen[$parent->uuid] ); ) {
                $seen[$parent->uuid] = true;
                $parent = !empty( $parent->parent ) ? $byUuid->get( $parent->parent ) : null;
            }

            $item = [
                'nid' => $nids->get( (string) $link->uuid ),
                'uuid' => (string) $link->uuid,
                'title' => trim( (string) $link->title ),
                'uri' => (string) ( $link->link__uri ?? '' ),
            ];

            if( $parent && !$skip( $parent ) ) {
                $map['children'][self::key( $nids->get( (string) $parent->uuid ), (string) $parent->uuid )][] = $item;
            } else {
                $map['roots'][] = $item;
            }
        }

        return $map;
    }


    /**
     * Returns the menu link titles of the nodes in all languages.
     *
     * The first link of a node in the menu order is used if several links point to the same node.
     *
     * @param Collection<int, \stdClass> $links Menu links of all languages
     * @return array<int, array<string, string>> Titles by node ID and Drupal language code
     */
    protected function linkNames( Collection $links ): array
    {
        $nids = [];
        $titles = [];

        // translations share the link target of the link in the default language
        foreach( $links->filter( fn( $link ) => !empty( $link->default_langcode ) ) as $link ) {
            $nids[$link->uuid] ??= $this->urls->linkNid( $link );
        }

        foreach( $links as $link )
        {
            if( ( $nid = $nids[$link->uuid] ?? null ) && trim( (string) $link->title ) !== '' ) {
                $titles[$nid][(string) $link->langcode] ??= trim( (string) $link->title );
            }
        }

        return $titles;
    }


    /**
     * Returns the node ID of the parent alias of the node, e.g. of "/about" for "/about/team".
     *
     * The alias of the node in its language is used, parent aliases are found in all languages.
     */
    protected function aliasParent( int $nid ): ?int
    {
        $node = $this->nodes->get( $nid );
        $path = $node ? $this->urls->alias( $nid, $node->langcode ?? '', true ) : null;
        $parts = $path !== null ? explode( '/', trim( $path, '/' ) ) : [];

        while( count( $parts ) > 1 )
        {
            array_pop( $parts );

            if( ( $parentNid = $this->urls->aliasNid( implode( '/', $parts ) ) ) && $parentNid !== $nid ) {
                return $parentNid;
            }
        }

        return null;
    }


    /**
     * Returns the ID of the parent node in the book outline of the Book module.
     *
     * @return int|null Node ID or NULL if the node isn't part of a book, is the top of a book or its parent isn't imported
     */
    protected function bookParent( int $nid ): ?int
    {
        $pid = $this->books()[$nid] ?? 0;

        return $pid && $pid !== $nid && $this->nodes->has( $pid ) ? $pid : null;
    }


    /**
     * Returns the IDs of the nodes in the book outlines of the Book module in the order of the books.
     *
     * @return array<int, int> Node IDs ordered depth-first by weight and title like in Drupal
     */
    protected function bookOrder(): array
    {
        $children = [];

        foreach( $this->books() as $nid => $pid ) {
            $children[$pid][] = $nid;
        }

        $sort = fn( array $nids ) => Collection::make( $nids )->sortBy( [
            fn( $a, $b ) => $this->bookWeights[$a] <=> $this->bookWeights[$b],
            fn( $a, $b ) => strnatcasecmp( (string) ( $this->nodes->get( $a )->title ?? '' ), (string) ( $this->nodes->get( $b )->title ?? '' ) ),
        ] )->values()->all();

        $list = [];
        // the next node is at the end of the stack
        $stack = array_reverse( $sort( $children[0] ?? [] ) );

        while( ( $nid = array_pop( $stack ) ) !== null )
        {
            if( isset( $list[$nid] ) ) {
                continue;
            }

            $list[$nid] = $nid;
            array_push( $stack, ...array_reverse( $sort( $children[$nid] ?? [] ) ) );
        }

        return array_values( $list );
    }


    /**
     * Returns the parent node IDs of the nodes in the book outlines of the Book module.
     *
     * @return array<int, int> Parent node IDs by node ID, 0 for the top pages of the books
     */
    protected function books(): array
    {
        if( $this->books !== null ) {
            return $this->books;
        }

        $this->books = $this->bookWeights = [];

        // Drupal 8+ stores the parent in the "pid" column
        if( !$this->schema->hasColumn( 'book', 'pid' ) ) {
            return $this->books;
        }

        foreach( $this->reader->books() as $row )
        {
            $nid = (int) $row->nid;
            $this->books[$nid] = $nid === (int) $row->bid ? 0 : (int) $row->pid;
            $this->bookWeights[$nid] = (int) $row->weight;
        }

        return $this->books;
    }
}
