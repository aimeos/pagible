<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Resource\Support;

use Aimeos\Cms\DB;
use Aimeos\Cms\Exceptions\ConflictException;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Validation;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;


/**
 * Collects and verifies the file and element references of new versions.
 *
 * @internal
 */
final class Refs
{
    /**
     * Checks that the user may use the files and elements added to a page version.
     *
     * Only needed for content submitted by users, not for content taken over from other versions.
     *
     * @param array<string, mixed> $aux Merged aux with "content" (list) and "meta"/"config" (keyed objects)
     * @param Authenticatable|null $user Authenticated user accepting the references
     * @param array<string, mixed> $old Aux data of the latest version, its references don't need the permissions again
     */
    public static function checkPage( array $aux, ?Authenticatable $user, array $old = [] ) : void
    {
        [$files, $elements] = self::collect( $aux );
        [$oldFiles, $oldElements] = self::collect( $old );

        Permission::check( 'file:view', $user, (bool) array_diff( $files, $oldFiles ) );
        Permission::check( 'element:view', $user, (bool) array_diff( $elements, $oldElements ) );
    }


    /**
     * Checks that the user may use the files added to an element version.
     *
     * @param array<string, mixed> $data Element version data (fields stored under "data")
     * @param Authenticatable|null $user Authenticated user accepting the references
     * @param array<string, mixed> $old Data of the latest version, its references don't need the permission again
     */
    public static function checkElement( array $data, ?Authenticatable $user, array $old = [] ) : void
    {
        $files = Validation::files( $data['data'] ?? [] );

        Permission::check( 'file:view', $user, (bool) array_diff( $files, Validation::files( $old['data'] ?? [] ) ) );
    }


    /**
     * Returns the available file IDs referenced by an element's field data.
     *
     * @param array<string, mixed> $data Element version data (fields stored under "data")
     * @return array<string> File IDs confirmed to exist
     * @throws ConflictException If any referenced file is no longer available
     */
    public static function element( array $data ) : array
    {
        $files = Validation::files( $data['data'] ?? [] );
        File::checkBulk( count( $files ) );

        return self::available( File::class, $files );
    }


    /**
     * Collects the file IDs and element refids referenced by a page version's aux data.
     *
     * @param array<string, mixed> $aux Merged aux with "content" (list) and "meta"/"config" (keyed objects)
     * @return array{files: array<string>, elements: array<string>}
     * @throws ConflictException If any referenced file or element is no longer available
     */
    public static function page( array $aux ) : array
    {
        [$files, $elements] = self::collect( $aux );

        PageView::checkBulk( count( $files ) + count( $elements ) );

        return [
            'files' => self::available( File::class, $files ),
            'elements' => self::available( Element::class, $elements ),
        ];
    }


    /**
     * Returns the unique file IDs and element refids used in the aux data of a page version.
     *
     * @param array<string, mixed> $aux Aux data with "content" (list) and "meta"/"config" (keyed objects)
     * @return array{0: array<string>, 1: array<string>} File IDs and element refids
     */
    private static function collect( array $aux ) : array
    {
        $content = (array) ( $aux['content'] ?? [] );
        // other elements can contain a "refid" too
        $refs = array_filter( $content, fn( $block ) => ( ( (array) $block )['type'] ?? null ) === 'reference' );
        // imported elements can have files which are only part of their "files" list, the lists of references aren't validated
        $lists = array_map( fn( $list ) => (array) $list, array_column( array_diff_key( $content, $refs ), 'files' ) );
        $files = Validation::files( [array_column( $content, 'data' ), $aux['meta'] ?? [], $aux['config'] ?? []] );

        return [
            array_values( array_unique( array_merge( $files, ...$lists ) ) ),
            array_values( array_unique( array_column( $refs, 'refid' ) ) ),
        ];
    }


    /**
     * Returns the given IDs confirmed to exist, throwing if any is no longer available.
     *
     * @param class-string<File>|class-string<Element> $model Model class to check the IDs against
     * @param array<string> $ids Unique referenced IDs to verify
     * @return array<string> IDs, all confirmed to exist
     * @throws ConflictException If any referenced ID is no longer available
     */
    private static function available( string $model, array $ids ) : array
    {
        $existing = [];

        // SQL Server rejects values which aren't UUIDs, they are reported as not available
        foreach( array_chunk( array_filter( $ids, fn( $id ) => Str::isUuid( $id ) ), DB::IN_SIZE ) as $chunk ) {
            $existing += $model::whereIn( 'id', $chunk )->pluck( 'id', 'id' )->all();
        }

        if( $missing = array_filter( $ids, fn( $id ) => !isset( $existing[$id] ) ) ) {
            throw new ConflictException( __( ':type not available: :ids', ['type' => class_basename( $model ), 'ids' => implode( ', ', $missing )] ) );
        }

        return $ids;
    }
}
