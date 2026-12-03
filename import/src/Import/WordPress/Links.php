<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;

use Aimeos\Cms\Import\Markdown;
use Aimeos\Cms\Import\Tags;


/**
 * Rewrites the links to the posts of the WordPress site to the URL paths of the imported pages.
 *
 * Supported are links by ID like "https://example.com/?p=5" and permalinks like
 * "https://example.com/2024/05/my-post/" whose last path segment is the slug of an imported post.
 * Links to the site without scheme or host like "/my-post/" and links using a former slug of a post are recognized too. If the permalinks contain
 * the post ID like "/archives/%post_id%", the posts are found by their ID. Links by slug like "/?name=my-post" and to the
 * comment pages, embeds and trackbacks of posts like "/my-post/comment-page-2/" point to the pages of the posts. Links to
 * the files, archives and feeds of the site and to other sites stay unchanged.
 */
class Links
{
    /** First path segments of the URLs which don't show posts, e.g. archives, feeds and files */
    protected const OTHER_PATHS = ['category', 'tag', 'author', 'feed', 'comments', 'page', 'search', 'wp-content', 'wp-admin', 'wp-includes', 'wp-json'];

    /** @var array<int, array{host: string, port: int|null, scheme: string, path: string, pattern: string}> Hosts without "www.", ports, schemes and base paths of the site URLs with the regular expressions matching URL paths below them */
    protected array $sites = [];
    /** @var array<string, string> URL paths of the imported pages by the slugs of their posts */
    protected array $slugs = [];
    /** @var array<string, int|string> Post IDs by the URL paths of their imported pages */
    protected array $ids = [];
    /** @var array<int, string> Paths of the category and tag archives without slashes in lower case */
    protected array $bases = [];
    /** Regular expression for the permalinks containing the post ID, NULL if the permalinks don't contain it */
    protected ?string $idPattern = null;
    /** Permalink structure without leading and trailing slashes */
    protected string $structure = '';
    /** File extension at the end of the permalinks like ".html" in lower case, empty if there's none */
    protected string $suffix = '';
    /** @var array<int|string, array<int, string>> Decoded former slugs by post ID */
    protected array $former = [];

    /**
     * Initializes the object.
     *
     * @param array<int, string> $urls URLs of the WordPress site, e.g. the "home" and "siteurl" options
     * @param array<int|string, string> $paths URL paths of the imported pages without leading slash by post ID
     * @param (\Closure(string): void)|null $warn Shows a warning for links to posts which aren't imported
     * @param string $structure Permalink structure of the posts like "/%year%/%postname%/" from the "permalink_structure" option
     * @param array<int, string> $bases Paths of the category and tag archives from the "category_base" and "tag_base" options
     * @param array<int|string, array<int, string>> $former Former slugs of the posts by post ID like from Reader::oldSlugs(), also URL encoded
     */
    public function __construct( array $urls, protected array $paths, protected ?\Closure $warn = null, string $structure = '', array $bases = [], array $former = [] )
    {
        $this->former = array_map( fn( $slugs ) => array_values( array_unique( array_map( [self::class, 'slug'], $slugs ) ) ), $former );

        $this->structure = $structure = trim( $structure, '/' );

        // permalinks like "/%postname%.html" end with a file extension which is removed from the paths of the links
        if( preg_match( '#%[a-z_]+%[^%/]*?(\.[a-z0-9]{2,5})$#i', $structure, $match ) ) {
            $this->suffix = strtolower( $match[1] );
        }

        // the other tags of the permalinks are matched by their format, only categories can contain slashes
        if( str_contains( $structure, '%post_id%' ) )
        {
            $parts = preg_split( '/(%[a-z_]+%)/', substr( $structure, 0, strlen( $structure ) - strlen( $this->suffix ) ), -1, PREG_SPLIT_DELIM_CAPTURE ) ?: [];
            $regex = implode( '', array_map( fn( $part ) => match( $part ) {
                '%post_id%' => '(?<id>\d+)',
                '%year%' => '\d{4}',
                '%monthnum%', '%day%', '%hour%', '%minute%', '%second%' => '\d{1,2}',
                '%category%' => '.+?',
                default => str_starts_with( $part, '%' ) && str_ends_with( $part, '%' ) && strlen( $part ) > 2 ? '[^/]+' : preg_quote( $part, '#' ),
            }, $parts ) );

            // paginated posts have the page number as last segment
            $this->idPattern = '#^' . $regex . '(?:/\d+)?$#i';
        }

        // without category and tag base, the archives use the static part of the permalinks like "/blog/category/"
        $front = trim( (string) preg_replace( '/%.*$/', '', $structure ), '/' );
        $bases = array_values( $bases ) + ['', ''];

        foreach( array_slice( $bases, 0, 2 ) as $idx => $base ) {
            $this->bases[] = mb_strtolower( trim( $base, '/' ) ?: ltrim( $front . '/' . ( $idx ? 'tag' : 'category' ), '/' ) );
        }

        foreach( $urls as $url )
        {
            if( ( $host = parse_url( $url, PHP_URL_HOST ) ) )
            {
                $path = rtrim( (string) parse_url( $url, PHP_URL_PATH ), '/' );
                $scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
                $this->sites[] = ['host' => self::host( $host ), 'port' => self::port( parse_url( $url, PHP_URL_PORT ) ?: null, $scheme ), 'scheme' => $scheme,
                    'path' => $path, 'pattern' => '#^' . preg_quote( $path, '#' ) . '(?:[/?\#]|$)#i'];
            }
        }

        foreach( $paths as $id => $path )
        {
            $this->slugs[mb_strtolower( $path )] ??= $path;
            $this->ids[$path] ??= $id;
        }

        // WordPress redirects the former slugs of posts only if no post uses them now, the first post with the slug wins
        foreach( $this->former as $id => $slugs )
        {
            foreach( $slugs as $slug )
            {
                if( isset( $paths[$id] ) ) {
                    $this->slugs[mb_strtolower( $slug )] ??= $paths[$id];
                }
            }
        }
    }


    /**
     * Creates the object for the permalinks and former slugs of the WordPress site.
     *
     * @param Reader $reader WordPress database reader
     * @param array<int|string, string> $paths URL paths of the imported pages without leading slash by post ID
     * @param (\Closure(string): void)|null $warn Shows a warning for links to posts which aren't imported
     * @return self Links object
     */
    public static function site( Reader $reader, array $paths, ?\Closure $warn = null ): self
    {
        $permalinks = $reader->permalinks();
        return new self( $reader->siteUrls(), $paths, $warn, $permalinks['structure'], $permalinks['bases'], $reader->oldSlugs() );
    }


    /**
     * Returns the URL paths of the redirects to the pages of the posts.
     *
     * Former slugs are redirected like by wp_old_slug_redirect(). If the permalinks of the site aren't the slugs
     * of the posts, e.g. "/2026/01/15/my-post/", the permalinks of the current and former slugs are redirected
     * too, so links to the WordPress site still work. Permalinks of former dates ("_wp_old_date") are redirected
     * like by _find_post_by_old_date().
     *
     * @param Reader $reader WordPress database reader
     * @param array<int|string, object{post_date: string}> $posts Imported posts with their local date by post ID
     * @return array<string, int|string> Post IDs by URL path without slashes
     */
    public function redirects( Reader $reader, array $posts ): array
    {
        $paths = $this->paths;
        $structure = $this->structure;
        $redirects = [];

        foreach( $this->former as $id => $slugs )
        {
            foreach( isset( $paths[$id] ) ? $slugs : [] as $slug ) {
                $redirects[$slug] ??= $id;
            }
        }

        $tags = ['%category%' => [], '%author%' => []];

        foreach( ['%category%' => fn() => $reader->categoryPaths(), '%author%' => fn() => $reader->authors()] as $tag => $fn )
        {
            if( $structure !== '' && str_contains( $structure, $tag ) && ( $tags[$tag] = $fn() ) === null )
            {
                if( $this->warn ) {
                    ( $this->warn )( "  Permalinks /{$structure}/ aren't redirected because the " . trim( $tag, '%' ) . ' of the posts isn\'t available' );
                }
                $structure = '';
            }
        }

        $oldDates = $structure !== '' ? $reader->oldDates() : [];

        foreach( $structure !== '' ? $posts : [] as $id => $post )
        {
            if( !isset( $paths[$id] ) ) {
                continue;
            }

            $extra = array_filter( ['%category%' => $tags['%category%'][$id] ?? null, '%author%' => $tags['%author%'][$id] ?? null] );
            // like wp_old_slug_redirect(), former slugs use the current date and former dates the current slug
            $links = array_map( fn( $slug ) => [$slug, $post->post_date], [$paths[$id], ...$this->former[$id] ?? []] );

            foreach( $oldDates[$id] ?? [] as $date ) {
                $links[] = [$paths[$id], $date . substr( $post->post_date, 10 )];
            }

            foreach( $links as [$slug, $date] )
            {
                if( ( $path = self::permalink( $structure, $id, $slug, $date, $extra ) ) !== null ) {
                    $redirects[$path] ??= $id;
                }
            }
        }

        return $redirects;
    }


    /**
     * Returns the URL path of the permalink of the post like get_permalink() of WordPress.
     *
     * @param string $structure Permalink structure without leading and trailing slashes like "%year%/%monthnum%/%postname%"
     * @param int|string $id Post ID
     * @param string $slug Decoded slug of the post
     * @param string $date Local date of the post used for the date tags of the permalink
     * @param array<string, string> $extra Values of the other tags like "%category%" and "%author%"
     * @return string|null URL path without slashes or NULL if the permalink is the slug or it can't be built
     */
    public static function permalink( string $structure, int|string $id, string $slug, string $date, array $extra = [] ): ?string
    {
        $time = preg_match( '/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ? $date : null;
        $tags = [
            '%postname%' => $slug,
            '%post_id%' => (string) $id,
            '%year%' => $time ? substr( $time, 0, 4 ) : null,
            '%monthnum%' => $time ? substr( $time, 5, 2 ) : null,
            '%day%' => $time ? substr( $time, 8, 2 ) : null,
            '%hour%' => $time ? substr( $time, 11, 2 ) : null,
            '%minute%' => $time ? substr( $time, 14, 2 ) : null,
            '%second%' => $time ? substr( $time, 17, 2 ) : null,
        ] + $extra;

        // tags of plugins and dates of posts without date can't be replaced
        $path = preg_replace_callback( '/%[a-z_]+%/', fn( $m ) => $tags[$m[0]] ?? "\0", $structure );

        return $path !== null && !str_contains( $path, "\0" ) && ( $path = trim( $path, '/' ) ) !== $slug ? $path : null;
    }


    /**
     * Rewrites the links of the HTML to the posts of the site.
     *
     * Links to posts which aren't imported, e.g. the ones of pages or drafts, stay unchanged and are reported.
     *
     * @param string $html HTML with links
     * @return string HTML with rewritten links
     */
    public function rewrite( string $html ): string
    {
        if( !str_contains( $html, 'href' ) ) {
            return $html;
        }

        $missing = [];
        // only the href attributes of tags are rewritten, quoted values of other attributes are skipped and quotes
        // within unquoted values like title=it's don't start a quoted value, see Markdown::ATTR. Unquoted values end
        // at whitespace or ">" like in HTML and are quoted when they are rewritten
        $pattern = '/(<[a-z][a-z0-9-]*+' . Markdown::ATTR . '*?\shref\s*=\s*)(?|(["\'])((?:(?!\2)[^<>])*+)\2|()([^\s"\'<>`][^\s>]*+))/i';

        $result = preg_replace_callback( $pattern, function( $m ) use ( &$missing ) {
            $href = Tags::decode( $m[3] );

            if( ( $local = $this->local( $href ) ) === null ) {
                return $m[0];
            }

            if( ( $path = $this->path( $local ) ) === false ) {
                return $m[0];
            }

            if( $path === null )
            {
                $missing[$href] = true;
                return $m[0];
            }

            $fragment = $this->fragment( (string) parse_url( $local, PHP_URL_FRAGMENT ), $path );
            $quote = $m[2] !== '' ? $m[2] : '"';

            return $m[1] . $quote . e( '/' . $path . ( $fragment !== '' ? '#' . $fragment : '' ) ) . $quote;
        }, $html );

        if( $missing && $this->warn ) {
            ( $this->warn )( '  Links to posts which aren\'t imported kept: ' . implode( ', ', array_keys( $missing ) ) );
        }

        return $result ?? $html;
    }


    /**
     * Returns the canonical URL for the imported pages.
     *
     * Canonical URLs to imported posts of the site point to their pages, the ones to other sites stay unchanged.
     * Canonical URLs to other pages of the site, e.g. archives or posts which aren't imported, would refer to
     * the WordPress site, so they are left out.
     *
     * @param string $url Decoded canonical URL from the SEO plugins
     * @return string|null URL path of the imported page, the URL of the other site or NULL if it's left out
     */
    public function canonical( string $url ): ?string
    {
        if( ( $local = $this->local( $url ) ) === null ) {
            return $url;
        }

        return is_string( $path = $this->path( $local ) ) ? '/' . $path : null;
    }


    /**
     * Returns the fragment of the link pointing to the element of the imported page with the HTML anchor.
     *
     * The fragments added by WordPress itself like "#comments", "#respond", "#comment-12" and "#more-5" stay unchanged.
     *
     * @param string $fragment Fragment of the link without "#"
     * @param string $path URL path of the imported page without leading slash
     * @return string Element ID or unchanged fragment
     */
    protected function fragment( string $fragment, string $path ): string
    {
        if( $fragment === '' || preg_match( '/^(?:comments|respond|comment-\d+|more-\d+)$/', $fragment ) || !isset( $this->ids[$path] ) ) {
            return $fragment;
        }

        return Html::anchorId( $this->ids[$path], rawurldecode( $fragment ) );
    }


    /**
     * Decodes the URL encoded slug of a post.
     *
     * WordPress stores the non-ASCII characters of slugs URL encoded, see sanitize_title_with_dashes(). Decoded slugs of
     * Latin-1 sites aren't valid UTF-8, so they are converted from Windows-1252 instead of replacing the invalid bytes
     * by "?", which would break the URLs and make different slugs the same.
     *
     * Slugs keep escaped octets of the titles like "100%25" or "why%3f". Decoded, characters like "%", "/", "?" and "#"
     * would be in the page paths, which are used unencoded in links and redirects, so they are replaced by "-" like
     * Utils::slugify() does. Only non-ASCII bytes and characters which are the same in URLs are decoded. Unencoded
     * slashes, backslashes, "?" and "#" are replaced too because slugs are single path segments and a leading slash
     * would turn redirects and links like "//evil.example" into URLs of other hosts.
     *
     * @param string $slug URL encoded slug like "caf%C3%A9" or "caf%E9"
     * @return string Decoded slug like "café"
     */
    public static function slug( string $slug ): string
    {
        $slug = (string) preg_replace_callback( '/%([0-9a-f]{2})?/i', function( $m ) {
            $chr = isset( $m[1] ) ? rawurldecode( $m[0] ) : '';
            return $chr !== '' && ( ord( $chr ) > 0x7f || preg_match( '/^[a-z0-9._~-]$/i', $chr ) ) ? $chr : '-';
        }, strtr( $slug, '/\\?#', '----' ) );

        return mb_check_encoding( $slug, 'UTF-8' ) ? $slug : mb_convert_encoding( $slug, 'UTF-8', 'Windows-1252' );
    }


    /**
     * Returns the host name without "www." in lower case, so links with and without "www." are recognized.
     */
    protected static function host( string $host ): string
    {
        return (string) preg_replace( '/^www\./', '', strtolower( $host ) );
    }


    /**
     * Returns the port of the URL, the default port of the scheme is the same as no port.
     *
     * @param int|null $port Port of the URL or NULL if there's none
     * @param string $scheme Scheme of the URL like "http" or "https" in lower case
     */
    protected static function port( ?int $port, string $scheme ): ?int
    {
        return $port === null || $port === ( $scheme === 'http' ? 80 : 443 ) ? null : $port;
    }


    /**
     * Returns the URL relative to the base path of the site if it links to the site.
     *
     * @param string $href Decoded URL of the link
     * @return string|null URL starting with "/" relative to the site or NULL for links to other sites and relative paths
     */
    protected function local( string $href ): ?string
    {
        // user names and passwords like "user@example.com" aren't part of the host name
        if( preg_match( '#^(?:(https?):)?//(?:[^/?\#@]*@)?([^/?\#:@]+)(?::(\d*))?(.*)$#is', $href, $m ) )
        {
            $host = self::host( $m[2] );
            $path = '/' . ltrim( $m[4], '/' );

            // other ports are other sites, links without scheme use the one of the site
            foreach( $this->sites as $site )
            {
                $port = self::port( $m[3] !== '' ? (int) $m[3] : null, $m[1] !== '' ? strtolower( $m[1] ) : $site['scheme'] );

                if( $site['host'] === $host && $site['port'] === $port && ( $site['path'] === '' || $path === $site['path'] || preg_match( $site['pattern'], $path ) ) ) {
                    return '/' . ltrim( substr( $path, strlen( $site['path'] ) ), '/' );
                }
            }

            return null;
        }

        // queries like "?p=5" are handled by the front controller of WordPress on every page
        if( str_starts_with( $href, '?' ) ) {
            return '/' . $href;
        }

        if( !str_starts_with( $href, '/' ) ) {
            return null;
        }

        // root-relative links of subdirectory installations contain the base path
        foreach( $this->sites as $site )
        {
            if( $site['path'] !== '' && preg_match( $site['pattern'], $href ) ) {
                return '/' . ltrim( substr( $href, strlen( $site['path'] ) ), '/' );
            }
        }

        return $href;
    }


    /**
     * Returns the URL path of the imported page the link relative to the site points to.
     *
     * @param string $local URL relative to the site starting with "/"
     * @return string|false|null URL path without leading slash, NULL if the post isn't imported or FALSE if the link isn't to a post
     */
    protected function path( string $local ): string|false|null
    {
        $path = trim( (string) parse_url( $local, PHP_URL_PATH ), '/' );
        parse_str( (string) parse_url( $local, PHP_URL_QUERY ), $query );

        // links to the front controller of WordPress like "/?p=5" or "/index.php?page_id=7"
        $front = in_array( $path, ['', 'index.php'], true );

        // links by ID like "/?p=5" or "/index.php?page_id=7", only posts are imported
        foreach( ['p', 'page_id'] as $name )
        {
            if( $front && is_string( $id = $query[$name] ?? null ) && ctype_digit( $id ) ) {
                return $this->paths[(int) $id] ?? null;
            }
        }

        // links by slug like "/?name=my-post", the value is decoded already and encoded again for decoding it like the slugs of the posts
        if( $front && is_string( $name = $query['name'] ?? null ) && $name !== '' ) {
            return $this->slugs[mb_strtolower( self::slug( rawurlencode( trim( $name, '/' ) ) ) )] ?? null;
        }

        // feeds of the comments of posts like "/my-post/feed/atom/" aren't available
        if( preg_match( '#(?:^|/)feed(?:/(?:feed|rdf|rss|rss2|atom))?$#i', $path ) ) {
            return false;
        }

        // the endpoints of the posts like "/my-post/comment-page-2/", "/my-post/embed/" and "/my-post/trackback/" show the post
        $path = (string) preg_replace( '#/(?:comment-page-\d+|embed|trackback)$#i', '', $path );
        $permalink = false;

        // permalinks with a file extension like "/my-post.html" aren't files
        if( $this->suffix !== '' && strlen( $path ) > strlen( $this->suffix ) && strtolower( substr( $path, -strlen( $this->suffix ) ) ) === $this->suffix )
        {
            $path = substr( $path, 0, -strlen( $this->suffix ) );
            $permalink = true;
        }

        $segments = explode( '/', $path );
        $lower = mb_strtolower( rawurldecode( $path ) );

        // the home page, archives, feeds and files aren't posts
        if( $path === '' || in_array( strtolower( $segments[0] ), self::OTHER_PATHS, true ) || !$permalink && preg_match( '/\.[a-z0-9]{2,5}$/i', $path )
            || array_filter( $this->bases, fn( $base ) => str_starts_with( $lower . '/', $base . '/' ) ) )
        {
            return false;
        }

        // permalinks containing the post ID like "/archives/123"
        if( $this->idPattern && preg_match( $this->idPattern, rawurldecode( $path ), $m ) ) {
            return $this->paths[(int) $m['id']] ?? null;
        }

        $slug = mb_strtolower( self::slug( (string) end( $segments ) ) );

        // paginated posts have the page number as last segment like "/my-post/2/", date archives only numbers like "/2024/05/"
        if( ctype_digit( $slug ) && !isset( $this->slugs[$slug] ) )
        {
            $prev = count( $segments ) > 1 ? mb_strtolower( self::slug( $segments[count( $segments ) - 2] ) ) : '';
            return $this->slugs[$prev] ?? ( ctype_digit( $prev ) || $prev === '' ? false : null );
        }

        return $this->slugs[$slug] ?? null;
    }
}
