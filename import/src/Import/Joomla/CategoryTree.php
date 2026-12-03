<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Illuminate\Support\Collection;


/**
 * Walks up the Joomla category tree.
 *
 * The static methods walk up the passed categories, the objects keep the categories the Joomla router uses
 * and the IDs of their parents, shared by the routes of all languages.
 *
 * @phpstan-type Lineage array{categories: array<int, \stdClass>, stop: int}
 */
class CategoryTree
{
    /** @var array<int, list<int>> IDs of the routed categories and their parents by category ID, empty for categories which aren't routed */
    protected array $rootIds = [];


    /**
     * Initializes the object.
     *
     * Only categories Joomla routes are passed, which are published and guests can see.
     *
     * @param Collection<array-key, \stdClass> $categories Categories by ID
     */
    public function __construct( protected Collection $categories )
    {
    }


    /**
     * Returns the routed category.
     *
     * @return \stdClass|null Category or NULL if it isn't routed
     */
    public function get( int $catId ): ?\stdClass
    {
        return $this->categories->get( $catId );
    }


    /**
     * Returns the IDs of the routed category and its parent categories, the category first.
     *
     * @return list<int> Category IDs or an empty array if a category below the root category isn't routed
     */
    public function rootIds( int $catId ): array
    {
        if( isset( $this->rootIds[$catId] ) ) {
            return $this->rootIds[$catId];
        }

        // the root category isn't in the categories
        $lineage = self::lineage( $this->categories, $catId );
        return $this->rootIds[$catId] = Row::isRootId( $lineage['stop'] ) ? array_keys( $lineage['categories'] ) : [];
    }


    /**
     * Returns the IDs of the categories below the first one matching the condition.
     *
     * @param list<int> $lineage IDs of the category and its parents, the category first
     * @param \Closure(int): bool $top Returns TRUE for the category whose children are returned
     * @return list<int> IDs of the categories below, the category first, or all IDs if none matches
     */
    public static function below( array $lineage, \Closure $top ): array
    {
        $ids = [];

        foreach( $lineage as $id )
        {
            if( $top( $id ) ) {
                break;
            }

            $ids[] = $id;
        }

        return $ids;
    }


    /**
     * Returns the first one of the category and its parents which passes the test.
     *
     * @param Collection<array-key, \stdClass> $categories Categories by ID
     * @param int $catId ID of the first category
     * @param \Closure(\stdClass): bool $test Tests the category
     * @return \stdClass|null Category or NULL if none passes the test
     */
    public static function firstAncestor( Collection $categories, int $catId, \Closure $test ): ?\stdClass
    {
        foreach( self::ancestors( $categories, $catId ) as $category )
        {
            if( $test( $category ) ) {
                return $category;
            }
        }

        return null;
    }


    /**
     * Returns the category and its parents and the ID where walking up the tree stopped.
     *
     * The walk stops at the first parent which isn't in the categories, which is the root category
     * for complete trees, or at the first category repeated if the parents are cyclic. The stop ID is the one
     * of the first unknown parent like the root or, if the parents are cyclic, of the first category which
     * would be repeated, which is in the categories then and neither unknown nor the root.
     *
     * @param Collection<array-key, \stdClass> $categories Categories by ID
     * @param int $catId ID of the first category
     * @return Lineage Categories by ID, the category first, and the ID where the walk stopped
     */
    public static function lineage( Collection $categories, int $catId ): array
    {
        $path = [];
        $stop = $catId;

        foreach( self::ancestors( $categories, $catId ) as $id => $category )
        {
            $path[$id] = $category;
            $stop = (int) $category->parent_id;
        }

        return ['categories' => $path, 'stop' => $stop];
    }


    /**
     * Returns the IDs of the category and its parents including the ID where the walk stopped.
     *
     * The ID where the walk stopped is the root category for complete trees or the first parent which isn't known.
     * For cyclic parents, the ID where the walk stopped is already one of the categories and isn't added again,
     * so each ID is contained only once.
     *
     * @param Lineage $lineage Categories and the ID where the walk stopped, see lineage()
     * @return list<int> Category IDs, the category first
     */
    public static function pathIds( array $lineage ): array
    {
        $ids = array_keys( $lineage['categories'] );
        return isset( $lineage['categories'][$lineage['stop']] ) ? $ids : [...$ids, $lineage['stop']];
    }


    /**
     * Returns the category and its parents up to the first one which isn't in the categories.
     *
     * The root category isn't in the categories and categories which are their own parents are only returned once.
     *
     * @param Collection<array-key, \stdClass> $categories Categories by ID
     * @param int $catId ID of the first category
     * @return \Generator<int, \stdClass> Categories by ID
     */
    protected static function ancestors( Collection $categories, int $catId ): \Generator
    {
        $seen = [];

        while( !isset( $seen[$catId] ) && ( $category = $categories->get( $catId ) ) )
        {
            yield $catId => $category;

            $seen[$catId] = true;
            $catId = (int) $category->parent_id;
        }
    }
}
