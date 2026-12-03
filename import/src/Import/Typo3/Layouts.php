<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Illuminate\Support\Collection;


/**
 * Orders the TYPO3 content elements by the columns of the backend layouts of the pages.
 */
class Layouts
{
    /** @var array<string, list<int>> Ordered columns by backend layout */
    protected array $columns = [];


    /**
     * Initializes the object.
     *
     * @param Collection<int, mixed> $pages TYPO3 pages keyed by UID
     * @param Collection<int|string, mixed> $layouts Database backend layouts keyed by UID
     * @param (\Closure(object, int): void)|null $unused Called for the content records in columns which aren't part of the backend layout with the record and its column
     */
    public function __construct( protected Collection $pages, protected Collection $layouts, protected ?\Closure $unused = null )
    {
    }


    /**
     * Orders records like the TYPO3 frontend: backend-layout row/column order,
     * followed by the record sorting value inside each content column.
     *
     * @param Collection<int, mixed> $records
     * @return Collection<int, mixed>
     */
    public function sort( Collection $records, object $t3Page ): Collection
    {
        // without (known) backend layout, the main column is rendered first like by the default layout, then the others
        if( ( $columns = $this->columns( $t3Page ) ) === [] )
        {
            return $records->sortBy( fn( $record ) => [
                (int) ( $record->colPos ?? 0 ) !== 0 ? 1 : 0, (int) ( $record->colPos ?? 0 ), (int) ( $record->sorting ?? 0 ), (int) ( $record->uid ?? 0 )
            ] )->values();
        }

        $positions = array_flip( $columns );
        $fallback = count( $positions );

        // content in columns which aren't part of the backend layout isn't shown by TYPO3, content inside containers has the columns of the container
        $records = $records->filter( function( $record ) use ( $positions ) {
            $colPos = (int) ( $record->colPos ?? 0 );

            if( isset( $positions[$colPos] ) || $colPos === -1 || !empty( $record->tx_container_parent ) || !empty( $record->tx_gridelements_container ) ) {
                return true;
            }

            if( $this->unused ) {
                ( $this->unused )( $record, $colPos );
            }

            return false;
        } );

        return $records->sort( function( $left, $right ) use ( $positions, $fallback ): int {
            $leftPosition = $positions[(int) ( $left->colPos ?? 0 )] ?? $fallback;
            $rightPosition = $positions[(int) ( $right->colPos ?? 0 )] ?? $fallback;

            return [$leftPosition, (int) ( $left->sorting ?? 0 ), (int) ( $left->uid ?? 0 )]
                <=> [$rightPosition, (int) ( $right->sorting ?? 0 ), (int) ( $right->uid ?? 0 )];
        } )->values();
    }


    /**
     * Returns the ordered TYPO3 content columns for the page's backend layout.
     *
     * @return list<int>
     */
    protected function columns( object $t3Page ): array
    {
        $layout = $this->layout( $t3Page );
        return $this->columns[$layout] ??= $this->resolve( $layout );
    }


    /**
     * Returns the backend layout of the page, inherited from its parent pages if not set.
     */
    protected function layout( object $t3Page ): string
    {
        $layout = trim( (string) ( $t3Page->backend_layout ?? '' ) );

        if( $layout === '' )
        {
            $page = $t3Page;
            $seen = [];

            while( (int) ( $page->pid ?? 0 ) > 0 )
            {
                $uid = (int) ( $page->uid ?? 0 );

                if( isset( $seen[$uid] ) || !( $page = $this->pages->get( (int) $page->pid ) ) ) {
                    break;
                }

                $seen[$uid] = true;

                if( ( $layout = trim( (string) ( $page->backend_layout_next_level ?? '' ) ) ) !== '' ) {
                    break;
                }
            }
        }

        return $layout;
    }


    /**
     * Resolves the ordered TYPO3 content columns for the database backend layout.
     *
     * Backend layouts defined in PageTSconfig ("pagets__" prefix) aren't read and return no columns like unknown ones.
     *
     * @param string $layout Backend layout like "123" or "db__123"
     * @return list<int>
     */
    protected function resolve( string $layout ): array
    {
        $config = match( true ) {
            // database layouts are stored by their UID, "db__" is the prefix used by older extensions
            ctype_digit( $layout ) => (string) data_get( $this->layouts->get( (int) $layout ), 'config', '' ),
            str_starts_with( $layout, 'db__' ) => (string) data_get( $this->layouts->get( (int) substr( $layout, strlen( 'db__' ) ) ), 'config', '' ),
            default => '',
        };

        return array_values( array_unique( $this->colPos( $this->tree( $config ) ) ) );
    }


    /**
     * Returns the colPos values of the parsed backend layout in the order of its rows and columns.
     *
     * @param array<string, mixed> $tree Parsed TypoScript like returned by tree()
     * @return list<int>
     */
    protected function colPos( array $tree ): array
    {
        $list = [];

        foreach( $tree as $key => $value )
        {
            if( is_array( $value ) ) {
                array_push( $list, ...$this->colPos( $value ) );
            } elseif( strcasecmp( (string) $key, 'colPos' ) === 0 && preg_match( '/^\s*(-?\d+)/', (string) $value, $match ) ) {
                // the leading integer is used like by TYPO3's integer cast, e.g. for "1 # main column"
                $list[] = (int) $match[1];
            }
        }

        return $list;
    }


    /**
     * Parses the TypoScript of a backend layout into a nested array like TYPO3 ("rows." => ["1." => [...]]).
     *
     * Later assignments of the same key override the earlier ones but keep their position like in TYPO3.
     * Removals (">") are applied, copies ("<") aren't supported.
     * Comment lines, multi-line comments ("/* ... *\/" starting at the beginning of a line) and multi-line values
     * ("key (" up to ")") are skipped. Braces in the same line like "config { colPos = 1 }" are accepted too.
     *
     * @return array<string, mixed>
     */
    protected function tree( string $config ): array
    {
        $tree = $stack = [];
        $comment = $value = false;

        foreach( preg_split( '/\R/', $config ) ?: [] as $line )
        {
            $rest = trim( $line );

            if( $value || ( !$comment && preg_match( '/^[^\s=<>{}()\/#]+\s*\($/', $rest ) ) )
            {
                $value = !$value || !str_starts_with( $rest, ')' );
                continue;
            }

            // comments are handled line by line like in TYPO3, so "// a /*" doesn't start a multi-line comment
            if( $comment || str_starts_with( $rest, '/*' ) )
            {
                $comment = !str_contains( $comment ? $rest : substr( $rest, 2 ), '*/' );
                continue;
            }

            if( str_starts_with( $rest, '#' ) || str_starts_with( $rest, '//' ) ) {
                continue;
            }

            if( preg_match( '/^\[.*\]$/', $rest ) )
            {
                $stack = [];
                continue;
            }

            while( ( $rest = ltrim( $rest ) ) !== '' )
            {
                if( $rest[0] === '}' )
                {
                    array_pop( $stack );
                    $rest = substr( $rest, 1 );
                }
                elseif( preg_match( '/^([\w.\-]+)\s*\{/', $rest, $match ) )
                {
                    $stack[] = explode( '.', $match[1] );
                    $rest = substr( $rest, strlen( $match[0] ) );
                }
                elseif( preg_match( '/^([\w.\-]+)\s*>/', $rest, $match ) )
                {
                    $this->remove( $tree, [...array_merge( ...$stack ), ...explode( '.', $match[1] )] );
                    break;
                }
                // closing braces end the values, also without whitespace like in "colPos = 1}", but braces followed
                // by other characters are part of the value like in TYPO3, e.g. "name = a}b"
                elseif( preg_match( '/^([\w.\-]+)\s*=[ \t]*/', $rest, $match ) )
                {
                    $rest = substr( $rest, strlen( $match[0] ) );
                    $text = $this->value( $rest );

                    $this->assign( $tree, [...array_merge( ...$stack ), ...explode( '.', $match[1] )], $text );
                    $rest = substr( $rest, strlen( $text ) );
                }
                else
                {
                    break;
                }
            }
        }

        return $tree;
    }


    /**
     * Returns the value at the start of the rest of the line up to the closing brace which ends the block.
     *
     * Closing braces balanced by opening braces in the value are part of it, e.g. "Main {wide}" for "name = Main {wide}".
     *
     * @param string $rest Rest of the line after the equal sign
     * @return string Value without the whitespace before the closing brace
     */
    protected function value( string $rest ): string
    {
        preg_match_all( '/\s*\}(?=[\s}]|$)/', $rest, $matches, PREG_OFFSET_CAPTURE );

        foreach( $matches[0] as [, $offset] )
        {
            $value = substr( $rest, 0, $offset );

            if( substr_count( $value, '{' ) <= substr_count( $value, '}' ) ) {
                return $value;
            }
        }

        return $rest;
    }


    /**
     * Sets the value of the key path in the parsed TypoScript.
     *
     * @param array<string, mixed> $tree Parsed TypoScript
     * @param array<int, string> $keys Key path like ["rows", "1", "columns", "1", "colPos"]
     */
    protected function assign( array &$tree, array $keys, string $value ): void
    {
        $last = (string) array_pop( $keys );
        $node = &$tree;

        foreach( $keys as $key )
        {
            if( !is_array( $node[$key . '.'] ?? null ) ) {
                $node[$key . '.'] = [];
            }

            $node = &$node[$key . '.'];
        }

        $node[$last] = $value;
    }


    /**
     * Removes the key path and its sub-keys from the parsed TypoScript.
     *
     * @param array<string, mixed> $tree Parsed TypoScript
     * @param array<int, string> $keys Key path like ["rows", "2"]
     */
    protected function remove( array &$tree, array $keys ): void
    {
        $last = (string) array_pop( $keys );
        $node = &$tree;

        foreach( $keys as $key )
        {
            if( !is_array( $node[$key . '.'] ?? null ) ) {
                return;
            }

            $node = &$node[$key . '.'];
        }

        unset( $node[$last], $node[$last . '.'] );
    }
}
