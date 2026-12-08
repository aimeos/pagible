<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Resolvers;

use Aimeos\Cms\Agents\Dispatcher;
use Aimeos\Cms\Agents\Manager;
use Aimeos\Cms\Exceptions\PermissionException;
use Aimeos\Cms\Models\Agent;
use Aimeos\Cms\Models\AgentRun;
use Aimeos\Cms\Permission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;


final class AgentResolver
{
    /**
     * @param array{input: array<string, mixed>} $args
     */
    public function add( mixed $root, array $args ) : Agent
    {
        return Manager::save( null, $args['input'], Auth::user() ?? throw new PermissionException( 'Insufficient permissions' ) );
    }


    /**
     * @param array{id: list<string>} $args
     */
    public function drop( mixed $root, array $args ) : int
    {
        return Manager::drop( $args['id'] );
    }


    /**
     * @param array{id: string} $args
     */
    public function run( mixed $root, array $args ) : AgentRun
    {
        return Manager::run( $args['id'], Auth::user() );
    }


    /**
     * @param array{agent: string, limit: int, offset: int} $args
     * @return Collection<int, AgentRun>
     */
    public function runs( mixed $root, array $args ) : Collection
    {
        return Manager::runs( $args['agent'], Auth::user(), $args['limit'], $args['offset'] );
    }


    /**
     * @param array{id: string, input: array<string, mixed>} $args
     */
    public function save( mixed $root, array $args ) : Agent
    {
        return Manager::save( $args['id'], $args['input'], Auth::user() ?? throw new PermissionException( 'Insufficient permissions' ) );
    }


    /**
     * @return Collection<int, Agent>
     */
    public function search() : Collection
    {
        return Manager::search();
    }


    /**
     * Returns the agent settings of the server.
     *
     * @return array{enabled: bool, limited: bool, publish: bool, actions: list<string>, events: list<string>, mininterval: int}
     */
    public function server() : array
    {
        $actions = array_values( array_filter( ['save', 'run', 'drop'], fn( $action ) => Permission::can( 'agent:' . $action, Auth::user() ) ) );

        return [
            'enabled' => Dispatcher::enabled(),
            'limited' => Dispatcher::limited(),
            'publish' => Permission::can( 'page:publish', Auth::user() ),
            'actions' => $actions,
            'events' => Agent::EVENTS,
            'mininterval' => Dispatcher::mininterval(),
        ];
    }
}
