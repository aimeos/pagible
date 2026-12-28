<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\GraphQL\Resolvers;

use Aimeos\Cms\Schema;


class SchemaResolver
{
    /**
     * Returns all registered theme schemas.
     *
     * @param mixed $rootValue
     * @param array<string, mixed> $args
     * @return array<int, array<string, mixed>>
     */
    public function schemas( $rootValue, array $args ) : array
    {
        $result = [];
        $fields = Schema::file();

        foreach( Schema::all() as $name => $theme )
        {
            $result[] = [
                'name' => $name,
                'label' => $theme['label'] ?? $name,
                'types' => $theme['types'] ?? null,
                'content' => $theme['content'] ?? null,
                'meta' => $theme['meta'] ?? null,
                'config' => $theme['config'] ?? null,
                // only the keys which can be stored including their default limits
                'file' => array_intersect_key( $fields, $theme['file'] ?? [] ) ?: null,
            ];
        }

        return $result;
    }
}
