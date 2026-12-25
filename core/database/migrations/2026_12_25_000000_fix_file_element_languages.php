<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fix the languages of elements and files and the texts of files, which are rejected when saved otherwise.
     */
    public function up(): void
    {
        $this->fix( 'cms_elements', ['lang'] );
        $this->fix( 'cms_files', ['lang', 'description', 'transcription'] );
        $this->fix( 'cms_versions', ['lang', 'data', 'aux'], [Element::class, File::class] );
    }


    /**
     * Returns the fixed values of the row.
     *
     * @param array<string, mixed> $row Column values of an element, file or version
     * @return array<string, string|null> Changed column values only
     */
    private function changes( array $row ): array
    {
        $result = [];

        if( ( $lang = $this->lang( $row['lang'] ) ) !== $row['lang'] ) {
            $result['lang'] = $lang;
        }

        foreach( ['description', 'transcription'] as $key )
        {
            if( isset( $row[$key] ) && ( $texts = $this->texts( json_decode( $row[$key] ) ) ) ) {
                $result[$key] = $this->encode( $texts );
            }
        }

        if( isset( $row['data'] ) && is_object( $data = json_decode( $row['data'] ) )
            && ( $lang = $this->lang( $data->lang ?? null ) ) !== ( $data->lang ?? null )
        ) {
            $data->lang = $lang;
            $result['data'] = $this->encode( $data );
        }

        if( isset( $row['aux'] ) && is_object( $aux = json_decode( $row['aux'] ) ) )
        {
            foreach( ['description', 'transcription'] as $key )
            {
                if( $texts = $this->texts( $aux->{$key} ?? null ) ) {
                    $aux->{$key} = $texts;
                    $result['aux'] = $this->encode( $aux );
                }
            }
        }

        return $result;
    }


    /**
     * Encode a value for a JSON database column.
     */
    private function encode( mixed $value ): string
    {
        return json_encode( $value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }


    /**
     * Update the rows of the table with invalid values.
     *
     * @param array<int, string> $columns Columns to fix
     * @param array<int, string> $types Versionable types to limit the rows to
     */
    private function fix( string $table, array $columns, array $types = [] ): void
    {
        $db = DB::connection( \Aimeos\Cms\DB::name() );

        $db->table( $table )
            ->select( ['id', ...$columns] )
            ->when( $types, fn( $query ) => $query->whereIn( 'versionable_type', $types ) )
            ->orderBy( 'id' )
            ->chunkById( 100, function( $rows ) use ( $db, $table ) {
                $updates = array_filter( $rows->keyBy( 'id' )->map( fn( $row ) => $this->changes( (array) $row ) )->all() );

                if( $updates )
                {
                    $db->transaction( function() use ( $db, $table, $updates ) {
                        foreach( $updates as $id => $values ) {
                            $db->table( $table )->where( 'id', $id )->update( $values );
                        }
                    } );
                }
            }, 'id' );
    }


    /**
     * Returns the valid language code, e.g. "en-US" for "en_US".
     *
     * @return string|null Language code, empty string for the default language or NULL if it can't be fixed
     */
    private function lang( mixed $lang ): ?string
    {
        if( $lang === null || $lang === '' ) {
            return $lang;
        }

        $parts = explode( '-', str_replace( '_', '-', trim( is_scalar( $lang ) ? (string) $lang : '' ) ), 2 );
        $parts[0] = strtolower( $parts[0] );
        $code = implode( '-', $parts );

        return strlen( $code ) <= 10 && preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/D', $code ) ? $code : null;
    }


    /**
     * Returns the texts with valid language codes only.
     *
     * Texts whose language can't be fixed are removed, they have never been shown.
     *
     * @return \stdClass|null Fixed texts by language code or NULL if nothing has to be changed
     */
    private function texts( mixed $texts ): ?\stdClass
    {
        $changed = false;
        $result = new \stdClass();
        $renamed = [];

        foreach( (array) $texts as $lang => $text )
        {
            $code = $this->lang( (string) $lang );
            $value = is_int( $text ) || is_float( $text ) ? (string) $text : $text;

            if( !$code || $value !== null && !is_string( $value ) ) {
                $changed = true;
            } elseif( $code !== (string) $lang ) {
                $renamed[$code] = $value;
            } else {
                $changed = $changed || $value !== $text;
                $result->{$code} = $value;
            }
        }

        // existing texts of the valid language code take precedence
        foreach( $renamed as $code => $value )
        {
            if( ( $result->{$code} ?? '' ) === '' ) {
                $result->{$code} = $value;
            }
        }

        return $changed || $renamed ? $result : null;
    }
};
