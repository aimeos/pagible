<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Date;
use Aimeos\Cms\Import\InvalidOption;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;


/**
 * Reads the published, scheduled and private posts, image attachments and featured images from a WordPress database.
 *
 * @phpstan-type WpPost object{
 *   ID: int,
 *   post_name: string,
 *   post_title: string,
 *   post_excerpt: string,
 *   post_content: string,
 *   post_date_gmt: string|null,
 *   post_date: string,
 *   post_modified_gmt: string|null,
 *   post_password: string,
 *   post_status: string,
 * }
 */
class Reader
{
    /** @var int Number of rows fetched by one query */
    protected const CHUNK_SIZE = 100;
    /** @var array<int, string> Columns of the posts which are used */
    protected const POST_COLUMNS = ['ID', 'post_name', 'post_title', 'post_excerpt', 'post_content', 'post_date_gmt', 'post_date', 'post_modified_gmt', 'post_password', 'post_status'];
    /** @var array<int, string> Columns of the posts which contain the texts */
    protected const TEXT_COLUMNS = ['post_excerpt', 'post_content'];
    /** @var int Number of attachment IDs and URLs fetched by one query */
    protected const BASENAME_CHUNK_SIZE = 5000;
    /** @var int Number of reusable blocks and posts using them fetched by one query, cursors buffer the whole result on most databases */
    protected const PATTERN_CHUNK_SIZE = 500;
    /** @var array<int, string> Status of the imported posts, scheduled and private posts are imported as disabled pages */
    public const STATUSES = ['publish', 'future', 'private'];
    /** @var array<int, string> Options used by the import which are fetched at once, the user roles are added with the table prefix */
    protected const OPTIONS = [
        'siteurl', 'home', 'default_category', 'blog_public', 'WPLANG', 'blogname', 'blogdescription', 'date_format', 'wpseo_titles',
        'rank-math-options-titles', 'active_plugins', 'permalink_structure', 'category_base', 'tag_base', 'upload_path', 'upload_url_path',
    ];

    /** @var string|null|false Base URL of the uploads from the options, NULL if not available, FALSE if not fetched yet */
    protected string|null|false $uploads = false;
    /** @var int|false|null ID of the default category, FALSE if the taxonomy tables aren't available, NULL if not fetched yet */
    protected int|false|null $defaultCategory = null;
    /** @var array{0: string, 1: array<int, array<string, mixed>>|null}|null Post IDs of the last chunk and their term rows, see termRows() */
    protected ?array $termRows = null;
    /** @var array<int, string>|false|null Active plugins of the site and the network, FALSE if unknown and NULL if not fetched yet */
    protected array|false|null $plugins = null;
    /** @var array<string, mixed> Values of the fetched options by name, NULL for missing options */
    protected array $options = [];
    /** @var array{0: string, 1: array<int, array<string, mixed>>}|null Post IDs of the last chunk and their post meta rows, see postMeta() */
    protected ?array $postMeta = null;
    /** @var array<int|string, array<int, string>>|null Former dates fetched together with the former slugs by post ID, see oldDates() */
    protected ?array $oldDates = null;
    /** @var array{0: string, 1: int}|null Prefix of the multisite network and blog ID, NULL if not fetched yet, see networkPrefix() */
    protected ?array $networkPrefix = null;

    /**
     * @param Connection $db Connection to the WordPress database
     * @param string $prefix Prefix of the WordPress tables, the $table_prefix of wp-config.php
     * @throws InvalidOption If the prefix contains other characters than letters, digits and underscores
     */
    public function __construct( protected Connection $db, protected string $prefix = 'wp_' )
    {
        // WordPress itself refuses to run with other characters in $table_prefix
        if( preg_match( '/[^a-z0-9_]/i', $prefix ) ) {
            throw new InvalidOption( __( 'Invalid WordPress table prefix: :prefix', ['prefix' => $prefix] ) );
        }
    }


    /**
     * Fetches the WordPress image attachments with the given IDs.
     *
     * The URL of the file is built from the "_wp_attached_file" post meta like wp_get_attachment_url() does,
     * because the guid is the URL at the time of the upload and isn't changed if the file is replaced.
     *
     * @param array<int|string> $ids IDs of the attachments, e.g. of the images used by one chunk of posts
     * @return array<int|string, array{guid: string, title: string, mime: string, url: string, alt: string, modified: string}> Attachments by ID
     */
    public function attachments( array $ids ): array
    {
        $attachments = [];
        $table = $this->prefix . 'posts';

        // the alternative text is shown by WordPress for featured images and the images of gallery shortcodes
        $rows = Database::chunked( $ids, fn( $chunk ) => $this->imageQuery()->whereIn( $table . '.ID', $chunk )
            ->leftJoin( $this->prefix . 'postmeta as attached', fn( $join ) => $join
                ->on( 'attached.post_id', '=', $table . '.ID' )->where( 'attached.meta_key', '=', '_wp_attached_file' ) )
            ->leftJoin( $this->prefix . 'postmeta as alt', fn( $join ) => $join
                ->on( 'alt.post_id', '=', $table . '.ID' )->where( 'alt.meta_key', '=', '_wp_attachment_image_alt' ) )
            // WordPress uses the first one of duplicate meta rows
            ->orderBy( $table . '.ID' )->orderBy( 'attached.meta_id' )->orderBy( 'alt.meta_id' )
            // the modification date identifies the content of the file, so replaced files get a new ID
            ->get( [$table . '.ID', 'guid', 'post_title', 'post_mime_type', 'post_modified_gmt', 'attached.meta_value as attached_file', 'alt.meta_value as alt'] ) );

        foreach( $rows as $attachment ) {
            $attachments[$this->id( $attachment )] ??= $this->attachment( $attachment );
        }

        return $attachments;
    }


    /**
     * Fetches the IDs of the WordPress image attachments keyed by the basenames of their URLs.
     *
     * Attachments with the same basename are replaced by the one with the higher ID but keep the
     * position of the first one. Only the IDs are kept for all attachments, the other data is
     * fetched by attachments() for the used ones.
     *
     * The attachments are passed one by one, so they don't need to be kept in memory twice.
     *
     * @return \Generator<string, int|string> Attachment IDs by basename of the URL
     */
    public function basenames(): \Generator
    {
        foreach( $this->imageQuery()->select( 'ID', 'guid' )->lazyById( static::BASENAME_CHUNK_SIZE, 'ID' ) as $attachment ) {
            yield basename( $this->guid( $attachment ) ) => $this->id( $attachment );
        }
    }


    /**
     * Passes the rows of the published posts in chunks to the callback.
     *
     * The rows are validated by post() so invalid rows can be skipped. Each chunk continues after
     * the date and ID of the last post because skipping the previous rows gets slower with each chunk.
     *
     * If $texts is given, the texts are only fetched for the rows it returns TRUE for and are
     * empty for the other ones, so the texts of posts which aren't imported again aren't fetched.
     *
     * @param \Closure(Collection<int, \stdClass>): mixed $fn Callback receiving the post rows, FALSE stops
     * @param (\Closure(object): bool)|null $texts Returns TRUE for the post rows whose texts are required
     */
    public function chunk( \Closure $fn, ?\Closure $texts = null ): void
    {
        $last = null;
        $columns = $texts ? array_values( array_diff( self::POST_COLUMNS, self::TEXT_COLUMNS ) ) : self::POST_COLUMNS;

        do {
            $rows = $this->posts()->when( $last, fn( $query, $last ) => $query->where( fn( $query ) => $query
                ->where( 'post_date', '>', $last->post_date )
                ->orWhere( fn( $query ) => $query->where( 'post_date', $last->post_date )->where( 'ID', '>', $last->ID ) )
            ) )->limit( self::CHUNK_SIZE )->get( $columns );

            if( $texts ) {
                $this->texts( $rows->all(), $texts );
            }

            if( $rows->isEmpty() || $fn( $rows ) === false ) {
                return;
            }

            $last = $rows->last();
        } while( $rows->count() === self::CHUNK_SIZE );
    }


    /**
     * Fetches the footnotes of the posts which use the footnotes of the block editor (WordPress 6.3+).
     *
     * @param array<int|string, string> $contents Post contents by post ID without "core/" in the block names, see Blocks::normalize()
     * @return array<int|string, array<string, string>> HTML texts of the footnotes by their ID by post ID
     */
    public function footnotes( array $contents ): array
    {
        $ids = array_keys( array_filter( $contents, fn( $content ) => str_contains( $content, 'data-fn' ) || preg_match( '/wp:footnotes\b/', $content ) ) );
        $result = [];

        if( $ids === [] ) {
            return [];
        }

        $rows = array_intersect_key( $this->metaValues( array_keys( $contents ), 'footnotes' ), array_flip( $ids ) );

        foreach( $rows as $postId => $json )
        {
            foreach( is_string( $json ) && is_array( $list = json_decode( $json, true ) ) ? $list : [] as $note )
            {
                if( is_array( $note ) && is_string( $id = $note['id'] ?? null ) && is_string( $text = $note['content'] ?? null ) ) {
                    $result[$postId][$id] = $text;
                }
            }
        }

        return $result;
    }


    /**
     * Fetches the image attachments for the gallery shortcodes, see Shortcode::galleries().
     *
     * @param string $column "post_parent" for the images attached to the posts or "ID" for the images by ID
     * @param array<int, int> $ids IDs of the parent posts or the images
     * @return array<int, array<string, mixed>> Images with ID, parent, menu order, title, name and dates
     */
    public function images( string $column, array $ids ): array
    {
        $columns = ['ID', 'post_parent', 'menu_order', 'post_title', 'post_name', 'post_date', 'post_modified'];

        return Database::chunked( $ids, fn( $chunk ) => $this->imageQuery()->whereIn( $column, $chunk )->get( $columns ) )
            ->map( fn( $row ) => get_object_vars( $row ) )->values()->all();
    }


    /**
     * Fetches the audio and video attachments for the playlist, video and audio shortcodes, see Shortcode::playlists().
     *
     * @param array<int, int> $ids IDs of the attachments
     * @param array<int, int> $parents IDs of the posts whose attached files are fetched
     * @return array<int, array<string, mixed>> Files with URL, ID, parent, menu order, title, name, dates and mime type
     */
    public function media( array $ids, array $parents ): array
    {
        $files = [];
        $table = $this->prefix . 'posts';
        $columns = [$table . '.ID', 'post_parent', 'menu_order', 'post_title', 'post_name', 'post_date', 'post_modified', 'guid', 'post_mime_type', 'attached.meta_value as attached_file'];

        foreach( [$table . '.ID' => $ids, 'post_parent' => $parents] as $column => $values )
        {
            $rows = Database::chunked( array_filter( $values ), fn( $chunk ) => $this->mediaQuery()->whereIn( $column, $chunk )
                ->leftJoin( $this->prefix . 'postmeta as attached', fn( $join ) => $join
                    ->on( 'attached.post_id', '=', $table . '.ID' )->where( 'attached.meta_key', '=', '_wp_attached_file' ) )
                ->orderBy( $table . '.ID' )->orderBy( 'attached.meta_id' )->get( $columns ) );

            // files by ID which are attached to the posts too are only added once, the first one of duplicate meta rows is used like by WordPress
            foreach( $rows as $row ) {
                $files[$this->id( $row )] ??= ['url' => $this->attachment( $row )['url']] + get_object_vars( $row );
            }
        }

        return array_values( $files );
    }


    /**
     * Fetches the content of the published reusable blocks (synced patterns), see Blocks::reusable().
     *
     * Missing, unpublished and password protected blocks, which WordPress doesn't show, are left out.
     *
     * @param array<int, int> $ids IDs of the "wp_block" posts
     * @return array<int|string, mixed> Contents of the blocks by ID
     */
    public function blocks( array $ids ): array
    {
        return Database::chunked( $ids, fn( $chunk ) => $this->db->table( $this->prefix . 'posts' )->where( 'post_type', 'wp_block' )->where( 'post_status', 'publish' )
            ->where( 'post_password', '' )->whereIn( 'ID', $chunk )->get( ['ID', 'post_content'] ) )->pluck( 'post_content', 'ID' )->all();
    }


    /**
     * Fetches the custom fields of the posts, the first value is used like by get_post_meta() with $single = true.
     *
     * @param array<int, int|string> $postIds IDs of the posts
     * @param array<int, string> $keys Names of the custom fields
     * @return array<int|string, array<string, mixed>> Values by custom field name by post ID
     */
    public function fields( array $postIds, array $keys ): array
    {
        $rows = Database::chunked( $postIds, fn( $chunk ) => $this->db->table( $this->prefix . 'postmeta' )->whereIn( 'meta_key', $keys )
            ->whereIn( 'post_id', $chunk )->orderBy( 'meta_id' )->get( ['post_id', 'meta_key', 'meta_value'] ) );

        return $this->firstMeta( $rows->map( fn( $row ) => get_object_vars( $row ) ), $keys );
    }


    /**
     * Returns the number of imported posts.
     */
    public function count(): int
    {
        return $this->posts()->count();
    }


    /**
     * Returns the slugs, titles and dates of the imported posts, e.g. for the links between the posts and their permalinks.
     *
     * @return array<int|string, object{post_name: string, post_title: string, post_date: string}> Slugs, titles and local dates by post ID
     */
    public function names(): array
    {
        $names = [];

        foreach( $this->posts()->select( ['ID', 'post_name', 'post_title', 'post_date'] )->cursor() as $row )
        {
            $data = get_object_vars( $row );

            if( ( is_int( $data['ID'] ?? null ) || is_string( $data['ID'] ?? null ) ) && is_string( $data['post_name'] ?? null ) && is_string( $data['post_title'] ?? null ) ) {
                $names[$data['ID']] = (object) ['post_name' => $data['post_name'], 'post_title' => $data['post_title'], 'post_date' => is_string( $data['post_date'] ?? null ) ? $data['post_date'] : ''];
            }
        }

        return $names;
    }


    /**
     * Returns the URLs of the site from the "home" and "siteurl" options, the links of the posts use them.
     *
     * @return array<int, string> URLs without trailing slash, empty if the options aren't available
     */
    public function siteUrls(): array
    {
        $urls = $this->safe( fn() => $this->options( ['siteurl', 'home'] ), [] );
        return array_values( array_unique( array_filter( array_map( fn( $url ) => is_string( $url ) ? rtrim( trim( $url ), '/' ) : '', $urls ) ) ) );
    }


    /**
     * Returns the roles whose users can read private posts like WordPress' "read_private_posts" capability.
     *
     * The roles are stored serialized in the "<prefix>user_roles" option, administrators and editors have the capability
     * by default.
     *
     * @return array<int, string> Role names, the default roles if the option isn't available or invalid
     */
    public function privateRoles(): array
    {
        if( !is_array( $roles = Database::unserialize( $this->safe( fn() => $this->option( $this->prefix . 'user_roles' ) ) ) ) ) {
            return ['administrator', 'editor'];
        }

        return array_values( array_map( strval( ... ), array_keys( array_filter( $roles, fn( $role ) => is_array( $role )
            && is_array( $role['capabilities'] ?? null ) && !empty( $role['capabilities']['read_private_posts'] ) ) ) ) );
    }


    /**
     * Returns the values of the SEO plugins stored in the post meta of the posts.
     *
     * Yoast SEO and Rank Math store the title, description, social media texts, canonical URL and robots settings
     * of the posts in the post meta, see Meta::SEO_KEYS. Only the values of the active plugins are used because the post
     * meta of deactivated plugins stays but isn't shown by WordPress, see Meta::seoPlugins(). The first value of
     * duplicate meta keys is used like by get_post_meta() of WordPress.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @return array<int|string, array<string, string>> Non-empty values by meta key by post ID
     */
    public function seo( array $postIds ): array
    {
        $result = [];

        if( $postIds === [] ) {
            return [];
        }

        // the primary categories are used by the variables of the SEO plugins like "%%primary_category%%"
        if( ( $keys = $this->seoKeys( [...Meta::SEO_KEYS, ...Meta::PRIMARY_KEYS] ) ) === [] ) {
            return [];
        }

        foreach( $this->firstMeta( $this->postMeta( $postIds ), $keys ) as $id => $values )
        {
            foreach( $values as $key => $value )
            {
                if( is_string( $value ) && trim( $value ) !== '' ) {
                    $result[$id][$key] = trim( $value );
                }
            }
        }

        return $result;
    }


    /**
     * Returns the names of the categories and tags of the posts.
     *
     * The default category like "Uncategorized", which WordPress assigns to posts without category, is left out.
     * Sites without the taxonomy tables return no terms.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @return array<int|string, array<int, string>> Category and tag names by post ID
     */
    public function terms( array $postIds ): array
    {
        if( $postIds === [] || $this->defaultCategory === false ) {
            return [];
        }

        $this->defaultCategory ??= $this->safe( fn() => (int) $this->option( 'default_category' ), false );

        if( $this->defaultCategory === false || ( $rows = $this->termRows( $postIds ) ) === null ) {
            $this->defaultCategory = false;
            return [];
        }

        // the rows are ordered by name, so the categories come before the tags and both are ordered like assigned
        $rows = array_filter( $rows, fn( $data ) => $data['taxonomy'] === 'post_tag' || (int) $data['term_id'] !== $this->defaultCategory );
        usort( $rows, fn( $a, $b ) => [$a['taxonomy'], (int) $a['term_order']] <=> [$b['taxonomy'], (int) $b['term_order']] );
        $result = [];

        foreach( $rows as $data )
        {
            if( ( is_int( $id = $data['object_id'] ?? null ) || is_string( $id ) ) && is_string( $name = $data['name'] ?? null ) && trim( $name ) !== '' ) {
                $result[$id][] = html_entity_decode( trim( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            }
        }

        return array_map( fn( $names ) => array_values( array_unique( $names ) ), $result );
    }


    /**
     * Returns the key of the chunk of posts whose rows are shared, independent of the order of the post IDs.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @return string Sorted post IDs separated by commas
     */
    protected function chunkKey( array $postIds ): string
    {
        sort( $postIds );
        return implode( ',', $postIds );
    }


    /**
     * Returns the categories and tags of the posts ordered by name, terms() and variables() of the same chunk share them.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @return array<int, array<string, mixed>>|null Object ID, taxonomy, term order, term ID and name of the assigned terms
     *  or NULL if the taxonomy tables aren't available
     */
    protected function termRows( array $postIds ): ?array
    {
        $key = $this->chunkKey( $postIds );

        if( ( $this->termRows[0] ?? null ) !== $key )
        {
            $rows = $this->safe( fn() => $this->db->table( $this->prefix . 'term_relationships AS tr' )
                ->join( $this->prefix . 'term_taxonomy AS tt', 'tt.term_taxonomy_id', '=', 'tr.term_taxonomy_id' )
                ->join( $this->prefix . 'terms AS t', 't.term_id', '=', 'tt.term_id' )
                ->whereIn( 'tt.taxonomy', ['category', 'post_tag'] )->whereIn( 'tr.object_id', $postIds )
                ->orderBy( 't.name' )->orderBy( 't.term_id' )
                ->get( ['tr.object_id', 'tt.taxonomy', 'tr.term_order', 't.term_id', 't.name'] ) );

            $this->termRows = [$key, $rows?->map( fn( $row ) => get_object_vars( $row ) )->all()];
        }

        return $this->termRows[1];
    }


    /**
     * Returns if search engines are discouraged from indexing the site by the "blog_public" option.
     *
     * WordPress adds "noindex, nofollow" to all pages if the option is "0", see wp_robots_no_robots().
     */
    public function hidden(): bool
    {
        return $this->safe( fn() => $this->option( 'blog_public' ) === '0', false );
    }


    /**
     * Returns the language code of the site from the "WPLANG" option like get_locale() of WordPress.
     *
     * The option contains the locale like "de_DE" or "de_DE_formal", which is empty for the default "en_US". Sites
     * of a multisite network without own option use the language of the network from the "sitemeta" table.
     *
     * @return string|null Lower case ISO 639 language code like "de" or NULL if the option isn't available
     */
    public function language(): ?string
    {
        $locale = $this->safe( fn() => $this->option( 'WPLANG' ) ?? $this->networkOption( 'WPLANG' ) );

        if( !is_string( $locale ) ) {
            return null;
        }

        return trim( $locale ) === '' ? 'en' : ( preg_match( '/^([a-z]{2,3})(?:[_-]|$)/i', trim( $locale ), $m ) ? strtolower( $m[1] ) : null );
    }


    /**
     * Returns the options of the site used by the templates and default settings of the SEO plugins.
     *
     * @return array{name: string, description: string, dateFormat: string, yoast: array<mixed>, rankMath: array<mixed>, plugins: array<int, string>|null}
     *  Site title and tagline from the "blogname" and "blogdescription" options, the date format from "date_format", the title settings
     *  of Yoast SEO ("wpseo_titles") and Rank Math ("rank-math-options-titles"), empty if the options aren't available, and the active
     *  plugins of the site and the network ("active_plugins" and "active_sitewide_plugins"), NULL if unknown
     */
    public function site(): array
    {
        $options = $this->safe( fn() => $this->options( ['blogname', 'blogdescription', 'date_format', 'wpseo_titles', 'rank-math-options-titles'] ), [] );

        $text = fn( string $name ) => is_string( $value = $options[$name] ?? null ) ? html_entity_decode( trim( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';

        return [
            'name' => $text( 'blogname' ),
            'description' => $text( 'blogdescription' ),
            'dateFormat' => $text( 'date_format' ),
            'yoast' => Database::unserializeArray( $options['wpseo_titles'] ?? null ),
            'rankMath' => Database::unserializeArray( $options['rank-math-options-titles'] ?? null ),
            'plugins' => $this->plugins(),
        ];
    }


    /**
     * Returns the active plugins of the site and the network.
     *
     * @return array<int, string>|null Plugin files from the "active_plugins" and "active_sitewide_plugins" options or NULL if unknown
     */
    protected function plugins(): ?array
    {
        if( $this->plugins === null )
        {
            $value = $this->safe( fn() => $this->option( 'active_plugins' ) );
            $this->plugins = $value !== null ? array_values( array_filter( Database::unserializeArray( $value ), 'is_string' ) ) : false;

            // plugins activated for all sites of a multisite network are the keys of the "active_sitewide_plugins" network option
            // single sites have no network options
            if( $this->plugins !== false ) {
                $network = $this->safe( fn() => $this->networkOption( 'active_sitewide_plugins' ) );
                $this->plugins = [...$this->plugins, ...array_filter( array_keys( Database::unserializeArray( $network ) ), 'is_string' )];
            }
        }

        return $this->plugins ?: ( $this->plugins === false ? null : [] );
    }


    /**
     * Returns the post meta keys of the active SEO plugins.
     *
     * @param array<int, string> $keys Post meta keys of Yoast SEO starting with "_yoast" and of Rank Math
     * @return array<int, string> Keys of the active plugins
     */
    protected function seoKeys( array $keys ): array
    {
        $active = Meta::seoPlugins( $this->plugins() );
        return array_values( array_filter( $keys, fn( $key ) => in_array( str_starts_with( $key, '_yoast' ) ? 'yoast' : 'rankMath', $active, true ) ) );
    }


    /**
     * Returns the values of the posts used by the variables of the SEO plugins like "%%category%%" or "%%name%%".
     *
     * Categories and tags are ordered by name like get_the_terms() returns them, the default category isn't left out.
     * Values which aren't available, e.g. if the taxonomy or users tables are missing, are left out.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @return array<int|string, array{categories?: array<int, string>, tags?: array<int, string>, author?: string, modified?: string}>
     *  Category names by term ID, tag names, display name of the author and local modification date by post ID
     */
    public function variables( array $postIds ): array
    {
        if( $postIds === [] ) {
            return [];
        }

        $result = [];

        // sites without the taxonomy tables have no categories and tags
        if( ( $rows = $this->termRows( $postIds ) ) !== null )
        {
            foreach( $postIds as $id ) {
                $result[$id] = ['categories' => [], 'tags' => []];
            }

            foreach( $rows as $data )
            {
                if( ( is_int( $id = $data['object_id'] ?? null ) || is_string( $id ) ) && isset( $result[$id] ) && is_numeric( $data['term_id'] ?? null )
                    && is_string( $name = $data['name'] ?? null ) && ( $name = html_entity_decode( trim( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) !== '' )
                {
                    if( ( $data['taxonomy'] ?? null ) === 'category' ) {
                        $result[$id]['categories'][(int) $data['term_id']] = $name;
                    } elseif( !in_array( $name, $result[$id]['tags'], true ) ) {
                        $result[$id]['tags'][] = $name;
                    }
                }
            }
        }

        $posts = $this->prefix . 'posts';

        $rows = $this->safe( fn() => $this->db->table( $posts )->leftJoin( $this->users() . ' AS u', 'u.ID', '=', $posts . '.post_author' )
            ->whereIn( $posts . '.ID', $postIds )->get( [$posts . '.ID', $posts . '.post_modified', 'u.display_name'] ), [] );

        foreach( $rows as $row )
        {
            $data = get_object_vars( $row );

            if( !is_int( $id = $data['ID'] ?? null ) && !is_string( $id ) ) {
                continue;
            }

            if( is_string( $name = $data['display_name'] ?? null ) && ( $name = html_entity_decode( trim( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) !== '' ) {
                $result[$id]['author'] = $name;
            }

            if( is_string( $modified = $data['post_modified'] ?? null ) && ( $modified = Date::first( [$modified] ) ) ) {
                $result[$id]['modified'] = $modified;
            }
        }

        return $result;
    }


    /**
     * Returns the category paths of the imported posts used by permalinks with "%category%".
     *
     * Like get_permalink(), the category with the lowest ID is used, or the primary category of Yoast SEO and Rank
     * Math if set and the plugin is active (the "post_link_category" filter of the plugins), prefixed by the slugs of
     * its parent categories.
     * Posts without category use the slug of the default category only, without the slugs of its parents.
     *
     * @return array<int|string, string>|null Decoded category paths like "news/local" by post ID or NULL if the taxonomy tables aren't available
     */
    public function categoryPaths(): ?array
    {
        $rows = $this->safe( fn() => [
            $this->db->table( $this->prefix . 'term_taxonomy AS tt' )
                ->join( $this->prefix . 'terms AS t', 't.term_id', '=', 'tt.term_id' )
                ->where( 'tt.taxonomy', 'category' )->get( ['t.term_id', 't.slug', 'tt.parent'] ),
            $this->db->table( $this->prefix . 'term_relationships AS tr' )
                ->join( $this->prefix . 'term_taxonomy AS tt', 'tt.term_taxonomy_id', '=', 'tr.term_taxonomy_id' )
                ->where( 'tt.taxonomy', 'category' )->whereIn( 'tr.object_id', $this->posts()->reorder()->select( 'ID' ) )
                ->orderBy( 'tt.term_id' )->get( ['tr.object_id', 'tt.term_id'] ),
            (int) $this->option( 'default_category' ),
        ] );

        if( $rows === null ) {
            return null;
        }

        [$categories, $relations, $default] = $rows;

        $tree = [];

        foreach( $categories as $row )
        {
            $data = get_object_vars( $row );

            if( is_numeric( $data['term_id'] ?? null ) && is_string( $data['slug'] ?? null ) ) {
                $tree[(int) $data['term_id']] = ['slug' => Links::slug( $data['slug'] ), 'parent' => is_numeric( $data['parent'] ?? null ) ? (int) $data['parent'] : 0];
            }
        }

        $postCats = $members = [];

        foreach( $relations as $row )
        {
            $data = get_object_vars( $row );

            if( ( is_int( $id = $data['object_id'] ?? null ) || is_string( $id ) ) && is_numeric( $data['term_id'] ?? null ) ) {
                $postCats[$id] ??= (int) $data['term_id'];
                $members[$id][(int) $data['term_id']] = true;
            }
        }

        // the primary categories are only used by the active plugins
        $primary = ( $keys = $this->seoKeys( Meta::PRIMARY_KEYS ) ) ? $this->db->table( $this->prefix . 'postmeta' )->whereIn( 'meta_key', $keys )
            ->whereIn( 'post_id', $this->posts()->reorder()->select( 'ID' ) )->orderBy( 'meta_id' )->get( ['post_id', 'meta_key', 'meta_value'] ) : collect();
        $values = [];

        // like by get_post_meta(), the first value of a key is used if there are several ones
        foreach( $primary as $row )
        {
            $data = get_object_vars( $row );

            if( ( is_int( $id = $data['post_id'] ?? null ) || is_string( $id ) ) && is_string( $key = $data['meta_key'] ?? null ) ) {
                $values[$id][$key] ??= $data['meta_value'] ?? null;
            }
        }

        // Yoast SEO is ordered before Rank Math, so its primary category wins if both are set, and the primary
        // category is only used if it's a category of the post like the SEO plugins do
        foreach( $values as $id => $list )
        {
            foreach( $keys as $key )
            {
                if( is_numeric( $value = $list[$key] ?? null ) && isset( $tree[(int) $value], $members[$id][(int) $value] ) )
                {
                    $postCats[$id] = (int) $value;
                    break;
                }
            }
        }

        $paths = [];

        foreach( $this->posts()->reorder()->pluck( 'ID' ) as $id )
        {
            $slugs = [];

            // posts without category use the slug of the default category only, without its parents like get_permalink()
            if( !isset( $postCats[$id] ) )
            {
                if( isset( $tree[$default] ) ) {
                    $paths[$id] = $tree[$default]['slug'];
                }
                continue;
            }

            // the parents are limited to the number of categories in case of loops
            for( $i = 0, $termId = $postCats[$id]; isset( $tree[$termId] ) && $i <= count( $tree ); $i++, $termId = $tree[$termId]['parent'] ) {
                array_unshift( $slugs, $tree[$termId]['slug'] );
            }

            if( $slugs ) {
                $paths[$id] = implode( '/', $slugs );
            }
        }

        return $paths;
    }


    /**
     * Returns the author slugs of the imported posts used by permalinks with "%author%".
     *
     * The users table of multisite networks is shared by all sites, so it has the prefix of the network.
     *
     * @return array<int|string, string>|null Decoded "user_nicename" of the authors by post ID or NULL if the users table isn't available
     */
    public function authors(): ?array
    {
        $rows = $this->safe( fn() => $this->posts()->reorder()->join( $this->users() . ' AS u', 'u.ID', '=', $this->prefix . 'posts.post_author' )
            ->get( [$this->prefix . 'posts.ID', 'u.user_nicename'] ) );

        if( $rows === null ) {
            return null;
        }

        $authors = [];

        foreach( $rows as $row )
        {
            $data = get_object_vars( $row );

            if( ( is_int( $id = $data['ID'] ?? null ) || is_string( $id ) ) && is_string( $name = $data['user_nicename'] ?? null ) && $name !== '' ) {
                $authors[$id] = Links::slug( $name );
            }
        }

        return $authors;
    }


    /**
     * Returns the former dates of the posts whose date was changed.
     *
     * WordPress stores them in the "_wp_old_date" post meta and redirects permalinks with the former date, see
     * wp_check_for_changed_dates() and _find_post_by_old_date().
     *
     * @return array<int|string, array<int, string>> Former dates like "2026-01-15" by post ID
     */
    public function oldDates(): array
    {
        if( $this->oldDates !== null ) {
            return $this->oldDates;
        }

        // the former dates are in the order of their meta IDs like the ones fetched by oldSlugs()
        $rows = $this->db->table( $this->prefix . 'postmeta' )->where( 'meta_key', '_wp_old_date' )
            ->whereIn( 'post_id', $this->posts()->reorder()->select( 'ID' ) )->orderBy( 'meta_id' )->get( ['post_id', 'meta_value'] );

        return $this->oldDates = $this->dates( $rows->map( fn( $row ) => get_object_vars( $row ) )->all() );
    }


    /**
     * Returns the valid former dates of the posts.
     *
     * @param array<int, array<string, mixed>> $rows Post meta rows with post ID and meta value
     * @return array<int|string, array<int, string>> Former dates like "2026-01-15" by post ID
     */
    protected function dates( array $rows ): array
    {
        $dates = [];

        foreach( $rows as $data )
        {

            if( is_string( $date = $data['meta_value'] ?? null ) && preg_match( '/^[1-9]\d{3}-\d{2}-\d{2}$/', trim( $date ) ) && ( is_int( $id = $data['post_id'] ?? null ) || is_string( $id ) ) ) {
                $dates[$id][] = trim( $date );
            }
        }

        return array_map( fn( $list ) => array_values( array_unique( $list ) ), $dates );
    }


    /**
     * Returns the permalink settings of the site, the links of the posts and archives use them.
     *
     * @return array{structure: string, bases: array<int, string>} Permalink structure of the posts like "/%year%/%postname%/"
     *  and the paths of the category and tag archives, empty if the options aren't available or not set
     */
    public function permalinks(): array
    {
        $options = $this->safe( fn() => $this->options( ['permalink_structure', 'category_base', 'tag_base'] ), [] );
        $value = fn( string $name ) => is_string( $value = $options[$name] ?? null ) ? trim( $value ) : '';
        return ['structure' => $value( 'permalink_structure' ), 'bases' => [$value( 'category_base' ), $value( 'tag_base' )]];
    }


    /**
     * Validates a WordPress post database row.
     *
     * @return WpPost
     */
    public function post( object $post ): object
    {
        $data = get_object_vars( $post );
        $id = $data['ID'] ?? null;
        $name = $data['post_name'] ?? null;
        $title = $data['post_title'] ?? null;
        $excerpt = $data['post_excerpt'] ?? null;
        $content = $data['post_content'] ?? null;
        $dateGmt = $data['post_date_gmt'] ?? null;
        $date = $data['post_date'] ?? null;
        $modified = $data['post_modified_gmt'] ?? null;
        $password = $data['post_password'] ?? '';
        $status = $data['post_status'] ?? 'publish';

        if( is_string( $id ) && ctype_digit( $id ) ) {
            $id = filter_var( $id, FILTER_VALIDATE_INT );
        }

        if( !is_int( $id ) || !is_string( $name ) || !is_string( $title ) || !is_string( $excerpt )
            || !is_string( $content ) || !( is_string( $dateGmt ) || $dateGmt === null ) || !is_string( $date )
            || !( is_string( $modified ) || $modified === null ) || !is_string( $password ) || !is_string( $status ) ) {
            throw new \UnexpectedValueException( 'Invalid WordPress post row.' );
        }

        return (object) [
            'ID' => $id,
            'post_name' => $name,
            'post_title' => $title,
            'post_excerpt' => $excerpt,
            'post_content' => $content,
            'post_date_gmt' => $dateGmt,
            'post_date' => $date,
            'post_modified_gmt' => $modified,
            'post_password' => $password,
            'post_status' => $status,
        ];
    }


    /**
     * Returns the former slugs of the imported posts, WordPress redirects them to the current URL of the post.
     *
     * WordPress remembers the slug in the "_wp_old_slug" post meta when the slug of a published post changes,
     * see wp_check_for_changed_slugs(), and redirects requests for it by wp_old_slug_redirect().
     *
     * @return array<int|string, array<int, string>> Former slugs by post ID
     */
    public function oldSlugs(): array
    {
        $slugs = $dates = [];
        // the former dates are fetched together for oldDates() because they are used for the redirects of the former slugs
        $rows = $this->db->table( $this->prefix . 'postmeta' )->whereIn( 'meta_key', ['_wp_old_slug', '_wp_old_date'] )
            ->whereIn( 'post_id', $this->posts()->reorder()->select( 'ID' ) )
            ->orderBy( 'meta_id' )->get( ['post_id', 'meta_key', 'meta_value'] );

        foreach( $rows as $row )
        {
            $data = get_object_vars( $row );

            if( ( $data['meta_key'] ?? null ) === '_wp_old_date' ) {
                $dates[] = $data;
            } elseif( is_string( $slug = $data['meta_value'] ?? null ) && trim( $slug ) !== '' && ( is_int( $id = $data['post_id'] ?? null ) || is_string( $id ) ) ) {
                $slugs[$id][] = trim( $slug );
            }
        }

        $this->oldDates = $this->dates( $dates );

        return $slugs;
    }


    /**
     * Returns the IDs of the posts using reusable blocks (synced patterns) changed since the given time.
     *
     * WordPress shows the current content of the reusable blocks in all posts using them, but changing a
     * reusable block doesn't change the modification date of the posts. Reusable blocks used by changed
     * reusable blocks are changed too. Trashing a reusable block changes its modification date too.
     *
     * The posts are only searched if a reusable block has been changed since, because the search reads the
     * content of all posts using reusable blocks. Posts and reusable blocks referring to missing reusable blocks
     * are changed too then because their imported content can still contain a deleted reusable block. Reusable
     * blocks which have been deleted permanently without being trashed before leave no trace, so their removal
     * isn't detected if no other reusable block has been changed since and needs an import without --since.
     *
     * @param int $since Timestamp of the --since option
     * @return array<int|string, bool> Post IDs as keys
     */
    public function patternPosts( int $since ): array
    {
        // the attributes can contain nested objects and the IDs can be strings like by Blocks::reusable()
        $refs = function( string $content ): array {
            preg_match_all( '/<!--\s*wp:(?:core\/)?block\s+(' . Blocks::ATTRS . ')\s*\/?-->/s', $content, $matches );
            return array_filter( array_map( Blocks::ref( ... ), $matches[1] ) );
        };
        $changed = $users = $blocks = [];

        // only the references between the reusable blocks are kept, not their content
        foreach( $this->db->table( $this->prefix . 'posts' )->where( 'post_type', 'wp_block' )
            ->select( ['ID', 'post_content', 'post_modified_gmt'] )->lazyById( static::PATTERN_CHUNK_SIZE, 'ID' ) as $block )
        {
            $data = get_object_vars( $block );
            $blocks[$id = (int) $data['ID']] = true;

            if( Date::timestamp( $data['post_modified_gmt'] ?? null, true ) >= $since ) {
                $changed[$id] = $id;
            }

            foreach( $refs( (string) $data['post_content'] ) as $ref ) {
                $users[$ref][$id] = $id;
            }
        }

        // without changed reusable blocks, no post content needs to be searched
        if( $changed === [] ) {
            return [];
        }

        // reusable blocks using missing ones are changed too
        foreach( array_diff_key( $users, $blocks ) as $ids ) {
            $changed += $ids;
        }

        // reusable blocks using changed ones are changed too
        for( $queue = array_values( $changed ); $queue; )
        {
            foreach( $users[array_pop( $queue )] ?? [] as $id )
            {
                if( !isset( $changed[$id] ) ) {
                    $queue[] = $changed[$id] = $id;
                }
            }
        }

        $posts = [];

        // all posts using reusable blocks are searched at once because references to missing blocks can't be searched for
        // and whitespace is allowed after the colon like by the pattern of $refs, which filters the found posts
        foreach( $this->posts()->reorder()->where( 'post_content', 'like', '%"ref":%' )->select( ['ID', 'post_content'] )
            ->lazyById( static::PATTERN_CHUNK_SIZE, 'ID' ) as $row )
        {
            $data = get_object_vars( $row );

            foreach( $refs( (string) $data['post_content'] ) as $ref )
            {
                if( isset( $changed[$ref] ) || !isset( $blocks[$ref] ) ) {
                    $posts[$data['ID']] = true;
                    break;
                }
            }
        }

        return $posts;
    }


    /**
     * Fetches the attachment IDs of the featured images (post thumbnails) of the posts.
     *
     * @param array<int, int> $postIds IDs of the posts of one chunk
     * @return array<int|string, int|string> Attachment IDs by post ID
     */
    public function thumbnails( array $postIds ): array
    {
        // like get_post_thumbnail_id() of WordPress, posts whose first value is NULL have no featured image
        return $postIds !== [] ? array_filter( $this->metaValues( $postIds, '_thumbnail_id' ), fn( $id ) => is_int( $id ) || is_string( $id ) ) : [];
    }


    /**
     * Returns the values of the post meta key of the posts, the first value is used if a post has several ones like by get_post_meta() of WordPress.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @param string $key Post meta key fetched by postMeta()
     * @return array<int|string, mixed> Meta values by post ID
     */
    protected function metaValues( array $postIds, string $key ): array
    {
        return array_map( fn( array $values ) => $values[$key], $this->firstMeta( $this->postMeta( $postIds ), [$key] ) );
    }


    /**
     * Returns the first value of the meta keys by post ID like get_post_meta() of WordPress with $single = true.
     *
     * The first value of duplicate meta keys is used even if it's empty or NULL.
     *
     * @param iterable<int, array<string, mixed>> $rows Post meta rows with post ID, meta key and value ordered by meta ID
     * @param array<int, string> $keys Meta keys whose values are returned
     * @return array<int|string, array<string, mixed>> Meta values by meta key by post ID
     */
    protected function firstMeta( iterable $rows, array $keys ): array
    {
        $values = [];
        $keys = array_flip( $keys );

        foreach( $rows as $data )
        {
            if( ( is_int( $id = $data['post_id'] ?? null ) || is_string( $id ) ) && is_string( $key = $data['meta_key'] ?? null )
                && isset( $keys[$key] ) && !array_key_exists( $key, $values[$id] ?? [] )
            ) {
                $values[$id][$key] = $data['meta_value'] ?? null;
            }
        }

        return $values;
    }


    /**
     * Returns the post meta rows of the featured images, footnotes and SEO plugins, footnotes(), seo() and thumbnails() of the same chunk share them.
     *
     * @param array<int, int|string> $postIds IDs of the posts of one chunk
     * @return array<int, array<string, mixed>> Post ID, meta key and value of the post meta
     */
    protected function postMeta( array $postIds ): array
    {
        $key = $this->chunkKey( $postIds );

        if( ( $this->postMeta[0] ?? null ) !== $key )
        {
            // the primary categories are used by the variables of the SEO plugins like "%%primary_category%%"
            $keys = ['_thumbnail_id', 'footnotes', ...$this->seoKeys( [...Meta::SEO_KEYS, ...Meta::PRIMARY_KEYS] )];
            $rows = $postIds !== [] ? $this->db->table( $this->prefix . 'postmeta' )->whereIn( 'meta_key', $keys )->whereIn( 'post_id', $postIds )
                ->orderBy( 'meta_id' )->get( ['post_id', 'meta_key', 'meta_value'] )->map( fn( $row ) => get_object_vars( $row ) )->all() : [];

            $this->postMeta = [$key, $rows];
        }

        return $this->postMeta[1];
    }


    /**
     * Validates a WordPress attachment database row.
     *
     * @return array{guid: string, title: string, mime: string, url: string, alt: string, modified: string}
     */
    protected function attachment( object $attachment ): array
    {
        $data = get_object_vars( $attachment );
        $guid = $data['guid'] ?? null;
        $title = $data['post_title'] ?? null;
        $mime = $data['post_mime_type'] ?? null;
        $file = $data['attached_file'] ?? null;
        $alt = $data['alt'] ?? null;

        if( !is_string( $guid ) || !is_string( $title ) || !is_string( $mime ) || !( is_string( $file ) || $file === null ) || !( is_string( $alt ) || $alt === null ) ) {
            throw new \UnexpectedValueException( 'Invalid WordPress attachment row.' );
        }

        $modified = $data['post_modified_gmt'] ?? null;

        return ['guid' => $guid, 'title' => $title, 'mime' => $mime, 'url' => $this->attachedUrl( $guid, (string) $file ), 'alt' => trim( (string) $alt ),
            'modified' => is_scalar( $modified ) ? (string) $modified : ''];
    }


    /**
     * Returns the URL of the attachment file like wp_get_attachment_url() of WordPress.
     *
     * The file is relative to the uploads directory whose base URL is taken from the "upload_url_path",
     * "upload_path" and "siteurl" options. The guid isn't updated if the site moves to another domain,
     * so it's only used if the options aren't available.
     *
     * @param string $guid URL of the attachment at the time of the upload
     * @param string $file Value of the "_wp_attached_file" post meta like "2026/01/photo-scaled.jpg"
     */
    protected function attachedUrl( string $guid, string $file ): string
    {
        if( ( $file = trim( $file ) ) === '' ) {
            return $guid;
        }

        if( preg_match( '#^https?://#i', $file ) ) {
            return $file;
        }

        // very old attachments contain the absolute path of the file on the server
        $file = (string) preg_replace( '#^.*?/wp-content/uploads/#i', '', '/' . ltrim( $file, '/' ) );
        $file = ltrim( $file, '/' );

        if( ( $base = $this->uploads() ) !== null ) {
            return $base . '/' . $file;
        }

        $path = (string) parse_url( $guid, PHP_URL_PATH );

        if( $path !== '' && ( rawurldecode( $path ) === '/' . $file || str_ends_with( rawurldecode( $path ), '/' . $file ) ) ) {
            return $guid;
        }

        if( preg_match( '#^(https?://[^?\#]*?/wp-content/uploads(?:/sites/\d+)?)/#i', $guid, $m ) ) {
            return $m[1] . '/' . $file;
        }

        return $guid;
    }


    /**
     * Returns the base URL of the uploads from the WordPress options like wp_upload_dir().
     *
     * Sites of a multisite network use the "sites/<blog ID>" subdirectory or the "files" URL of networks with
     * ms-files rewriting. The UPLOADS and WP_CONTENT_URL constants of wp-config.php aren't available.
     *
     * @return string|null Base URL without trailing slash or NULL if the options aren't available
     */
    public function uploads(): ?string
    {
        if( $this->uploads !== false ) {
            return $this->uploads;
        }

        if( ( $options = $this->safe( fn() => $this->options( ['siteurl', 'upload_path', 'upload_url_path'] ) ) ) === null ) {
            return $this->uploads = null;
        }

        $options = array_map( fn( $value ) => is_string( $value ) ? trim( $value ) : '', $options );

        $site = rtrim( $options['siteurl'], '/' );
        $network = $this->network();

        if( $network === 'files' ) {
            return $this->uploads = $site !== '' ? $site . '/files' : null;
        }

        if( ( $url = $options['upload_url_path'] ) !== '' ) {
            return $this->uploads = rtrim( $url, '/' ) . $network;
        }

        if( $site === '' ) {
            return $this->uploads = null;
        }

        // absolute upload paths are only known if they are the default uploads directory of the WordPress installation
        $path = $options['upload_path'];

        if( str_starts_with( $path, '/' ) || preg_match( '#^[a-z]:[\\\\/]#i', $path ) )
        {
            if( !preg_match( '#[\\\\/]wp-content[\\\\/]uploads[\\\\/]?$#i', $path ) ) {
                return $this->uploads = null;
            }
            $path = '';
        }

        return $this->uploads = $site . '/' . trim( $path ?: 'wp-content/uploads', '/' ) . $network;
    }


    /**
     * Returns the uploads subdirectory of the site if the tables belong to a site of a multisite network.
     *
     * @return string "/sites/<blog ID>" for sites except the main site, "files" for networks with ms-files rewriting or empty
     */
    protected function network(): string
    {
        $blogId = $this->networkPrefix()[1];

        // the tables of the sites except the main site have the blog ID appended to the prefix of the network
        if( $blogId < 2 ) {
            return '';
        }

        return !empty( $this->safe( fn() => $this->networkOption( 'ms_files_rewriting' ) ) ) ? 'files' : '/sites/' . $blogId;
    }


    /**
     * Returns the validated URL of a WordPress attachment database row.
     */
    protected function guid( object $attachment ): string
    {
        $guid = get_object_vars( $attachment )['guid'] ?? null;

        if( !is_string( $guid ) ) {
            throw new \UnexpectedValueException( 'Invalid WordPress attachment row.' );
        }

        return $guid;
    }


    /**
     * Returns the validated ID of a WordPress attachment database row.
     */
    protected function id( object $attachment ): int|string
    {
        $id = get_object_vars( $attachment )['ID'] ?? null;

        if( !( is_int( $id ) || is_string( $id ) ) ) {
            throw new \UnexpectedValueException( 'Invalid WordPress attachment row.' );
        }

        return $id;
    }


    /**
     * Returns the query for the audio and video attachments.
     */
    protected function mediaQuery(): Builder
    {
        return $this->db->table( $this->prefix . 'posts' )
            ->where( 'post_type', 'attachment' )
            ->where( fn( $query ) => $query->where( 'post_mime_type', 'like', 'audio/%' )->orWhere( 'post_mime_type', 'like', 'video/%' ) );
    }


    /**
     * Returns the query for the image attachments.
     */
    protected function imageQuery(): Builder
    {
        return $this->db->table( $this->prefix . 'posts' )
            ->where( 'post_type', 'attachment' )
            ->whereIn( 'post_mime_type', ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/svg+xml'] );
    }


    /**
     * Adds the texts to the post rows, the texts of the rows which aren't required are empty.
     *
     * @param array<int, \stdClass> $rows Post rows without texts
     * @param (\Closure(object): bool)|null $required Returns TRUE for the post rows whose texts are required or NULL for all rows
     */
    public function texts( array $rows, ?\Closure $required = null ): void
    {
        $ids = array_map( fn( $row ) => get_object_vars( $row )['ID'] ?? null, $required ? array_filter( $rows, $required ) : $rows );
        $texts = $ids ? $this->db->table( $this->prefix . 'posts' )->whereIn( 'ID', array_values( $ids ) )->get( ['ID', ...self::TEXT_COLUMNS] )->keyBy( 'ID' ) : null;

        foreach( $rows as $row )
        {
            $text = get_object_vars( $texts?->get( get_object_vars( $row )['ID'] ?? '' ) ?? new \stdClass );

            foreach( self::TEXT_COLUMNS as $column ) {
                $row->{$column} = $text[$column] ?? '';
            }
        }
    }


    /**
     * Returns the value of the WordPress option, see options().
     *
     * @param string $name Option name
     * @return mixed Option value or NULL if the option doesn't exist
     * @throws \Illuminate\Database\QueryException If the options table isn't available
     */
    protected function option( string $name ): mixed
    {
        return $this->options( [$name] )[$name];
    }


    /**
     * Returns the values of the WordPress options, each option is fetched only once.
     *
     * All options used by the import are fetched together with the first requested ones.
     *
     * @param array<int, string> $names Option names
     * @return array<string, mixed> Option values by name in the order of the names, NULL for missing options
     * @throws \Illuminate\Database\QueryException If the options table isn't available
     */
    protected function options( array $names ): array
    {
        if( ( $missing = array_values( array_diff( $names, array_keys( $this->options ) ) ) ) !== [] )
        {
            $missing = array_values( array_unique( array_merge( $missing, array_diff( [...self::OPTIONS, $this->prefix . 'user_roles'], array_keys( $this->options ) ) ) ) );

            $this->options += $this->db->table( $this->prefix . 'options' )->whereIn( 'option_name', $missing )
                ->pluck( 'option_value', 'option_name' )->all() + array_fill_keys( $missing, null );
        }

        return array_combine( $names, array_map( fn( $name ) => $this->options[$name], $names ) );
    }


    /**
     * Returns the name of the users table, which is shared by all sites of multisite networks and has the prefix of the network.
     */
    protected function users(): string
    {
        return $this->networkPrefix()[0] . 'users';
    }


    /**
     * Returns the table prefix of the multisite network and the blog ID if the tables belong to a site of a network.
     *
     * The tables of the sites have the blog ID appended to the prefix of the network like "wp_2_". Prefixes of
     * single sites like "site_2024_" can end in digits too, so the blog must exist in the "blogs" table of the network.
     *
     * @return array{0: string, 1: int} Prefix of the network and blog ID or the table prefix and 0 if it contains no blog ID
     */
    protected function networkPrefix(): array
    {
        if( $this->networkPrefix === null )
        {
            $this->networkPrefix = preg_match( '/^(.*_)(\d+)_$/', $this->prefix, $m ) && (int) $m[2] > 1
                && $this->safe( fn() => $this->db->table( $m[1] . 'blogs' )->where( 'blog_id', (int) $m[2] )->exists(), false )
                ? [$m[1], (int) $m[2]] : [$this->prefix, 0];
        }

        return $this->networkPrefix;
    }


    /**
     * Returns the value of the network option from the "sitemeta" table of multisite networks.
     *
     * @throws \Illuminate\Database\QueryException If the table isn't available, e.g. for single sites
     */
    protected function networkOption( string $name ): mixed
    {
        return $this->db->table( $this->networkPrefix()[0] . 'sitemeta' )->where( 'meta_key', $name )->value( 'meta_value' );
    }


    /**
     * Returns the result of the query or the default value if the tables or columns of the query aren't available.
     *
     * @template T
     * @template D
     * @param \Closure(): T $fn Function running the query
     * @param D $default Value returned if a table or column of the query doesn't exist
     * @return T|D
     * @throws \Illuminate\Database\QueryException For all other database errors, e.g. lost connections
     */
    protected function safe( \Closure $fn, mixed $default = null ): mixed
    {
        try {
            return $fn();
        } catch( \Illuminate\Database\QueryException $e ) {
            if( Database::missing( $e ) ) {
                return $default;
            }

            throw $e;
        }
    }


    /**
     * Returns the query for the imported posts ordered by date and ID for posts of the same date.
     */
    protected function posts(): Builder
    {
        return $this->db->table( $this->prefix . 'posts' )
            ->where( 'post_type', 'post' )
            ->whereIn( 'post_status', static::STATUSES )
            ->orderBy( 'post_date', 'asc' )
            ->orderBy( 'ID', 'asc' );
    }
}
