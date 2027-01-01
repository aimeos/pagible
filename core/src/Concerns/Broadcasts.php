<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Events\Bulk;
use Aimeos\Cms\Events\Event;
use Aimeos\Cms\Action;
use Aimeos\Cms\ContentType;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Watch;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Aimeos\Cms\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Testing\Fakes\EventFake;
use Aimeos\Cms\Models\Base;


/**
 * Lets a model broadcast its own changes over websockets, one event class per action.
 *
 * @phpstan-require-extends \Aimeos\Cms\Models\Base
 * @phpstan-import-type Projection from Event
 */
trait Broadcasts
{
    /**
     * Broadcasts a content change for this model after the current transaction commits.
     *
     * The action names the event class in Aimeos\Cms\Events (Action::Saved -> Saved), broadcast on the
     * per-type list/tree channel and consumed by both the list/tree views and any open detail
     * view of the changed item. toOthers() excludes the originating browser tab via its
     * X-Socket-ID header, while changes from other clients (MCP, API, another tab, a scheduled
     * job) carry no socket id and still reach the open editor.
     *
     * @param Action $action Content change or lifecycle action
     * @param Authenticatable|string|null $editor Authenticated user or editor name
     * @param array{}|Projection $projection Published projection
     * @throws \LogicException If the action is announced by bulk events only, see Action::single()
     */
    public function announce( Action $action, Authenticatable|string|null $editor = null,
        array $projection = [] ) : void
    {
        $class = $action->event();

        // In-process listeners (audit logging) subscribe to the per-action events;
        // only do work when broadcasting is on or something listens. This
        // also avoids the per-item latest lazy load (e.g. on purge) when nothing is enabled.
        if( !static::announces( $class ) ) {
            return;
        }

        if( $this->relationLoaded( 'latest' ) ) {
            $loaded = $this->getRelation( 'latest' );

            if( !$loaded instanceof Version || (string) $loaded->id !== (string) $this->latest_id ) {
                $this->unsetRelation( 'latest' );
            }
        }

        if( !( $version = $this->latest ) ) {
            return;
        }

        $id = $this->id;
        $latestId = $version->id;

        if( $id === null || $latestId === null ) {
            throw new \LogicException( 'Cannot announce unsaved CMS models.' );
        }

        // Lifecycle changes only alter list metadata, page routes remain because the audit listener records them
        $data = match( true ) {
            $action->content() => (array) $version->data,
            $this instanceof PageView => $this->route( $version ),
            default => [],
        };

        static::send( new $class(
            contentType: static::PERM,
            id: $id,
            latestId: $latestId,
            editor: is_string( $editor ) ? $editor : Utils::editor( $editor ),
            data: $data,
            published: (bool) $version->published,
            deletedAt: $this->deleted_at ? (string) $this->deleted_at : null,
            publishAt: $version->publish_at,
            updatedAt: $version->created_at ? (string) $version->created_at : null,
            tenant: Tenancy::value(),
            source: Watch::source(),
            projection: $projection,
        ) );
    }


    /**
     * Broadcasts bulk events for several changed items of one type.
     *
     * The items are split into several events because the size of broadcast messages is limited.
     * A no-op when broadcasting is disabled or nothing was saved.
     *
     * @param ContentType $type Type of the saved items
     * @param list<string> $ids Ids of the saved items
     * @param array<string, string> $latest Saved item id => its new latest version id
     * @param array<string, mixed> $data Shared fields applied to every saved item
     * @param Authenticatable|string|null $editor Authenticated user or editor name
     * @param Action $action Action applied to the items
     * @param array<string, string> $projected Item id => actually projected version id
     * @param array<string, string> $langs Item id => language of the page variant
     */
    public static function announceBulk( ContentType $type, array $ids, array $latest, array $data = [],
        Authenticatable|string|null $editor = null, Action $action = Action::Saved,
        array $projected = [], array $langs = [] ) : void
    {
        static::send( ...static::bulkEvents( $type, $ids, $latest, $data, $editor, $action, $projected, $langs ) );
    }


    /**
     * Coalesces notifications while preserving single-item event names.
     *
     * @template T of Base
     * @param Collection<int, T> $items Changed items
     * @param Action $action Content change or lifecycle action
     * @param string $editor Editor name
     * @param array<string, mixed> $data Shared changed fields
     * @param bool $bulk TRUE to use the bulk event for a single item too
     * @param array<string, Projection> $projected Published projections by version key
     */
    public static function announceMany( Collection $items, Action $action, string $editor,
        array $data = [], bool $bulk = false, array $projected = [] ) : void
    {
        if( !( $first = $items->first() ) ) {
            return;
        }

        // actions without single item event are only announced by bulk events
        if( $items->count() === 1 && !$bulk && $action->single() ) {
            $id = $first->id;
            $first->announce( $action, $editor, is_string( $id ) ? ( $projected[$first->getVersionKey() ?? $id] ?? [] ) : [] );
            return;
        }

        // page variants share the page ID, so each event contains the variants of one language only
        $groups = $items->groupBy( fn( $item ) => (string) $item->eventLang() );

        $events = [];

        foreach( $groups as $group )
        {
            $ids = $latest = $versions = $langs = [];

            foreach( $group as $item )
            {
                $id = (string) $item->id;
                $ids[] = $id;
                $latest[$id] = (string) $item->latest_id;

                if( isset( $projected[$key = $item->getVersionKey() ?? $id] ) ) {
                    $versions[$id] = $projected[$key]['version_id'];
                }

                // lifecycle events of whole pages have no language, only those of single page variants
                if( $action->content() && ( $lang = $item->eventLang() ) !== null ) {
                    $langs[$id] = $lang;
                }
            }

            array_push( $events, ...static::bulkEvents( ContentType::from( $first::PERM ), $ids, $latest, $data, $editor, $action, $versions, $langs ) );
        }

        // sent together, so a failing listener doesn't stop announcing the other languages
        static::send( ...$events );
    }


    /**
     * Returns whether an event needs to be built for broadcasting, an in-process listener or Event::fake().
     *
     * @param class-string<Event|Bulk> $event
     */
    public static function announces( string $event ) : bool
    {
        return (bool) config( 'cms.broadcast' ) || Events::hasListeners( $event )
            || Events::getFacadeRoot() instanceof EventFake;
    }


    /**
     * Returns the bulk events for the changed items of one type, none if nobody receives them.
     *
     * @param ContentType $type Type of the changed items
     * @param list<string> $ids Ids of the changed items
     * @param array<string, string> $latest Item id => its latest version id
     * @param array<string, mixed> $data Shared fields applied to every item
     * @param Authenticatable|string|null $editor Authenticated user or editor name
     * @param Action $action Action applied to the items
     * @param array<string, string> $projected Item id => actually projected version id
     * @param array<string, string> $langs Item id => language of the page variant
     * @return list<Bulk> Events with a limited number of items
     */
    protected static function bulkEvents( ContentType $type, array $ids, array $latest, array $data,
        Authenticatable|string|null $editor, Action $action, array $projected, array $langs ) : array
    {
        if( empty( $ids ) || !static::announces( Bulk::class ) ) {
            return [];
        }

        $editor = is_string( $editor ) ? $editor : Utils::editor( $editor );

        $events = [];

        foreach( array_chunk( $ids, Base::CHUNK ) as $chunk )
        {
            $keys = array_flip( $chunk );

            $events[] = new Bulk(
                contentType: $type->value,
                ids: $chunk,
                latest: array_intersect_key( $latest, $keys ),
                data: $data,
                editor: $editor,
                tenant: Tenancy::value(),
                source: Watch::source(),
                action: $action->value,
                projected: array_intersect_key( $projected, $keys ),
                langs: array_intersect_key( $langs, $keys ),
            );
        }

        return $events;
    }


    /**
     * Dispatches the events after the current transaction commits (immediately when there is none),
     * so a rolled-back change is never broadcast or logged.
     *
     * When broadcasting, broadcast() routes through the event dispatcher (so in-process listeners
     * run too) and toOthers() excludes the originating browser tab; otherwise the events are only
     * dispatched to in-process listeners, with broadcastWhen() false so they are never broadcast.
     * All events are dispatched even if a listener fails, the first exception is thrown afterwards.
     *
     * @param Event|Bulk ...$events Events to dispatch, already built by the caller
     */
    protected static function send( Event|Bulk ...$events ) : void
    {
        $broadcast = (bool) config( 'cms.broadcast' );

        DB::connection()->afterCommit( function() use ( $broadcast, $events ) {
            $error = null;

            foreach( $events as $event )
            {
                try
                {
                    if( $event->broadcasting = $broadcast ) {
                        broadcast( $event )->toOthers();
                    } else {
                        event( $event );
                    }
                }
                catch( \Throwable $e )
                {
                    // errors while broadcasting are only reported
                    $broadcast || $error ? report( $e ) : $error = $e;
                }
            }

            if( $error ) {
                throw $error;
            }
        } );
    }
}
