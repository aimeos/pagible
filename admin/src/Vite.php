<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;


/**
 * Reads the Vite manifest of the admin build for the admin layout.
 */
final class Vite
{
    /**
     * Shared dependencies re-exported for plugins, keyed by bare specifier.
     */
    private const SHIMS = [
        'vue'                => 'js/shims/vue.js',
        'vue-router'         => 'js/shims/vue-router.js',
        'vuetify'            => 'js/shims/vuetify.js',
        'graphql-tag'        => 'js/shims/graphql-tag.js',
        'vue-draggable-plus' => 'js/shims/vue-draggable-plus.js',
    ];

    /** @var array<string, array<string, mixed>> */
    private static array $manifests = [];


    /**
     * Builds the import map of shared dependencies for admin plugins.
     *
     * Resolves each re-export shim entry in the Vite manifest to its hashed asset
     * URL so plugin modules import the host's single Vue/Vuetify/router runtime
     * instead of bundling their own. Returns an empty array (no import map) unless
     * every shim is present, e.g. during local development without a build.
     *
     * @param string $path The path to the manifest file, e.g. "vendor/cms/admin/.vite/manifest.json"
     * @return array<string, string> Map of bare specifier to asset URL, empty if any shim is missing
     */
    public static function imports( string $path ) : array
    {
        $base = dirname( $path, 2 );
        $manifest = self::manifest( $path );
        $imports = [];

        foreach( self::SHIMS as $spec => $src )
        {
            if( empty( $manifest[$src]['file'] ) ) {
                return [];
            }

            $imports[$spec] = asset( $base . '/' . $manifest[$src]['file'] );
        }

        return $imports;
    }


    /**
     * Reads and decodes the Vite manifest, memoized per path for the process lifetime.
     *
     * The manifest is immutable for a given build, so caching it avoids re-reading and re-parsing
     * the large JSON on every render (the admin shell looks up the entry chunk, its styles and the
     * plugin import map against the same file). In Octane the cache lives for the worker's lifetime;
     * deploys that republish assets restart the workers.
     *
     * @param string $path The path to the manifest file, e.g. "vendor/cms/admin/.vite/manifest.json"
     * @return array<string, mixed> The decoded manifest or an empty array if not found
     */
    public static function manifest( string $path ) : array
    {
        return self::$manifests[$path] ??= json_decode( @file_get_contents( public_path( $path ) ) ?: '', true ) ?: [];
    }


    /**
     * Collects the stylesheets of the entry chunk and all chunks it imports statically.
     *
     * Vite only lists the entry's own CSS in its "css" key while the CSS of shared chunks
     * (e.g. Vuetify components) is attached to those chunks. The built index.html links all of
     * them and lazy loaded views expect them to be present already, so they must be added too.
     *
     * @param string $path The path to the manifest file, e.g. "vendor/cms/admin/.vite/manifest.json"
     * @param string $entry The manifest key of the entry chunk
     * @return array<int, string> List of CSS files relative to the manifest base directory
     */
    public static function styles( string $path, string $entry = 'index.html' ) : array
    {
        $css = [];

        foreach( self::chunks( $path, $entry ) as $chunk )
        {
            foreach( $chunk['css'] ?? [] as $file ) {
                $css[$file] = $file;
            }
        }

        return array_values( $css );
    }


    /**
     * Counts the scripts and stylesheets the browser loads before the admin starts.
     *
     * @param string $path The path to the manifest file, e.g. "vendor/cms/admin/.vite/manifest.json"
     * @param string $entry The manifest key of the entry chunk
     * @return int Number of files
     */
    public static function total( string $path, string $entry = 'index.html' ) : int
    {
        return count( self::chunks( $path, $entry ) ) + count( self::styles( $path, $entry ) );
    }


    /**
     * Returns the entry chunk and all chunks it imports statically, imported chunks first.
     *
     * @param string $path The path to the manifest file, e.g. "vendor/cms/admin/.vite/manifest.json"
     * @param string $entry The manifest key of the entry chunk
     * @return array<int, array<string, mixed>> List of manifest entries
     */
    private static function chunks( string $path, string $entry ) : array
    {
        $manifest = self::manifest( $path );
        $chunks = $seen = [];

        $walk = function( string $key ) use ( &$walk, &$seen, &$chunks, $manifest ) {
            if( isset( $seen[$key] ) || !isset( $manifest[$key] ) ) {
                return;
            }

            $seen[$key] = true;

            foreach( $manifest[$key]['imports'] ?? [] as $import ) {
                $walk( $import );
            }

            $chunks[] = $manifest[$key];
        };

        $walk( $entry );

        return $chunks;
    }
}
