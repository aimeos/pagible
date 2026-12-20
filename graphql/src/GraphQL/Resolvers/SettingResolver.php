<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\GraphQL\Resolvers;

use Aimeos\Cms\Settings;
use GraphQL\Error\Error;
use Illuminate\Support\Facades\Auth;


/**
 * Resolves the tenant settings of the settings panel.
 */
final class SettingResolver
{
    /**
     * Returns the registered settings with the values of the current tenant.
     *
     * @param array<string, mixed> $args
     * @return array<int, array<string, mixed>>
     */
    public function all( mixed $root, array $args ) : array
    {
        return Settings::describe();
    }


    /**
     * Saves the settings of the current tenant, NULL values reset them to the global configuration.
     *
     * @param array{input: mixed} $args
     * @return array<int, array<string, mixed>>
     */
    public function save( mixed $root, array $args ) : array
    {
        // lists and scalars are rejected as unknown settings, values of composite settings are validated as objects too
        Settings::save( (array) $args['input'], Auth::guard()->user() ?? throw new Error( __( 'Not authenticated' ) ) );

        return Settings::describe();
    }
}
