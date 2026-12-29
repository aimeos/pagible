<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Models\Base;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Illuminate\Contracts\Auth\Authenticatable;


class Merge
{
    /** Maximum number of lines of texts which are merged */
    private const MAX_LINES = 1000;


    /**
     * Three-way merge + diff for content block arrays, matched by block `id` (or `refid` for references).
     *
     * Returns [$result, $diff] where $diff is a flat map keyed by block id/refid, or null if no differences.
     *
     * @param array<int, array<string, mixed>> $base
     * @param array<int, array<string, mixed>> $current
     * @param array<int, array<string, mixed>> $incoming
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array<string, mixed>>|null}
     */
    public static function content( array $base, array $current, array $incoming ) : array
    {
        // stored versions can contain invalid blocks
        $lists = array_map( fn( $list ) => array_filter( (array) self::normalize( $list ), 'is_array' ), [$base, $current, $incoming] );
        $equal = [];

        foreach( $lists as $list ) {
            $equal += array_filter( array_count_values( array_filter( array_map( self::blockKey( ... ), $list ) ) ), fn( $num ) => $num > 1 );
        }

        [$baseMap, $currentMap, $incomingMap] = array_map( fn( $list ) => self::indexBlocks( $list, $equal ), $lists );
        $result = [];
        $diff = [];
        $keys = self::order( $baseMap, $currentMap, $incomingMap );

        foreach( $keys as $key )
        {
            $b = $baseMap[$key] ?? null;
            $c = $currentMap[$key] ?? null;
            $i = $incomingMap[$key] ?? null;

            if( self::eq( $c, $i ) || self::eq( $b, $c ) )
            {
                // unchanged blocks removed by this editor stay removed
                if( $i !== null ) {
                    $result[] = $i;
                }
            }
            elseif( $i === null || self::eq( $b, $i ) )
            {
                // only added, edited or removed by the other editor
                if( $c !== null ) {
                    $result[] = $c;
                }

                $diff[$key] = ['previous' => $b, 'current' => $c];
            }
            elseif( $c !== null )
            {
                $merged = self::try( $b ?? [], $c, $i ) ?? self::fields( $b, $c, $i );
                $diff[$key] = ['previous' => $b, 'current' => $i, 'overwritten' => $c, 'merged' => $merged];
                $result[] = $merged ?? $i;
            }
            else
            {
                $result[] = $i;
            }
        }

        // blocks only moved by the other editor must be reported too, otherwise the next save restores the old order
        $sent = array_keys( $incomingMap );

        foreach( array_diff_assoc( array_values( array_intersect( $keys, $sent ) ), $sent ) as $key )
        {
            if( isset( $currentMap[$key] ) ) {
                $diff[$key] ??= ['previous' => $baseMap[$key] ?? null, 'current' => $currentMap[$key]];
            }
        }

        return [$result, $diff ?: null];
    }


    /**
     * Three-way merges model data and auxiliary data against the version edited by the caller.
     *
     * @param Base $model Page, element or file with its current latest version loaded
     * @param array<string, mixed> $data Incoming data
     * @param array<string, mixed> $aux Incoming auxiliary data
     * @param string|null $latestId Version ID the caller originally edited
     * @return array{
     *     0: array<string, mixed>,
     *     1: array<string, mixed>,
     *     2: array{
     *         data?: array<string, array<string, mixed>>,
     *         aux?: array<string, array<string, mixed>>
     *     }
     * }
     */
    public static function model( Base $model, array $data, array $aux, ?string $latestId ) : array
    {
        $latestData = (array) $model->latest?->data;
        $latestAux = (array) $model->latest?->aux;

        if( !$base = self::base( $model, $latestId ) ) {
            return [array_replace( $latestData, $data ), array_replace( $latestAux, $aux ), []];
        }

        $baseData = (array) $base->data;
        $baseAux = (array) $base->aux;
        [$data, $dd] = self::structured( $baseData, $latestData, array_replace( $baseData, $data ) );
        [$aux, $ad] = self::structured( $baseAux, $latestAux, array_replace( $baseAux, $aux ) );

        return [$data, $aux, array_filter( ['data' => $dd, 'aux' => $ad] )];
    }


    /**
     * Three-way merges page data and auxiliary content when the editor started from an older version.
     *
     * @param array<string, mixed> $data Incoming page data
     * @param array<string, mixed> $aux Incoming meta, config and content
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    public static function page( PageView $page, array $data, array $aux, ?string $latestId, ?Authenticatable $user = null ) : array
    {
        $latestData = (array) $page->latest?->data;
        $latestAux = (array) $page->latest?->aux;

        if( !$base = self::base( $page, $latestId ) ) {
            return [array_replace( $latestData, $data ), array_replace( $latestAux, $aux ), []];
        }

        $baseData = (array) $base->data;
        [$data, $dd] = self::structured( $baseData, $latestData, array_replace( $baseData, $data ) );

        $merged = array_replace( $latestAux, $aux );
        [$merged['meta'], $md] = self::structured( (array) ( $base->aux->meta ?? [] ), (array) ( $latestAux['meta'] ?? [] ), (array) ( $merged['meta'] ?? [] ) );
        [$merged['content'], $xd] = self::content( (array) ( $base->aux->content ?? [] ), (array) ( $latestAux['content'] ?? [] ), (array) ( $merged['content'] ?? [] ) );

        // type and data of an element can be from different editors
        if( $xd ) {
            $merged['content'] = Validation::blocks( $merged['content'] );
        }

        $cd = null;
        if( Permission::allowed( 'page:config', $user ) ) {
            [$merged['config'], $cd] = self::structured( (array) ( $base->aux->config ?? [] ), (array) ( $latestAux['config'] ?? [] ), (array) ( $merged['config'] ?? [] ) );
        } else {
            $merged['config'] = (array) ( $latestAux['config'] ?? [] );
        }

        return [$data, $merged, array_filter( ['data' => $dd, 'meta' => $md, 'config' => $cd, 'content' => $xd] )];
    }


    /**
     * Three-way merge + diff for key-value structures (scalar page data, meta, config, element data, file data).
     *
     * Returns [$result, $diff] where $diff is a flat map or null if no differences.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $current
     * @param array<string, mixed> $incoming
     * @return array{0: array<string, mixed>, 1: array<string, array<string, mixed>>|null}
     */
    public static function structured( array $base, array $current, array $incoming ) : array
    {
        $base = (array) self::normalize( $base );
        $current = (array) self::normalize( $current );
        $incoming = (array) self::normalize( $incoming );

        if( $base === $current || $current === $incoming ) {
            return [$incoming, null];
        }

        $diff = [];
        $result = [];
        $allKeys = array_keys( $base + $current + $incoming );

        foreach( $allKeys as $k )
        {
            $inCurrent = array_key_exists( $k, $current );
            $inIncoming = array_key_exists( $k, $incoming );

            $b = $base[$k] ?? null;
            $c = $current[$k] ?? null;
            $i = $incoming[$k] ?? null;

            // removed by this editor and not edited by the other one
            if( !$inIncoming && ( !$inCurrent || array_key_exists( $k, $base ) && self::eq( $b, $c ) ) ) {
                continue;
            }

            if( self::eq( $b, $c ) || self::eq( $c, $i ) )
            {
                $result[$k] = $i;
            }
            elseif( !$inIncoming || self::eq( $b, $i ) )
            {
                // only added, edited or removed by the other editor
                $diff[$k] = ['previous' => $b, 'current' => $c];

                if( $inCurrent ) {
                    $result[$k] = $c;
                }
            }
            else
            {
                // Both changed differently from base — last-write-wins (incoming)
                $merged = self::value( $b, $c, $i ) ?? self::fields( $b, $c, $i );
                $diff[$k] = ['previous' => $b, 'current' => $i, 'overwritten' => $c, 'merged' => $merged];
                $result[$k] = $merged ?? $i;
            }
        }

        return [$result, $diff ?: null];
    }


    /**
     * Returns the version the editor started from if it isn't the latest version any more.
     *
     * @param Base $model Model with its versions
     * @param string|null $latestId Version ID the caller originally edited
     * @return Version|null Base version for a three-way merge or NULL if not available
     */
    protected static function base( Base $model, ?string $latestId ) : ?Version
    {
        if( !$latestId || !$model->latest_id || $latestId === $model->latest_id ) {
            return null;
        }

        return $model->versions()->find( $latestId );
    }


    /**
     * Compares two normalized values recursively.
     *
     * The order of the fields and the type of numbers don't matter because databases may change them,
     * but texts must be identical as PHP would treat "10" and "10.0" as equal.
     *
     * @param mixed $a
     * @param mixed $b
     * @return bool
     */
    protected static function eq( mixed $a, mixed $b ) : bool
    {
        if( $a === $b ) {
            return true;
        }

        if( !is_array( $a ) || !is_array( $b ) ) {
            return ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) && $a == $b;
        }

        if( count( $a ) !== count( $b ) ) {
            return false;
        }

        foreach( $a as $key => $value )
        {
            if( !array_key_exists( $key, $b ) || !self::eq( $value, $b[$key] ) ) {
                return false;
            }
        }

        return true;
    }


    /**
     * Attempts a three-way merge of texts by their lines using LCS alignment.
     *
     * Changes of both sides are only merged if there's at least one unchanged line between them,
     * so changes within the same line or paragraph are conflicts like in version control systems.
     *
     * @param string $base
     * @param string $current
     * @param string $incoming
     * @return string|null Merged text or NULL on conflict
     */
    protected static function tryString( string $base, string $current, string $incoming ) : ?string
    {
        $result = explode( "\n", $base );
        $cl = explode( "\n", $current );
        $il = explode( "\n", $incoming );

        // time and memory for comparing the lines grow quadratically
        if( max( count( $result ), count( $cl ), count( $il ) ) > self::MAX_LINES ) {
            return null;
        }

        $cc = self::lineChanges( $result, $cl );
        $ic = self::lineChanges( $result, $il );

        foreach( $cc as [$cs, $ce, $_] ) {
            foreach( $ic as [$is, $ie, $_2] ) {
                if( $cs <= $ie && $is <= $ce ) {
                    return null;
                }
            }
        }

        // from the end so the positions of the remaining changes stay the same
        $all = array_merge( $cc, $ic );
        usort( $all, fn( $a, $b ) => $b[0] - $a[0] );

        foreach( $all as [$start, $end, $lines] ) {
            array_splice( $result, $start, $end - $start, $lines );
        }

        return implode( "\n", $result );
    }


    /**
     * Computes change regions between base and modified lines using LCS.
     *
     * @param array<int, string> $base
     * @param array<int, string> $mod
     * @return array<int, array{0: int, 1: int, 2: array<int, string>}> [baseStart, baseEnd, replacementLines]
     */
    protected static function lineChanges( array $base, array $mod ) : array
    {
        $matches = self::lineLcs( $base, $mod );
        $changes = [];
        $bi = 0;
        $mi = 0;

        foreach( $matches as [$bIdx, $mIdx] )
        {
            if( $bi < $bIdx || $mi < $mIdx ) {
                $changes[] = [$bi, $bIdx, array_slice( $mod, $mi, $mIdx - $mi )];
            }

            $bi = $bIdx + 1;
            $mi = $mIdx + 1;
        }

        if( $bi < count( $base ) || $mi < count( $mod ) ) {
            $changes[] = [$bi, count( $base ), array_slice( $mod, $mi )];
        }

        return $changes;
    }


    /**
     * Computes the Longest Common Subsequence positions between two lists of lines.
     *
     * @param array<int, string> $a
     * @param array<int, string> $b
     * @return array<int, array{0: int, 1: int}> Pairs of [posInA, posInB]
     */
    protected static function lineLcs( array $a, array $b ) : array
    {
        $m = count( $a );
        $n = count( $b );

        // Direction matrix: 0=diagonal(match), 1=up, 2=left — uses O(m×n) bytes instead of O(m×n) ints for full DP
        // Two rolling rows for DP values — uses O(n) instead of O(m×n)
        $dir = [];
        $prev = array_fill( 0, $n + 1, 0 );

        for( $i = 1; $i <= $m; $i++ )
        {
            $curr = [0];

            for( $j = 1; $j <= $n; $j++ )
            {
                if( $a[$i - 1] === $b[$j - 1] ) {
                    $curr[$j] = $prev[$j - 1] + 1;
                    $dir[$i][$j] = 0;
                } elseif( $prev[$j] >= $curr[$j - 1] ) {
                    $curr[$j] = $prev[$j];
                    $dir[$i][$j] = 1;
                } else {
                    $curr[$j] = $curr[$j - 1];
                    $dir[$i][$j] = 2;
                }
            }

            $prev = $curr;
        }

        $result = [];
        $i = $m;
        $j = $n;

        while( $i > 0 && $j > 0 )
        {
            if( $dir[$i][$j] === 0 ) {
                $result[] = [$i - 1, $j - 1];
                $i--;
                $j--;
            } elseif( $dir[$i][$j] === 1 ) {
                $i--;
            } else {
                $j--;
            }
        }

        return array_reverse( $result );
    }


    /**
     * Returns the key for a content block (id or refid).
     *
     * @param array<string, mixed> $block
     * @return string|null
     */
    protected static function blockKey( array $block ) : ?string
    {
        return $block['id'] ?? $block['refid'] ?? null;
    }


    /**
     * Recursively converts stdClass objects to associative arrays so values decoded as
     * objects (stored versions) and as arrays (incoming request payloads) compare as equal
     * instead of an untouched block being misread as a conflicting edit.
     *
     * @param mixed $value
     * @return mixed
     */
    protected static function normalize( mixed $value ) : mixed
    {
        if( $value instanceof \stdClass ) {
            $value = (array) $value;
        }

        return is_array( $value ) ? array_map( [self::class, 'normalize'], $value ) : $value;
    }


    /**
     * Indexes an array of normalized content blocks by their key (id or refid).
     *
     * Blocks without key or with a key used several times are identified by their content too.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @param array<array-key, int> $equal Keys used several times
     * @return array<string, array<string, mixed>>
     */
    protected static function indexBlocks( array $blocks, array $equal ) : array
    {
        $map = [];

        foreach( $blocks as $block )
        {
            $key = (string) self::blockKey( $block );

            if( !$key || isset( $equal[$key] ) ) {
                $key .= '#' . md5( serialize( self::sorted( $block ) ) );
            }

            while( isset( $map[$key] ) ) {
                $key .= '#';
            }

            $map[$key] = $block;
        }

        return $map;
    }


    /**
     * Tests if both lists have the same number of entries and none of the unchanged ones is at another position.
     *
     * @param array<string, mixed> $base Entries of the base list by their keys
     * @param array<string, mixed> $list Entries of the changed list by their keys
     * @return bool TRUE if entries were only edited
     */
    private static function aligned( array $base, array $list ) : bool
    {
        $pos = array_flip( array_keys( $base ) );
        $same = array_intersect_key( array_flip( array_keys( $list ) ), $pos );

        return count( $base ) === count( $list ) && $same === array_intersect_key( $pos, $same );
    }


    /**
     * Tests if entries without ID may have been edited, i.e. some are missing while there are new ones.
     *
     * @param array<string, mixed> $base Entries of the base list by their keys
     * @param array<string, mixed> $list Entries of the changed list by their keys
     * @return bool TRUE if entries may have been edited
     */
    private static function edited( array $base, array $list ) : bool
    {
        return array_diff_key( $list, $base ) && preg_grep( '/^md5:/', array_keys( array_diff_key( $base, $list ) ) );
    }


    /**
     * Merges lists by their entries, so entries added by both sides are kept and
     * entries removed by one side are gone unless the other side edited them.
     *
     * @param array<int, mixed> $base List both sides started from
     * @param array<int, mixed> $current List saved by the other editor
     * @param array<int, mixed> $incoming List sent by this editor
     * @return array<array-key, mixed>|null Merged list or NULL on conflict
     */
    private static function entries( array $base, array $current, array $incoming ) : ?array
    {
        [$b, $c, $i] = array_map( self::indexEntries( ... ), [$base, $current, $incoming] );

        // entries with the same ID can't be told apart, equal ones without ID only if none was added or removed
        $equal = preg_grep( '/#(?!1$)\d+$/', array_keys( $b + $c + $i ) ) ?: [];

        if( preg_grep( '/^id:/', $equal ) || array_diff( $equal, array_keys( array_intersect_key( $b, $c, $i ) ) ) ) {
            return null;
        }

        // entries without ID can't be found any more if they are edited, so only edits of different entries are merged
        // if there are no other changes and both sides didn't add the same entry
        if( self::edited( $b, $c ) || self::edited( $b, $i ) )
        {
            if( !self::aligned( $b, $c ) || !self::aligned( $b, $i ) || array_diff_key( array_intersect_key( $c, $i ), $b ) ) {
                return null;
            }

            foreach( $base as $pos => $entry )
            {
                if( self::eq( $entry, $incoming[$pos] ) ) {
                    $incoming[$pos] = $current[$pos];
                } elseif( !self::eq( $entry, $current[$pos] ) ) {
                    return null;
                }
            }

            return $incoming;
        }

        $result = [];

        foreach( self::order( $b, $c, $i ) as $key )
        {
            $entry = $i[$key] ?? $c[$key] ?? null;

            if( !array_key_exists( $key, $c ) || !array_key_exists( $key, $i ) )
            {
                // unchanged entries removed by one side stay removed
                if( !self::eq( $entry, $b[$key] ?? null ) ) {
                    $result[] = $entry;
                }

                continue;
            }

            if( !self::eq( $c[$key], $entry ) )
            {
                // only entries with ID can differ
                $entry = self::value( $b[$key] ?? [], $c[$key], $entry );

                if( $entry === null ) {
                    return null;
                }
            }

            $result[] = $entry;
        }

        return $result;
    }


    /**
     * Merges content, meta and config entries if both sides changed the same fields.
     *
     * Fields which can't be merged get the value sent by this editor, the changes of the other fields are kept.
     *
     * @param mixed $base Entry both sides started from
     * @param mixed $current Entry saved by the other editor
     * @param mixed $incoming Entry sent by this editor
     * @return array<string, mixed>|null Merged entry or NULL if nothing of the other editor can be kept
     */
    private static function fields( mixed $base, mixed $current, mixed $incoming ) : ?array
    {
        foreach( [$incoming, $current, $base] as $entry )
        {
            // the fields of entries with different types don't belong together
            if( !is_array( $entry ) || !isset( $entry['type'] ) || !is_array( $entry['data'] ?? null ) || $entry['type'] !== $incoming['type'] ) {
                return null;
            }
        }

        [$data] = self::structured( $base['data'], $current['data'], $incoming['data'] );

        // files of replaced values must not stay in the lists, the ones of the merged data are added again
        $prepare = fn( array $entry ) => [
            'data' => $data,
            'files' => array_diff( (array) ( $entry['files'] ?? [] ), Validation::files( $entry['data'] ) )
        ] + $entry;

        $merged = self::try( $base, $prepare( $current ), $prepare( $incoming ) );

        return self::eq( $merged, $incoming ) ? null : $merged;
    }


    /**
     * Indexes the entries of a list by their ID or by their content if they have none.
     *
     * @param array<int, mixed> $list List entries
     * @return array<string, mixed> Entries by unique keys, equal ones are numbered
     */
    private static function indexEntries( array $list ) : array
    {
        $map = $num = [];

        foreach( $list as $entry )
        {
            $id = is_array( $entry ) ? $entry['id'] ?? null : null;
            $key = is_string( $id ) || is_int( $id ) ? 'id:' . $id : 'md5:' . md5( serialize( self::sorted( $entry ) ) );

            $num[$key] = ( $num[$key] ?? 0 ) + 1;
            $map[$key . '#' . $num[$key]] = $entry;
        }

        return $map;
    }


    /**
     * Tests if the entries contained in both lists are in a different order.
     *
     * @param array<array-key, mixed> $base Entries of the base list by their keys
     * @param array<array-key, mixed> $list Entries of the changed list by their keys
     * @return bool TRUE if entries were moved
     */
    private static function moved( array $base, array $list ) : bool
    {
        return array_keys( array_intersect_key( $base, $list ) ) !== array_keys( array_intersect_key( $list, $base ) );
    }


    /**
     * Returns the keys of the entries from both lists in their merged order.
     *
     * The order of this editor wins if both sides moved entries and the entries only
     * contained in the other list follow the same entry as before.
     *
     * @param array<array-key, mixed> $base Entries of the base list by their keys
     * @param array<array-key, mixed> $current Entries saved by the other editor by their keys
     * @param array<array-key, mixed> $incoming Entries sent by this editor by their keys
     * @return array<int, array-key> Ordered keys
     */
    private static function order( array $base, array $current, array $incoming ) : array
    {
        $theirs = self::moved( $base, $current ) && !self::moved( $base, $incoming );
        [$first, $second] = $theirs ? [$current, $incoming] : [$incoming, $current];

        $after = [];
        $prev = '';

        foreach( array_keys( $second ) as $key )
        {
            if( array_key_exists( $key, $first ) ) {
                $prev = $key;
            } else {
                $after[$prev][] = $key;
            }
        }

        $result = $after[''] ?? [];

        foreach( array_keys( $first ) as $key ) {
            array_push( $result, $key, ...$after[$key] ?? [] );
        }

        return $result;
    }


    /**
     * Sorts the fields recursively and unifies numbers, as databases may return them in another order or type.
     *
     * @param mixed $value Value to sort
     * @return mixed Value which is identical for equal values
     */
    private static function sorted( mixed $value ) : mixed
    {
        if( !is_array( $value ) ) {
            return is_int( $value ) ? (float) $value : $value;
        }

        ksort( $value );
        return array_map( self::sorted( ... ), $value );
    }


    /**
     * Attempts a structural three-way merge for arrays with non-overlapping changes.
     *
     * Returns the merged array if all changed keys are non-conflicting, or null if any key
     * was changed by both sides to different values.
     *
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $current
     * @param array<array-key, mixed> $incoming
     * @return array<array-key, mixed>|null
     */
    private static function try( array $base, array $current, array $incoming ) : ?array
    {
        $result = $incoming;
        $keys = $base + $current;

        // the "files" list of content, meta and config entries is derived from their data
        $derived = isset( $incoming['type'], $incoming['data'] )
            && $incoming['type'] !== 'reference'
            && isset( ( $incoming + $keys )['files'] );

        if( $derived ) {
            unset( $keys['files'] );
        }

        foreach( array_keys( $keys ) as $k )
        {
            $bv = $base[$k] ?? null;
            $cv = $current[$k] ?? null;
            $iv = $incoming[$k] ?? null;

            // keep incoming if current is unchanged or equal to incoming
            if( self::eq( $cv, $bv ) || self::eq( $cv, $iv ) ) {
                continue;
            }

            if( !self::eq( $iv, $bv ) )
            {
                $merged = self::value( $bv, $cv, $iv );

                if( $merged === null ) {
                    return null;
                }

                $result[$k] = $merged;
            }
            elseif( array_key_exists( $k, $current ) )
            {
                $result[$k] = $cv;
            }
            else
            {
                unset( $result[$k] ); // removed by the other editor
            }
        }

        if( $derived ) {
            $files = array_map( fn( $v ) => (array) ( $v['files'] ?? [] ), [$base, $current, $incoming] );
            $used = Validation::files( array_map( fn( $v ) => $v['data'] ?? [], [$base, $current, $incoming] ) );

            // imported elements can have files which are only part of the list, they are kept if no side removed them
            $kept = [...array_intersect( $files[2], $files[1] ), ...array_diff( [...$files[2], ...$files[1]], $files[0] )];
            $kept = array_diff( $kept, $used );

            $result['files'] = array_values( array_unique( [...Validation::files( $result['data'] ?? [] ), ...$kept] ) );

            // validated blocks without files don't have a list
            if( !$result['files'] ) {
                unset( $result['files'] );
            }
        }

        return $result;
    }


    /**
     * Merges three diverged values structurally or by their lines.
     *
     * @param mixed $base Value both sides started from
     * @param mixed $current Value saved by the other editor
     * @param mixed $incoming Value sent by this editor
     * @return array<array-key, mixed>|string|null Merged value or NULL on conflict
     */
    private static function value( mixed $base, mixed $current, mixed $incoming ) : array|string|null
    {
        // lists of scalars like a focal point are single values which can't be merged, also the rows of tables
        // because values would be in the wrong column if one side moved the columns
        $single = fn( $entry ) => is_scalar( $entry ) || is_array( $entry ) && $entry && array_is_list( $entry );

        foreach( [$current, $incoming] as $value )
        {
            if( is_array( $value ) && $value && array_is_list( $value ) && array_filter( $value, $single ) === $value ) {
                return null;
            }
        }

        $lists = [$base ?? [], $current, $incoming];

        if( array_filter( $lists, fn( $list ) => is_array( $list ) && array_is_list( $list ) ) === $lists ) {
            return self::entries( ...$lists );
        }

        // objects added by both sides are merged like changed ones
        if( is_array( $base ?? [] ) && is_array( $current ) && is_array( $incoming ) ) {
            return self::try( $base ?? [], $current, $incoming );
        }

        if( is_string( $base ) && is_string( $current ) && is_string( $incoming ) ) {
            return self::tryString( $base, $current, $incoming );
        }

        return null;
    }
}
