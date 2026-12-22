<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


if( !function_exists( 'cms' ) )
{
    /**
     * Access nested properties of an item, with support for latest version if the user has permission to
     *
     * @param object|null $item The item to access
     * @param string|null $prop The property path to access, e.g. "title"
     * @param mixed $default The default value to return if the property is not found
     * @return mixed The value of the property or the default value
     */
    function cms( ?object $item, ?string $prop, mixed $default = null ) : mixed
    {
        if( is_null( $item ) || is_null( $prop ) ) {
            return $default;
        }

        $parts = explode( '.', $prop );
        $first = array_shift( $parts );

        if( $item instanceof \Illuminate\Support\Collection )
        {
            $val = $item->get( $first );
        }
        else if( \Aimeos\Cms\Permission::previews() )
        {
            $latest = $item->latest ?? null;
            $aux = (array) ( $latest->aux ?? [] );

            // NULL values in the draft are removed values, e.g. a focal point, not the published ones
            $val = $latest?->data->{$first}
                ?? ( array_key_exists( $first, $aux ) ? $aux[$first] : $latest->{$first} ?? $item->{$first} ?? null );
        }
        else if( !$parts && $item instanceof \Aimeos\Cms\Models\PageView
            && in_array( \Aimeos\Cms\Models\PageVariant::CASTS[$first] ?? null, ['string', \Aimeos\Cms\Casts\AsString::class], true )
        ) {
            // raw value of string columns because e.g. the names of all navigation pages are printed
            $val = $item->getAttributes()[$first] ?? null;
            return $val === null ? $default : (string) $val;
        }
        else
        {
            $val = $item->{$first} ?? null;
        }

        foreach( $parts as $part )
        {
            $val = is_object( $val ) ? $val->{$part} ?? null : ( is_array( $val ) ? $val[$part] ?? null : null );

            if( $val === null ) {
                return $default;
            }
        }

        return $val ?? $default;
    }
}


if( !function_exists( 'cmsasset' ) )
{
    /**
     * Generate a page-aware URL for a CMS File.
     *
     * Public Files keep their direct storage or remote URL. Private Files use
     * the access-controlled page asset route.
     *
     * @param \Aimeos\Cms\Models\PageView $page Page containing the File
     * @param object|null $file File associated with the page
     * @param int|string|null $variant Preview width or preview path
     * @return string Public storage URL, remote URL, or page-aware private access URL
     */
    function cmsasset( \Aimeos\Cms\Models\PageView $page, ?object $file, int|string|null $variant = null ) : string
    {
        if( !$file ) {
            return '';
        }

        $previews = (array) cms( $file, 'previews', [] );
        $key = $variant === null ? false
            : ( is_numeric( $variant ) ? (int) $variant : array_search( $variant, $previews, true ) );
        $found = $key !== false && isset( $previews[$key] );
        $path = $found ? $previews[$key] : cms( $file, 'path' );

        if( cms( $file, 'disk', 'public' ) !== 'private' ) {
            $path = is_string( $path ) ? $path : '';
            return !$path || str_starts_with( $path, 'http' ) ? $path : \Aimeos\Cms\FileStorage::disk( 'public' )->url( $path );
        }

        return \Aimeos\Cms\FileResponse::url( $page, (string) cms( $file, 'id' ), $found ? (int) $key : null,
            is_string( $path ) ? $path : '' );
    }
}


if( !function_exists( 'cmsconfig' ) )
{
    /**
     * Returns the nearest configuration value from the page or its ancestors.
     *
     * @param \Aimeos\Cms\Models\PageView $page The CMS page
     * @param string $path Property path below "config", e.g. "website.data.title"
     * @param mixed $default Value returned when no page contains the configuration
     * @return mixed Inherited configuration value or the default
     */
    function cmsconfig( \Aimeos\Cms\Models\PageView $page, string $path, mixed $default = null ) : mixed
    {
        foreach( $page->ancestorsAndSelf->reverse() as $item )
        {
            $value = cms( $item, 'config.' . $path );

            if( $value !== null && ( !is_string( $value ) || trim( $value ) !== '' ) ) {
                return $value;
            }
        }

        return $default;
    }
}


if( !function_exists( 'cmsattr' ) )
{
    /**
     * Sanitize a string to be used as an HTML attribute by replacing non-alphanumeric characters with hyphens.
     *
     * @param string|null $name The input string to sanitize
     * @return string The sanitized string suitable for use as an HTML attribute
     */
    function cmsattr( ?string $name ) : string
    {
        return (string) preg_replace('/[^A-Za-z0-9\-\_]+/', '-', (string) $name);
    }
}


if( !function_exists( 'cmsfile' ) )
{
    /**
     * Get a file from the CMS page by its ID.
     *
     * @param \Aimeos\Cms\Models\PageView $page The CMS page
     * @param string $fileId The ID of the file to retrieve
     * @return object|null The file object if found, or null if not found
     */
    function cmsfile( \Aimeos\Cms\Models\PageView $page, string $fileId ) : ?object
    {
        return cms( cms( $page, 'files' ), $fileId );
    }
}


if( !function_exists( 'cmsjson' ) )
{
    /**
     * Encode a value as JSON for safe output within a <script> block (e.g. JSON-LD).
     *
     * Unlike Js::from() the result is valid JSON (double quoted), and JSON_HEX_TAG
     * prevents a value containing "</script>" from breaking out of the script element.
     *
     * @param mixed $value The value to encode
     * @return string The JSON encoded value, safe for embedding in a <script> block
     */
    function cmsjson( mixed $value ) : string
    {
        return (string) json_encode( $value, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }
}


if( !function_exists( 'cmsplain' ) )
{
    /**
     * Reduces Markdown source to readable plain text *without parsing it* - a light
     * regex strip of the common syntax (emphasis, inline code, links, images, headings,
     * quote and ordered/'*' list markers; '-' and '+' bullets are kept). Used for the
     * FAQ JSON-LD answer text, where a full
     * Markdown -> HTML -> strip_tags round-trip would be wasteful and the structured
     * data only needs prose. Best-effort: unusual Markdown may leave minor artifacts.
     *
     * @param string|null $text Markdown source
     * @return string Collapsed plain text
     */
    function cmsplain( ?string $text ) : string
    {
        $replacements = [
            '/```[a-z0-9]*\s*|```/i'     => '',     // fenced code markers
            '/!\[[^\]]*\]\([^)]*\)/'     => '',     // images
            '/\[([^\]]*)\]\([^)]*\)/'    => '$1',   // links -> link text
            '/^\s{0,3}#{1,6}\s+/m'       => '',     // ATX headings
            '/^\s*(?:\*|\d+\.)\s+/m'     => '',     // '*' and ordered list markers ('-'/'+' bullets kept)
            '/^\s*>\s?/m'                => '',     // block quotes
            '/(\*{1,3}|_{1,3})(.+?)\1/s' => '$2',   // bold / italic
            '/`([^`]+)`/'                => '$1',   // inline code
        ];

        $text = preg_replace( array_keys( $replacements ), array_values( $replacements ), (string) $text );

        return trim( (string) preg_replace( '/\s+/', ' ', (string) $text ) );
    }
}


if( !function_exists( 'cmsref' ) )
{
    /**
     * Resolve a reference item to its actual element if the user has permission to view it.
     *
     * @param \Aimeos\Cms\Models\PageView $page The CMS page
     * @param object $item The item to resolve, which may be a reference
     * @return object The resolved item if it was a reference and the user has permission,
     *  or the original item if it was not a reference or the user does not have permission
     */
    function cmsref( \Aimeos\Cms\Models\PageView $page, object $item ) : object
    {
        if(($item->type ?? null) === 'reference' && ($refid = $item->refid ?? null) && ($element = cms(cms($page, 'elements'), $refid))) {
            return (object) $element;
        }

        return $item;
    }
}


if( !function_exists( 'cmsroute' ) )
{
    /**
     * Generate a URL for a CMS page or named route.
     *
     * @param \Aimeos\Cms\Models\PageView|string $route CMS page or route name
     * @param array<string, mixed> $params Named route parameters
     * @param string|null $domain Explicit page domain, or null for the request host
     * @return string The generated route URL
     */
    function cmsroute( \Aimeos\Cms\Models\PageView|string $route, array $params = [], ?string $domain = null ) : string
    {
        if( is_string( $route ) )
        {
            if( \Aimeos\Cms\Utils::multidomain() ) {
                $params['domain'] = $domain ?: ( $params['domain'] ?? null ) ?: request()->getHost();
            }

            return $route === 'cms.page' ? \Aimeos\Cms\Rendering::url( $params ) : route( $route, $params );
        }

        $page = $route;

        if( !\Aimeos\Cms\Permission::previews() )
        {
            // raw values of the string columns because the URLs of all navigation pages are generated
            $attributes = $page->getAttributes();
            $path = $attributes['path'] ?? null;
            $domain = $attributes['domain'] ?? null;

            return ( $to = $attributes['to'] ?? null ) ? url( (string) $to ) : cmsroute(
                'cms.page',
                ['path' => $path === null ? null : (string) $path],
                $domain === null ? null : (string) $domain,
            );
        }

        $version = $page->latest?->data;
        $to = $version->to ?? null;

        return $to ? url( $to ) : cmsroute(
            'cms.page',
            ['path' => $version->path ?? $page->path],
            $version->domain ?? $page->domain,
        );
    }
}


if( !function_exists( 'cmstext' ) )
{
    /**
     * Get a translated file text in the page language or its fallback languages.
     *
     * @param \Aimeos\Cms\Models\PageView $page The CMS page to get the language from
     * @param object|null $file The file object
     * @param string $prop Name of the texts property, e.g. "description" or "transcription"
     * @return mixed Text or NULL if none is available
     */
    function cmstext( \Aimeos\Cms\Models\PageView $page, ?object $file, string $prop ) : mixed
    {
        return \Aimeos\Cms\Utils::text( cms( $file, $prop ), (string) cms( $page, 'lang' ) );
    }
}


if( !function_exists( 'cmstheme' ) )
{
    /**
     * Generate a versioned theme asset URL, falling back to the base theme when the selected theme has no file.
     *
     * @param \Aimeos\Cms\Models\PageView $page The CMS page to resolve the theme from
     * @param string $file The filename (e.g. "hero.css", "slideshow.js")
     * @param bool $version Whether to append a version query parameter based on the file's last modification time for cache busting
     * @return string The asset URL for the file
     */
    function cmstheme( \Aimeos\Cms\Models\PageView $page, string $file, bool $version = true ) : string
    {
        $themedir = 'vendor/cms/' . ( cms( $page, 'theme' ) ?: 'theme' );
        $path = $themedir . '/' . $file;

        if( !file_exists( public_path( $path ) ) ) {
            $path = 'vendor/cms/theme/' . $file;
        }

        return $version ? \Aimeos\Cms\Utils::version( $path ) : asset( $path );
    }
}


if( !function_exists( 'cmslink' ) )
{
    /**
     * Sanitizes a content-provided URL for safe use in an href/src attribute.
     *
     * Relative paths, fragments and query links (no scheme) are returned unchanged. URLs with a
     * scheme are only allowed for http, https, mailto and tel; dangerous schemes such as
     * javascript:, vbscript: and data: are rejected (returning an empty string) so they cannot
     * execute when the link is followed. Whitespace/control characters are ignored during scheme
     * detection because browsers strip them (e.g. "java\tscript:").
     *
     * @param string|null $url The URL to sanitize
     * @return string The original URL if safe, otherwise an empty string
     */
    function cmslink( ?string $url ) : string
    {
        if( !$url ) {
            return '';
        }

        $clean = preg_replace( '/[\x00-\x20]+/', '', $url );

        if( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', (string) $clean, $m ) && !in_array( strtolower( $m[1] ), ['http', 'https', 'mailto', 'tel'], true ) ) {
            return '';
        }

        return $url;
    }
}
