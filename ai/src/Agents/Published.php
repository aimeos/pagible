<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Agents;

use Aimeos\Cms\AiClient;
use Aimeos\Cms\DB;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Prisma\Tools\Adapter\Adapter;
use Aimeos\Prisma\Tools\Adapter\Decorator;


/**
 * Publishes only the pages and elements whose latest versions were saved by the running agent.
 *
 * Publishing also publishes the unpublished latest versions of the referenced elements and files,
 * so they must be saved by the agent, too. Saving keeps the fields not passed by the agent from the
 * previous version, so items whose first version saved in this run is based on an unpublished draft
 * of someone else aren't published either.
 *
 * Injected instructions in content read by the agent can't publish drafts of other editors this way.
 * Scheduled publishing isn't allowed because the references are published as they are at that time.
 */
final class Published extends Decorator
{
    /**
     * Publishes the items if their latest versions were saved by the agent.
     *
     * @param array<string, mixed> $arguments Tool arguments
     * @return string Tool result
     */
    public function __invoke( array $arguments ) : string
    {
        if( !empty( $arguments['at'] ) ) {
            return (string) json_encode( ['error' => 'Agents can only publish immediately, omit "at".'] );
        }

        $changes = app()->bound( Changes::class ) ? app( Changes::class ) : new Changes();

        // the locked rows prevent saves of other editors between the checks and publishing, the storage
        // gate is taken before the rows like by other publishing and file changes to avoid deadlocks
        return File::locked( fn() => DB::connection()->transaction( fn() => $this->publish( $arguments, $changes ) ) );
    }


    /**
     * Checks the items and their references and publishes them if allowed.
     *
     * @param array<string, mixed> $arguments Tool arguments
     * @param Changes $changes Versions saved by the agent
     * @return string Tool result
     */
    private function publish( array $arguments, Changes $changes ) : string
    {
        $lang = is_string( $arguments['lang'] ?? null ) ? $arguments['lang'] : null;
        $ids = array_filter( (array) ( $arguments['id'] ?? [] ), 'is_string' );

        $latest = $this->latest( array_values( $ids ), $lang );

        foreach( $ids as $id )
        {
            if( !$changes->has( $latest[$id] ?? null ) )
            {
                return (string) json_encode( ['error' => sprintf(
                    'Item "%s" can\'t be published because its latest version wasn\'t saved by you in this run.', $id
                )] );
            }

            if( $this->drafted( (string) $latest[$id], $changes ) )
            {
                return (string) json_encode( ['error' => sprintf(
                    'Item "%s" can\'t be published because your changes are based on an unpublished draft of someone else.', $id
                )] );
            }
        }

        if( $ref = $this->foreign( array_values( array_filter( array_intersect_key( $latest, array_flip( $ids ) ) ) ), $changes ) )
        {
            return (string) json_encode( ['error' => sprintf(
                'The items can\'t be published because they reference item "%s" whose unpublished latest version wasn\'t saved by you in this run.', $ref
            )] );
        }

        return parent::__invoke( $arguments );
    }


    /**
     * Returns the ID of a referenced element or file whose unpublished latest version wasn't saved by the agent.
     *
     * Elements saved by the agent are checked for their referenced files, too.
     *
     * @param array<int, string> $versionIds IDs of the versions to publish
     * @param Changes $changes Versions saved by the agent
     * @return string|null ID of the element or file, NULL if all references are published or saved by the agent
     */
    private function foreign( array $versionIds, Changes $changes ) : ?string
    {
        if( !$versionIds ) {
            return null;
        }

        $db = DB::connection();
        $refs = [
            Element::class => $db->table( 'cms_version_element' )->whereIn( 'version_id', $versionIds )->pluck( 'element_id' )->all(),
            File::class => $db->table( 'cms_version_file' )->whereIn( 'version_id', $versionIds )->pluck( 'file_id' )->all(),
        ];
        $own = [];

        foreach( $refs as $model => $ids )
        {
            if( !$ids ) {
                continue;
            }

            $latest = $model::withTrashed()->whereKey( $ids )->whereNotNull( 'latest_id' )->lockForUpdate()->pluck( 'latest_id', 'id' );
            $pending = Version::whereKey( $latest->values()->all() )->where( 'published', false )->pluck( 'id' )->flip();

            foreach( $latest as $id => $versionId )
            {
                if( !isset( $pending[$versionId] ) ) {
                    continue;
                }

                if( !$changes->has( (string) $versionId ) ) {
                    return (string) $id;
                }

                if( $this->drafted( (string) $versionId, $changes ) ) {
                    return (string) $id;
                }

                if( $model === Element::class ) {
                    $own[] = (string) $versionId;
                }
            }
        }

        // only elements reference other items (files)
        return $this->foreign( $own, $changes );
    }


    /**
     * Tests if the versions saved by the agent are based on an unpublished version not saved by the agent.
     *
     * @param string $versionId ID of the latest version saved by the agent
     * @param Changes $changes Versions saved by the agent
     * @return bool TRUE if the version before the ones saved by the agent is an unpublished draft
     */
    private function drafted( string $versionId, Changes $changes ) : bool
    {
        if( !$version = Version::whereKey( $versionId )->first( ['versionable_id', 'versionable_type'] ) ) {
            return false;
        }

        // the versions saved by the agent plus the one they are based on
        $versions = Version::where( 'versionable_type', $version->versionable_type )
            ->where( 'versionable_id', $version->versionable_id )
            ->orderByDesc( 'created_at' )->orderByDesc( 'id' )
            ->limit( count( $changes ) + 1 )
            ->get( ['id', 'published'] );

        foreach( $versions as $item )
        {
            if( !$changes->has( (string) $item->id ) ) {
                return !$item->published;
            }
        }

        return false;
    }


    /**
     * Returns the Prisma tools of the MCP tool classes publishing items.
     *
     * @param array<int, string> $tools MCP tool classes publishing items
     * @return array<int, self> Prisma tools
     */
    public static function tools( array $tools ) : array
    {
        return array_map( fn( Adapter $tool ) => new self( $tool ), AiClient::tools( $tools ) );
    }


    /**
     * Returns the latest version IDs of the page variants or elements and locks their rows.
     *
     * @param array<int, string> $ids Page or element IDs
     * @param string|null $lang Language of the page variants or NULL for the source language
     * @return array<string, string|null> Latest version IDs by page or element ID
     */
    private function latest( array $ids, ?string $lang ) : array
    {
        if( !$ids ) {
            return [];
        }

        if( $this->name() === 'publish-element' ) {
            return Element::whereKey( $ids )->lockForUpdate()->pluck( 'latest_id', 'id' )->all();
        }

        if( $lang !== null ) {
            return PageVariant::whereIn( 'page_id', $ids )->where( 'lang', $lang )->lockForUpdate()->pluck( 'latest_id', 'page_id' )->all();
        }

        return PageView::whereKey( $ids )->lockForUpdate()->pluck( 'latest_id', 'id' )->all();
    }
}
