<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import;

use Aimeos\Cms\Models\Element;
use Aimeos\Cms\DB as CmsDB;


/**
 * Saves the shared elements of the importers.
 */
class SharedElements
{
    /**
     * Fetches the existing shared elements with the given names at once.
     *
     * For each name and language, the same element is returned which save() would use: elements which
     * aren't trashed come first, then the one trashed last by the importer. Elements trashed by other
     * editors are never returned.
     *
     * @param array<int, string> $names Unique names of the shared elements
     * @param string $editor Editor name of the importer
     * @param string|null $lang Pagible language code or NULL for the elements of all languages
     * @return array<string, array<string, Element>> Found elements by name and language code
     */
    public static function fetch( array $names, string $editor, ?string $lang = null ): array
    {
        $result = [];

        foreach( array_chunk( array_values( array_unique( $names ) ), CmsDB::IN_SIZE ) as $chunk )
        {
            $elements = self::query( $editor )->whereIn( 'name', $chunk )
                ->when( $lang !== null, fn( $q ) => $q->where( 'lang', $lang ) )->get();

            // the first element per name and language is the one save() would find
            foreach( $elements as $element ) {
                $result[(string) $element->name][(string) $element->lang] ??= $element;
            }
        }

        return $result;
    }


    /**
     * Creates the shared element or publishes a new version of the one imported before if it changed.
     *
     * Elements changed or trashed by other editors since are kept as they are.
     *
     * @param string $name Unique name of the shared element in the language
     * @param string $lang Pagible language code
     * @param array<string, mixed> $element Content element
     * @param array<int, string> $fileIds IDs of the files which may be used by the element
     * @param string $editor Editor name of the importer
     * @param Element|false|null $shared Existing element returned by fetch(), FALSE if fetch() found none or NULL to look it up
     * @return string ID of the shared element
     */
    public static function save( string $name, string $lang, array $element, array $fileIds, string $editor, Element|false|null $shared = null ): string
    {
        $type = (string) ( $element['type'] ?? '' );
        $data = (array) ( $element['data'] ?? [] );

        // trashed elements of previous imports are restored, elements trashed by other editors aren't used, see query()
        $shared = $shared === null ? self::query( $editor )->where( 'lang', $lang )->where( 'name', $name )->first() : ( $shared ?: null );

        if( $shared?->trashed() ) {
            $shared->restore();
        }

        if( $shared && ( $shared->editor !== $editor
            || $shared->type === $type && Pages::normalize( $shared->data ) === Pages::normalize( $data ) )
        ) {
            return (string) $shared->id;
        }

        $shared ??= Element::forceCreate( ['lang' => $lang, 'type' => $type, 'name' => $name, 'data' => $data, 'editor' => $editor] );

        $version = $shared->versions()->forceCreate( [
            'lang' => $lang,
            'data' => ['lang' => $lang, 'type' => $type, 'name' => $name, 'data' => $data],
            'editor' => $editor,
        ] );

        // only the files referenced by the element are attached
        $json = (string) json_encode( $data );
        $ids = array_values( array_unique( array_filter( $fileIds, fn( $id ) => str_contains( $json, '"' . $id . '"' ) ) ) );

        if( $ids ) {
            $version->files()->attach( $ids );
        }

        // publishing saves the latest version ID together with the published values
        $shared->forceFill( ['latest_id' => $version->id] );
        $shared->publish( $version );

        return (string) $shared->id;
    }


    /**
     * Returns the query for the shared elements which can be used by the importer in the order they are used.
     *
     * Trashed elements of previous imports are restored but elements trashed by other editors stay deleted
     * and a new element is created instead, like for the trashed files of previous imports. Trashing sets
     * the editor to the one who trashed the element, so its editor is only the importer if it trashed it.
     * Elements which aren't trashed come first, otherwise the one trashed last is restored.
     *
     * @param string $editor Editor name of the importer
     * @return \Illuminate\Database\Eloquent\Builder<Element>
     */
    protected static function query( string $editor ): \Illuminate\Database\Eloquent\Builder
    {
        return Element::withTrashed()
            ->where( fn( $q ) => $q->whereNull( 'deleted_at' )->orWhere( 'editor', $editor ) )
            ->orderByRaw( 'CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END' )
            ->orderByDesc( 'deleted_at' )->orderBy( 'id' );
    }
}
