<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Commands;
use Aimeos\Cms\Concerns\PendingVersions;
use Aimeos\Cms\Concerns\WordPress\Access;
use Aimeos\Cms\Concerns\WordPress\Redirects;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Date;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Markdown;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Import\Tags;
use Aimeos\Cms\Import\WordPress;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


/**
 * @phpstan-import-type WpPost from WordPress\Reader
 */
class WpImport extends Commands
{
    use Access;
    use PendingVersions;
    use Redirects;

    /** Columns of the pages of unchanged posts which are only moved below the blog page by keepPage() */
    protected const KEEP_COLUMNS = ['id', 'variant_id', 'parent_id', 'tenant_id', 'lang', 'domain', 'path', 'editor', 'to', 'status', 'deleted_at'];

    /** Why the pages of previous imports are disabled, see Vanished */
    protected const VANISHED_REASON = "its WordPress post isn't imported any more, e.g. it was deleted, trashed or unpublished, or the post has no such former slug or permalink";

    /** Source records whose pages are disabled in plural, see Vanished */
    protected const VANISHED_SOURCE = 'WordPress posts';

    /**
     * Command name
     */
    protected $signature = 'cms:wp-import
        {--connection=wordpress : Database connection name for the WordPress database}
        {--prefix=wp_ : Prefix of the WordPress tables ($table_prefix in wp-config.php, e.g. wp_2_ for multisite blogs)}
        {--domain= : Domain name for the imported pages}
        {--lang= : Language code for the imported pages, the language of the WordPress site by default}
        {--tenant= : Tenant ID for multi-tenant setups}
        {--blog-path=blog : Path of the parent blog page}
        {--blog-name=Blog : Name of the parent blog page}
        {--type=blog : Page type for imported pages (blog, docs, page, ...)}
        {--theme= : Pagible theme name applied to imported pages}
        {--media-url=* : Media base URL; repeatable, first value replaces wp-content/uploads paths}
        {--editor=wp-import : Editor name for imported records}
        {--role=* : WordPress role imported as page access value of private posts with another name (e.g. --role=editor:staff)}
        {--index : Import the pages as indexable even if search engines are discouraged from indexing the WordPress site}
        {--since= : Only import the posts changed since the date (e.g. 2026-01-31), the pages of the others are kept as imported before}
        {--dry-run : Show what would be imported without making changes}';

    /**
     * Command description
     */
    protected $description = 'Imports WordPress posts into Pagible CMS blog article pages';

    protected bool $keepPages = false;
    protected bool $replacesRedirects = true;
    protected string $type;
    protected string $theme;
    /** @var array<string, PageView|null> Existing pages of the posts in the current chunk by path */
    protected array $postPages = [];
    /** @var array<int|string, string> Contents of the posts in the current chunk with the reusable blocks replaced by post ID */
    protected array $contents = [];
    /** @var array<int|string, array<string, string>> Footnotes of the posts in the current chunk by post ID */
    protected array $footnotes = [];
    /** @var array<int|string, array<string, string>> Values of the SEO plugins of the posts in the current chunk by post ID */
    protected array $seo = [];
    /** @var array<int|string, array<int, string>> Category and tag names of the posts in the current chunk by post ID */
    protected array $terms = [];
    /** @var array<int|string, array{categories?: array<int, string>, tags?: array<int, string>, author?: string, modified?: string}> Values of the posts in the current chunk for the variables of the SEO plugins by post ID */
    protected array $variables = [];
    /** TRUE if search engines are discouraged from indexing the WordPress site */
    protected bool $noindex = false;
    protected ?WordPress\Meta $meta = null;
    protected ?WordPress\Html $wordpress = null;
    protected ?WordPress\Links $links = null;
    /** @var array<int|string, string>|null URL paths of the pages by post ID of all imported posts */
    protected ?array $paths = null;
    /** @var array<int|string, object{post_name: string, post_title: string, post_date: string}>|null Slugs, titles and dates of all imported posts by post ID */
    protected ?array $names = null;
    /** ID of the blog page the posts are imported below */
    protected ?string $blogId = null;
    /** @var array<string, string|null> URLs of the files created by importFile() or looked up by fileUrl() by file ID, NULL if the file doesn't exist */
    protected array $fileUrls = [];
    protected WordPress\Media $media;
    protected WordPress\Reader $reader;


    /**
     * Execute command
     */
    public function handle(): int
    {
        $this->type = $this->stringOption( 'type' );
        $this->theme = $this->stringOption( 'theme' );

        if( !$this->init( 'WordPress', 'WP' ) || !$this->sinceOption() || ( $roles = $this->roleOption( 'WordPress' ) ) === null ) {
            return self::FAILURE;
        }

        $this->roles = $roles;
        $this->fileUrls = [];
        $this->links = $this->paths = $this->blogId = null;
        $this->resetVersions();
        $this->privateAccess = $this->names = $this->redirects = $this->meta = null;

        $this->reader = new WordPress\Reader( DB::connection( $this->connection ), $this->stringOption( 'prefix' ) );

        // the language of the site is used unless the pages are imported in another language
        if( $this->lang === '' )
        {
            $this->lang = $this->reader->language() ?? 'en';
            $this->info( "Importing the pages in the language \"{$this->lang}\" of the WordPress site (\"WPLANG\" option), use --lang to change it." );
        }

        $postCount = $this->reader->count();
        $this->noindex = !$this->option( 'index' ) && $this->reader->hidden();

        // staging copies of WordPress sites often discourage search engines, so it's easily overlooked
        if( $this->noindex ) {
            $this->warn( 'Search engines are discouraged from indexing the WordPress site ("blog_public" option), so all pages are imported with "noindex, nofollow". Use --index to import them as indexable.' );
        }

        if( $postCount === 0 ) {
            $this->warn( 'No published, scheduled or private WordPress posts found.' );
            return self::SUCCESS;
        }

        $this->info( "Found {$postCount} published, scheduled or private WordPress posts." );

        if( $this->option( 'dry-run' ) ) {
            $this->printDryRun();
            return self::SUCCESS;
        }

        // files below the uploads URL of the WordPress options are downloaded too, e.g. if "upload_url_path" is set,
        // but the uploads of other WordPress sites at other hosts are hotlinked images and aren't downloaded
        $this->media = ( new WordPress\Media( (array) $this->option( 'media-url' ),
            fn( string $mime, string $name, string $path, bool $download = false ) => Utils::isValidUrl( $path, strict: false ) ? $this->importFile( $mime, $name, $path, $download ) : null,
            $this->reader->basenames(), $this->reader->attachments( ... ), fn( string $msg ) => $this->warn( $msg ) ) )->uploads( $this->reader->uploads() )->sites( $this->reader->siteUrls() );
        $blogPage = $this->getBlogPage();
        $this->blogId = (string) $blogPage->id;

        $this->importPosts( $blogPage, $postCount );
        $this->importRedirects( $blogPage );
        $this->disableVanished();

        return $this->summary();
    }


    /**
     * Builds the page data array for an article.
     *
     * @param int $status Page status, one of the Pages::STATUS_* constants
     * @return array<string, mixed>
     */
    protected function buildPageData( string $title, string $slug, string $tag = Pages::TAG_ARTICLE, int $status = Pages::STATUS_PUBLISHED ): array
    {
        return ['type' => $this->type, 'theme' => $this->theme] + $this->pageData( $title, $slug, $status, $tag );
    }


    /**
     * Tests if the file is downloaded by importFile() because it's a WordPress-managed upload.
     *
     * @param string $path Source URL of the file
     */
    #[\Override]
    protected function downloadsFile( string $path ): bool
    {
        // the source URLs are decoded by the converter already
        return $this->media->managed( $path );
    }


    /**
     * Returns the modification date of the attachment of the file, so replaced files get a new ID.
     *
     * @param string $path Source URL of the file
     * @return array<int, mixed> Modification date of the attachment or empty if unknown
     */
    #[\Override]
    protected function fileVersion( string $path ): array
    {
        return $this->media->version( $path );
    }


    /**
     * Remembers the MIME type and URL of the file created by importFile(), so preview() and the icons don't need to fetch it.
     *
     * @param string $path Source URL or path of the file
     * @param File $file Created file
     */
    #[\Override]
    protected function importedFile( string $path, File $file ): void
    {
        $this->media->remember( (string) $file->id, (string) $file->mime );
        $this->fileUrls = Database::limit( array_replace( $this->fileUrls, [(string) $file->id => Files::stored( $file )] ), static::PREFETCH_SIZE );
    }


    /**
     * Returns the page which uses the URL path including trashed ones.
     *
     * The pages of the posts in the current chunk are fetched at once before and used until the post is saved.
     *
     * @param string $path URL path with or without leading slash
     * @param string|null $domain Domain of the page or NULL for the domain of the imported pages
     */
    #[\Override]
    protected function pageByPath( string $path, ?string $domain = null ): ?PageView
    {
        return ( $domain ?? $this->domain ) === $this->domain && array_key_exists( $path, $this->postPages ) ? $this->postPages[$path] : parent::pageByPath( $path, $domain );
    }


    /**
     * Publishes the selected theme for an existing blog page.
     *
     * Blog pages which weren't created by the import or were changed since get no new version.
     */
    protected function updateBlogTheme( PageView $page ): void
    {
        if( $this->theme === '' || $page->theme === $this->theme ) {
            return;
        }

        if( !$this->isImported( $page ) )
        {
            $this->warn( "Theme of the blog page /{$page->path} isn't changed because it wasn't imported or was changed since" );
            return;
        }

        $data = $page->toArray();
        $data['theme'] = $this->theme;
        $aux = ['content' => (array) $page->content, 'config' => $page->config, 'meta' => $page->meta];

        Pages::publish( $page, $data, $aux, $page->files->pluck( 'id' )->all(), $page->elements->pluck( 'id' )->all(),
            $page->lang ?: $this->lang, $this->editor );
    }


    /**
     * Finds or creates the parent blog page.
     */
    protected function getBlogPage(): PageView
    {
        $blogPath = trim( $this->stringOption( 'blog-path' ), '/' );
        $blogName = $this->stringOption( 'blog-name' );

        // the blog page is used as parent of the posts even if it wasn't imported
        if( $page = $this->pageByPath( $blogPath ) )
        {
            $page = $this->restore( $page );
            $this->updateBlogTheme( $page );
            $this->info( "Using existing blog page: {$page->name} (/{$blogPath})" );
        }
        else
        {
            $content = [['id' => Utils::uid(), 'type' => $this->type, 'group' => 'main', 'data' => ['title' => $blogName]]];
            $page = $this->createPage( $this->buildPageData( $blogName, $blogPath, '' ), ['elements' => $content, 'fileIds' => []], Pages::root( $this->domain ) );
            $this->info( "Created blog page: {$blogName} (/{$blogPath})" );
        }

        // posts must not overwrite the blog page
        $this->markUsed( $page );
        return $page;
    }


    /**
     * Imports a single WordPress post as a Pagible blog article page.
     *
     * Pages of previous imports get no new version if their data and content didn't change.
     *
     * @param WpPost $post
     * @return array{page: PageView, status: Status} Imported page and its status
     * @throws \RuntimeException If the URL is used by a page which wasn't imported, was changed since or was saved by this import
     */
    protected function importPost( object $post, PageView $blogPage ): array
    {
        $slug = $this->slug( $post );

        // posts not changed since the given date aren't rendered again
        if( $kept = $this->keepPage( $post->ID, $slug, $blogPage ) ) {
            return $kept;
        }

        $title = $this->title( $post );
        // links to other posts point to their imported pages
        $html = $this->links()->rewrite( $this->contents[$post->ID] ?? WordPress\Blocks::normalize( $post->post_content ) );
        $footnotes = array_map( fn( $text ) => $this->links()->rewrite( $text ), $this->footnotes[$post->ID] ?? [] );
        // manual excerpts can contain HTML tags like links
        $intro = WordPress\Article::excerpt( $post->post_excerpt ) ?: WordPress\Article::intro( $html );

        $content = $this->wordpress()->elements( $html, $footnotes, $post->ID );
        $coverFileId = $this->media->featured( $post->ID );
        $previewFileId = $coverFileId ?? $this->media->preview( $content['fileIds'] );
        $footer = WordPress\Article::footer( $blogPage );

        $elements = [WordPress\Article::element( $intro, $coverFileId, $previewFileId ), ...$content['elements'], ...$footer['elements']];
        $fileIds = $coverFileId ? [...$content['fileIds'], $coverFileId] : $content['fileIds'];
        $date = Date::first( [$post->post_date_gmt, $post->post_date] );

        $status = $this->status( $post );
        $seo = $this->seo[$post->ID] ?? [];
        // the excerpts of password protected posts are hidden by the SEO plugins
        $hidden = $post->post_password !== '';
        $vars = ['id' => $post->ID, 'date' => $post->post_date, 'excerpt' => $hidden ? '' : WordPress\Article::excerpt( $post->post_excerpt ),
            'content' => $hidden ? '' : $post->post_content] + ( $this->variables[$post->ID] ?? [] );
        // the SEO title of the plugins is the title of the document, the post title stays the name of the page
        $pageData = ['title' => $this->meta()->title( $seo, $title, $intro, $vars ) ?? $title] + $this->buildPageData( $title, $slug, Pages::TAG_ARTICLE, $status );
        $meta = $this->meta()->build( $seo, $this->terms[$post->ID] ?? [], $intro, $title, $coverFileId, $vars );
        $content = ['elements' => $elements, 'fileIds' => $fileIds, 'elementIds' => $footer['elementIds'], 'meta' => $meta];

        // pages which weren't prefetched, e.g. of posts with the same slug, are fetched once for the check and savePage()
        if( !array_key_exists( $slug, $this->postPages ) ) {
            $this->postPages[$slug] = $this->pageByPath( $slug );
        }

        // the redirect page of the former slug of another post is replaced by the post
        if( ( $this->pageByPath( $slug )->to ?? '' ) !== '' ) {
            $pageData['to'] = '';
        }

        $saved = $this->savePage( $slug, $pageData, $content, $blogPage, $date );
        $page = $saved['page'];
        $this->setAccess( $page, $post );

        $this->sourceDates( $page, $date );

        // WordPress publishes scheduled posts at their date, pending versions of posts published since are removed
        $at = $post->post_status === 'future' && $post->post_password === '' && $post->post_date_gmt !== null
            ? $this->gmtTime( $post->post_date_gmt ) : null;
        $this->saveVersions( $page, $at && $at !== Date::UNKNOWN_TIME ? [[array_replace( $pageData, ['status' => Pages::STATUS_PUBLISHED] ), $content, $at]] : [] );

        return $saved;
    }


    /**
     * Returns the status of the page of the post and reports posts whose pages are disabled.
     *
     * Password protected posts are only visible to visitors who know the password, so their pages are disabled.
     * Private posts are only visible to users who can read private posts, so their pages are restricted to these
     * roles or disabled if access restrictions aren't available. Scheduled posts are disabled until their publication date.
     *
     * @param WpPost $post
     * @return int Page status, one of the Pages::STATUS_* constants
     */
    protected function status( object $post ): int
    {
        $reason = match( true ) {
            $post->post_password !== '' => 'it is password protected',
            $post->post_status === 'private' && is_string( $access = $this->privateAccess() ) => "it is private and {$access}",
            $post->post_status === 'future' => 'it is scheduled for ' . ( $post->post_date_gmt ? $post->post_date_gmt . ' UTC' : $post->post_date ),
            default => null,
        };

        if( $reason === null ) {
            return Pages::STATUS_PUBLISHED;
        }

        $this->warn( "  Disabled [{$post->ID}] {$post->post_title} because {$reason}" );
        return Pages::STATUS_DISABLED;
    }


    /**
     * Imports all posts under the given blog page.
     */
    protected function importPosts( PageView $blogPage, int $total ): void
    {
        // posts using reusable blocks changed since are changed too because WordPress shows the current reusable blocks
        $patternPosts = $this->since !== null ? $this->reader->patternPosts( $this->since ) : [];

        // the texts of posts not changed since the --since date aren't fetched because they aren't rendered again
        $this->reader->chunk( fn( $rows ) => $this->importChunk( $rows, $blogPage, $patternPosts ),
            $this->since !== null ? fn( object $row ) => isset( $patternPosts[get_object_vars( $row )['ID'] ?? ''] )
            || $this->gmtTime( get_object_vars( $row )['post_modified_gmt'] ?? null ) >= $this->since : null );

        $this->postPages = $this->contents = $this->footnotes = $this->seo = $this->terms = $this->variables = [];
        $this->totals( $total, 'posts' );
    }


    /**
     * Imports the posts of a chunk of post rows.
     *
     * The texts, pages, meta data and files of all posts in the chunk are fetched at once before the posts are imported.
     *
     * @param Collection<int, \stdClass> $rows Post rows of the chunk
     * @param array<int|string, mixed> $patternPosts Posts using reusable blocks changed since by post ID
     */
    protected function importChunk( Collection $rows, PageView $blogPage, array $patternPosts ): void
    {
        $posts = [];

        foreach( $rows as $idx => $row )
        {
            try {
                $posts[$idx] = $this->reader->post( $row );
            } catch( \Exception $e ) {
                $this->failedImport( $this->rowLabel( $row ), $e );
            }
        }

        $this->changed = $this->since !== null ? array_column( array_map( fn( $post ) => [$post->ID, isset( $patternPosts[$post->ID] ) ? Date::UNKNOWN_TIME : $this->gmtTime( $post->post_modified_gmt )], $posts ), 1, 0 ) : [];
        // the pages of all posts in the chunk are fetched at once, the pages of unchanged posts are only moved
        $unchanged = array_filter( $posts, fn( $post ) => $this->unchangedSince( $post->ID ) );
        $kept = Pages::byPaths( $this->domain, array_map( $this->slug( ... ), array_values( $unchanged ) ), static::KEEP_COLUMNS );
        // unchanged posts whose pages were disabled, e.g. by Vanished, or are redirects, e.g. of a former slug, are imported again
        $again = array_filter( $unchanged, fn( $post ) => ( $page = $kept[$this->slug( $post )] ?? null ) && !$this->keepable( $page ) );

        foreach( $again as $post ) {
            $this->changed[$post->ID] = Date::UNKNOWN_TIME;
        }

        $this->postPages = Pages::byPaths( $this->domain, array_map( $this->slug( ... ), array_values( array_diff_key( $posts, $unchanged ) + $again ) ) )
            + array_diff_key( $kept, array_flip( array_map( $this->slug( ... ), $again ) ) );

        // unchanged posts without page of a previous import are imported again, so their texts are fetched now
        if( $missing = array_filter( $posts, fn( $post ) => $this->unchangedSince( $post->ID ) && !isset( $this->postPages[$this->slug( $post )] ) ) + $again )
        {
            $this->reader->texts( $missingRows = array_intersect_key( $rows->all(), $missing ) );

            foreach( $missingRows as $idx => $row ) {
                $posts[$idx] = $this->reader->post( $row );
            }
        }

        $render = array_filter( $posts, fn( $post ) => !$this->unchangedSince( $post->ID ) ) + array_intersect_key( $posts, $missing );

        // the reusable blocks and the images of galleries without IDs are part of the content, so their images are fetched together with the other ones
        $contents = array_map( WordPress\Blocks::normalize( ... ), array_column( $render, 'post_content', 'ID' ) );
        $contents = WordPress\Blocks::bindings( WordPress\Blocks::reusable( $contents, $this->reader->blocks( ... ) ), $this->reader->fields( ... ) );
        $this->contents = WordPress\Shortcode::playlists( WordPress\Shortcode::galleries( $contents, $this->reader->images( ... ) ), $this->reader->media( ... ) );
        $this->footnotes = $this->reader->footnotes( $this->contents );
        $this->seo = $this->reader->seo( array_column( $render, 'ID' ) );
        $this->terms = $this->reader->terms( array_column( $render, 'ID' ) );
        // the values for the variables of the SEO plugins are only fetched if they are used
        $this->variables = $this->meta()->variables->used( $this->seo ) ? $this->reader->variables( array_column( $render, 'ID' ) ) : [];

        // the featured images and the used images of all posts in the chunk are fetched at once
        $this->media->prefetch( $this->reader->thumbnails( array_column( $render, 'ID' ) ), $this->contents );
        $this->prefetchFiles( $this->media->paths() );
        $postIds = array_column( $posts, 'ID' );

        foreach( $posts as $post )
        {
            // the files are downloaded before the posts are imported because the downloads would keep the batch transaction open
            // the files of the next posts are downloaded together when the post uses a file which isn't downloaded yet
            if( array_filter( $needed = $this->media->downloads( [$post->ID] ), fn( $url ) => $this->downloadable( $url ) ) ) {
                $this->download( $this->media->downloads( $postIds ), $needed );
            }

            array_shift( $postIds );
            $result = $this->transaction( "[{$post->ID}] {$post->post_title}", fn() => $this->importPost( $post, $blogPage ) );
            // the fetched page is outdated after the post was saved or its import failed
            unset( $this->postPages[$this->slug( $post )] );

            if( $result ) {
                $this->imported( $post->ID, $result['page'], $post->post_title, $this->slug( $post ), $result['status'] );
            }
        }
    }


    /**
     * Returns the timestamp of a GMT date of a post row like its modification or publication date.
     *
     * @param mixed $gmt Date in GMT
     * @return int Timestamp, Date::UNKNOWN_TIME for missing or invalid dates, so posts without modification time are always changed
     */
    protected function gmtTime( mixed $gmt ): int
    {
        return Date::timestamp( $gmt, true );
    }


    /**
     * Returns the URL path of the post.
     *
     * @param WpPost $post
     */
    protected function slug( object $post ): string
    {
        return $this->slugOf( $post->post_name, $post->post_title, $post->ID );
    }


    /**
     * Returns the URL path of a post by its slug, title or ID.
     *
     * @param string $name Slug of the post, empty if WordPress didn't create one
     * @param string $title Title of the post used if the slug is empty
     * @param int|string $id ID of the post used if the title contains no characters for the slug like wp_insert_post() does
     */
    protected function slugOf( string $name, string $title, int|string $id ): string
    {
        // WordPress stores the non-ASCII characters of slugs URL encoded, see Links::slug()
        return $name !== '' ? WordPress\Links::slug( $name ) : ( Utils::slugify( $title ) ?: (string) $id );
    }


    /**
     * Returns the title of the post as plain text.
     *
     * Titles can contain HTML tags like "<em>", which WordPress removes for the title of the document.
     *
     * @param WpPost $post
     */
    protected function title( object $post ): string
    {
        // only tags are removed, not text like "1<2", line breaks and block tags separate words like decoded line
        // breaks like "&NewLine;" and become spaces
        $text = preg_replace_callback( '/<(?:\/?[a-z][a-z0-9-]*+\b' . Markdown::ATTRS . '|!--.*?--)>/is',
            fn( $m ) => preg_match( '/^<\/?(?:' . Markdown::BLOCK_TAGS . ')\b/i', $m[0] ) ? ' ' : '',
            $post->post_title, -1, $tags
        ) ?? strip_tags( $post->post_title );
        $title = Tags::collapse( Tags::decode( $text ) );

        // titles consisting of tags only like "<img src=x>" have no text, so the slug is used instead of an empty
        // page name, the raw title is only used if PCRE failed
        if( $title === '' ) {
            $title = $tags > 0 ? rawurldecode( $post->post_name ) : Tags::collapse( Tags::decode( $post->post_title ) );
        }

        // invalid UTF-8 like in Latin-1 titles or slugs would break the page name
        return mb_check_encoding( $title, 'UTF-8' ) ? $title : mb_convert_encoding( $title, 'UTF-8', 'Windows-1252' );
    }


    /**
     * Returns the ID and title of the WordPress post row for messages, also if the row is invalid.
     */
    protected function rowLabel( object $row ): string
    {
        $data = get_object_vars( $row );
        $id = $data['ID'] ?? '?';
        $title = $data['post_title'] ?? '';
        $id = is_int( $id ) || is_string( $id ) ? $id : '?';
        $title = is_string( $title ) ? $title : '';

        return "[{$id}] {$title}";
    }


    /**
     * Prints a dry run summary.
     */
    protected function printDryRun(): void
    {
        // the texts of the posts aren't fetched because they aren't shown
        $this->reader->chunk( function( $rows ) {
            foreach( $rows as $row )
            {
                try {
                    $post = $this->reader->post( $row );
                    $this->line( "  [{$post->ID}] {$post->post_title} ({$post->post_name})" );
                } catch( \Exception $e ) {
                    // invalid posts are reported like in the import
                    $this->warn( '  Skipped ' . $this->rowLabel( $row ) . ': ' . $e->getMessage() );
                }
            }
        }, fn() => false );

        if( $page = $this->pageByPath( trim( $this->stringOption( 'blog-path' ), '/' ) ) )
        {
            $this->blogId = (string) $page->id;
            $this->printVanished();
        }

        $this->info( static::DRY_RUN );
    }


    /**
     * Returns the object building the meta data of the posts from the settings of the SEO plugins.
     *
     * Canonical URLs to the posts of the site point to their imported pages, others to the WordPress site are left out.
     */
    protected function meta(): WordPress\Meta
    {
        return $this->meta ??= new WordPress\Meta( $this->reader->site(), $this->noindex, function( string $url ) {
            if( ( $result = $this->links()->canonical( $url ) ) === null ) {
                $this->warn( "  Removed canonical URL {$url} because it isn't an imported post" );
            }

            return $result;
        }, $this->lang );
    }


    /**
     * Returns the object rewriting the links to the posts of the WordPress site to their imported pages.
     */
    protected function links(): WordPress\Links
    {
        return $this->links ??= WordPress\Links::site( $this->reader, $this->paths(), fn( string $msg ) => $this->warn( $msg ) );
    }


    /**
     * Returns the URL paths of the pages of all imported posts, also of the ones which aren't rendered again.
     *
     * @return array<int|string, string> URL paths without leading slash by post ID
     */
    protected function paths(): array
    {
        if( $this->paths === null )
        {
            $this->paths = [];

            foreach( $this->names() as $id => $post ) {
                $this->paths[$id] = $this->slugOf( $post->post_name, $post->post_title, $id );
            }
        }

        return $this->paths;
    }


    /**
     * Returns the slugs, titles and dates of all imported posts, also of the ones which aren't rendered again.
     *
     * @return array<int|string, object{post_name: string, post_title: string, post_date: string}> Posts by post ID
     */
    protected function names(): array
    {
        return $this->names ??= $this->reader->names();
    }


    /**
     * Returns the converter for the content of the WordPress posts.
     */
    protected function wordpress(): WordPress\Html
    {
        return $this->wordpress ??= new WordPress\Html(
            fn( string $tag ) => $this->media->image( $tag ),
            fn( string $url, string $name = '' ) => $this->media->url( $url, $name ),
            fn( string $msg ) => $this->warn( $msg ),
            fn( string $fileId ) => $this->fileUrl( $fileId )
        );
    }


    /**
     * Returns the URL of the stored file, files which don't exist are only looked up once.
     *
     * @param string $fileId ID of the file
     * @return string|null URL of the file or NULL if the file doesn't exist
     */
    protected function fileUrl( string $fileId ): ?string
    {
        if( !array_key_exists( $fileId, $this->fileUrls ) )
        {
            // IDs of failed files aren't UUIDs and PostgreSQL rejects them in UUID columns
            $url = Str::isUuid( $fileId ) && ( $file = File::find( $fileId ) ) ? Files::stored( $file ) : null;
            $this->fileUrls = Database::limit( array_replace( $this->fileUrls, [$fileId => $url] ), static::PREFETCH_SIZE );
        }

        return $this->fileUrls[$fileId] ?? null;
    }
}
