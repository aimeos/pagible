<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Illuminate\Support\Collection;


/**
 * Menu items of the imported Joomla menu, their hierarchy and the articles imported by them.
 *
 * Which menu items get own pages depends on the categories too, so CategoryItems selects them.
 */
class Menu
{
    /** @var array<int|string, \stdClass> Menu items by ID, only looked up by ID */
    protected array $items = [];

    /** @var array<int|string, true> IDs of the articles imported by the public menu items as keys */
    protected array $articles = [];

    /** @var array<int, \stdClass> Menu items without parent item in the menu */
    protected array $roots = [];

    /** @var array<int, array<int, \stdClass>> Child menu items by parent item ID */
    protected array $children = [];


    /**
     * Builds the hierarchy of the menu items and selects the articles imported by them.
     *
     * @param Collection<int, \stdClass> $items Menu items ordered by their position in the menu
     * @param Access $access Checks if guests can see the menu items
     * @param \Closure(string): void|null $warn Shows a warning about menu items whose parents form a cycle
     */
    public function __construct( Collection $items, Access $access, ?\Closure $warn = null )
    {
        $this->items = $items->keyBy( 'id' )->all();

        // the menu order is only needed while building the hierarchy
        $this->hierarchy( $items->values()->all() );
        $this->breakCycles( $items->values()->all(), $warn );
        $this->selectArticles( $access );
    }


    /**
     * Returns the menu item of the menu.
     *
     * @return \stdClass|null Menu item or NULL if it doesn't belong to the menu
     */
    public function item( int|string $id ): ?\stdClass
    {
        return $this->items[$id] ?? null;
    }


    /**
     * Tests if a public menu item of the menu imports the article below its parent page.
     *
     * Like the import of the menu items, restricted menu items leave their articles to the pages of their categories.
     */
    public function importsArticle( int|string $id ): bool
    {
        return isset( $this->articles[$id] );
    }


    /**
     * Returns the child menu items of the menu item.
     *
     * @param int|string $id ID of the menu item
     * @return array<int, \stdClass> Child menu items
     */
    public function children( int|string $id ): array
    {
        return $this->children[$id] ?? [];
    }


    /**
     * Returns the menu items in the order they are imported, each one directly followed by its descendants.
     *
     * @return \Generator<int, array{0: \stdClass, 1: int|null}> Menu items and the positions of their parent items
     *  in the import order, NULL for root items, by position
     */
    public function tree(): \Generator
    {
        $pos = 0;
        $stack = array_map( fn( $item ) => [$item, null], array_reverse( $this->roots ) );

        while( $node = array_pop( $stack ) )
        {
            yield $pos => $node;

            foreach( array_reverse( $this->children( $node[0]->id ) ) as $child ) {
                $stack[] = [$child, $pos];
            }

            $pos++;
        }
    }


    /**
     * Sorts the menu items into the root items and the child items of their parents.
     *
     * Menu items whose parent isn't in the menu are root items.
     *
     * @param array<int, \stdClass> $ordered Menu items ordered by their position in the menu
     */
    protected function hierarchy( array $ordered ): void
    {
        foreach( $ordered as $item )
        {
            $parentId = (int) ( $item->parent_id ?? Row::ROOT_ID );

            if( Row::isRootId( $parentId ) || !isset( $this->items[$parentId] ) ) {
                $this->roots[] = $item;
            } else {
                $this->children[$parentId][] = $item;
            }
        }
    }


    /**
     * Makes the first menu item of each parent cycle a root item.
     *
     * Menu items whose parents refer to each other are never reached from the root items and wouldn't be imported.
     *
     * @param array<int, \stdClass> $ordered Menu items ordered by their position in the menu
     * @param \Closure(string): void|null $warn Shows a warning about the menu items which become root items
     */
    protected function breakCycles( array $ordered, ?\Closure $warn ): void
    {
        $acyclic = [];
        $seen = array_fill_keys( array_map( fn( $node ) => $node[0]->id, iterator_to_array( $this->tree(), false ) ), true );

        foreach( $ordered as $item )
        {
            // descendants of the menu items in a cycle become reachable when the cycle is broken
            if( isset( $seen[$item->id] ) || !$this->inCycle( $item, $acyclic ) ) {
                continue;
            }

            $parentId = (int) $item->parent_id;
            $this->children[$parentId] = array_values( array_filter( $this->children[$parentId], fn( $child ) => $child !== $item ) );
            $this->roots[] = $item;

            // only the new root item and its descendants become reachable, no need to walk the whole tree again
            for( $stack = [$item]; $node = array_pop( $stack ); array_push( $stack, ...$this->children( $node->id ) ) ) {
                $seen[$node->id] = true;
            }

            if( $warn ) {
                $warn( '  Imported menu item ' . Row::label( $item ) . ' as top-level item because its parent items form a cycle' );
            }
        }
    }


    /**
     * Tests if the parent items of the menu item lead back to the menu item itself.
     *
     * Descendants of menu items outside of cycles can't be in a cycle either, so their parents aren't walked again.
     *
     * @param array<int, true> $acyclic IDs of the menu items known to be outside of cycles as keys, updated
     */
    protected function inCycle( \stdClass $item, array &$acyclic ): bool
    {
        $id = (int) $item->parent_id;

        for( $i = count( $this->items ); $i > 0 && isset( $this->items[$id] ) && !isset( $acyclic[$id] ); $i-- )
        {
            if( $id === (int) $item->id ) {
                return true;
            }

            $id = (int) $this->items[$id]->parent_id;
        }

        $acyclic[(int) $item->id] = true;
        return false;
    }


    /**
     * Selects the articles imported by the public menu items linking to them.
     *
     * @param Access $access Checks if guests can see the menu items
     */
    protected function selectArticles( Access $access ): void
    {
        foreach( $this->items as $item )
        {
            if( ( $articleId = MenuItem::article( $item ) ) !== null && $access->restriction( $item ) === null ) {
                $this->articles[$articleId] = true;
            }
        }
    }
}
