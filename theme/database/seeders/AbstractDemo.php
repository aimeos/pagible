<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Database\Seeders;

use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Tenancy;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;
use Aimeos\Cms\FileStorage;


/**
 * Base class for theme-specific demo content providers.
 *
 * Subclasses implement pages() and own all theme-specific content. The theme
 * and tenant the content is created for are passed to the constructor.
 */
abstract class AbstractDemo
{
    /** Key of the PHOTOS entry used as default social media image */
    protected const COVER = '';

    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [];

    /** Meta keywords of the pages */
    protected const KEYWORDS = '';

    /** @var array<string, array{0: string, 1: string, 2: array<string, string>|string, 3?: string, height: int}> Unsplash photo path, name, description(s), optional crop position (e.g. "left") and height at 1500px width keyed by image key */
    protected const PHOTOS = [];

    /** @var array<string, string> File IDs keyed by image key and size or by the name of the SVG file */
    private array $files = [];
    private string $videoFile;
    protected string $tenant;
    protected string $theme;


    /**
     * Initializes the demo content provider.
     *
     * @param string $theme Theme name applied to the created pages
     * @param string $tenant Tenant ID the content is created for
     */
    public function __construct( string $theme = '', string $tenant = '' )
    {
        $this->theme = $theme;
        $this->tenant = $tenant;
    }


    /**
     * Seeds the demo content, replacing any existing content of the tenant.
     */
    public function seed() : void
    {
        Tenancy::valueUsing( fn() => $this->tenant );

        File::where( 'tenant_id', $this->tenant )->forceDelete();
        Version::where( 'tenant_id', $this->tenant )->forceDelete();
        Element::where( 'tenant_id', $this->tenant )->forceDelete();
        Page::withTrashed()->where( 'tenant_id', $this->tenant )->whereIsRoot()->get()->each->forceDelete();

        Scout::mute( [PageView::class, Element::class, File::class], fn() => $this->pages() );

        Scout::rebuild();
    }


    /**
     * Builds the theme-specific demo pages, elements and files.
     */
    abstract protected function pages() : void;


    /**
     * Returns an article content element.
     *
     * @param string $title Article title
     * @param string $text Article introduction
     * @param string $fileId Cover file ID
     * @return array<string, mixed> Article content element
     */
    protected function article( string $title, string $text, string $fileId ) : array
    {
        return ['type' => 'article', 'files' => [$fileId], 'data' => [
            'title' => $title,
            'file' => ['id' => $fileId, 'type' => 'file'],
            'text' => $text,
        ]];
    }


    /**
     * Creates (once) a fixed-ratio demo image from the PHOTOS entry and returns its file ID.
     *
     * @param string $key Key of the PHOTOS entry
     * @param int $w Image width
     * @param int $h Image height
     * @param array<int, int> $widths Preview widths
     * @return string File ID
     */
    protected function cropped( string $key, int $w, int $h, array $widths = [500, 1000] ) : string
    {
        $id = $key . ':' . $w . 'x' . $h;

        if( !isset( $this->files[$id] ) )
        {
            [$photo, $name, $desc] = static::PHOTOS[$key];
            $base = 'https://images.unsplash.com/' . $photo;
            $crop = isset( static::PHOTOS[$key][3] ) ? '&crop=' . static::PHOTOS[$key][3] : '';
            $url = fn( int $w, int $h ) => $base . '?w=' . $w . '&h=' . $h . '&q=80&fm=jpg&fit=crop' . $crop;
            $previews = [];

            foreach( $widths as $width ) {
                $previews[(string) $width] = $url( $width, (int) round( $width * $h / $w ) );
            }

            $data = [
                'mime' => 'image/jpeg',
                'lang' => 'en',
                'name' => $name,
                'path' => $url( $w, $h ),
                'previews' => $previews,
                'description' => is_array( $desc ) ? $desc : ['en' => $desc],
                'meta' => ['size' => [$w, $h]],
            ];

            $this->files[$id] = $this->saveFile( $data );
        }

        return $this->files[$id];
    }


    /**
     * Creates (once) the shared footer element and returns its ID.
     *
     * @return string Element ID or empty string if the pages have no footer
     */
    protected function element() : string
    {
        return '';
    }


    /**
     * Adds random IDs and the main group to the content elements without own ones.
     *
     * @param array<int, array<string, mixed>> $content Content elements
     * @return array<int, array<string, mixed>> Complete content elements
     */
    protected function elements( array $content ) : array
    {
        return array_map( fn( array $item ) => $item + ['id' => Utils::uid(), 'group' => 'main'], $content );
    }


    /**
     * Returns the file ID of the default social media image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( static::COVER );
    }


    /**
     * Returns the file IDs referenced by file objects in the given value.
     *
     * @param mixed $value Value to scan recursively
     * @return array<int, string> File IDs
     */
    protected function ids( mixed $value ) : array
    {
        $ids = [];

        if( is_array( $value ) )
        {
            if( ( $value['type'] ?? null ) === 'file' && is_string( $value['id'] ?? null )
                && !isset( $value['data'] ) && !isset( $value['group'] )
            ) {
                $ids[] = $value['id'];
            }

            foreach( $value as $item ) {
                $ids = array_merge( $ids, $this->ids( $item ) );
            }
        }

        return $ids;
    }


    /**
     * Creates (once) an uncropped demo image from the PHOTOS entry and returns its file ID.
     *
     * @param string $key Key of the PHOTOS entry
     * @return string File ID
     */
    protected function img( string $key ) : string
    {
        return $this->cropped( $key, 1500, static::PHOTOS[$key]['height'] );
    }


    /**
     * Returns the logo config entries for the given logo file.
     *
     * @param string $logoId Logo file ID
     * @return array<string, array<string, mixed>> Logo config entries keyed by type
     */
    protected function logos( string $logoId ) : array
    {
        return [
            'logo' => [
                'type' => 'logo',
                'files' => [$logoId],
                'data' => ['file' => ['id' => $logoId, 'type' => 'file']],
            ],
            'logo-alternative' => [
                'type' => 'logo-alternative',
                'files' => [$logoId],
                'data' => ['file' => ['id' => $logoId, 'type' => 'file']],
            ],
        ];
    }


    /**
     * Returns the meta entries for search engines and social media.
     *
     * @param string $description Description for search engines
     * @param string $keywords Meta keywords
     * @param string $title Title in social media
     * @param string $text Description in social media
     * @param string $fileId File ID of the social media image
     * @return array<string, array<string, mixed>|object> Meta entries keyed by type
     */
    protected function meta( string $description, string $keywords, string $title, string $text, string $fileId ) : array
    {
        return [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => $description,
                'keywords' => $keywords,
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => $title,
                'description' => $text,
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];
    }


    /**
     * Creates and publishes a page with the shared footer, its first image is used in social media.
     *
     * @param array<string, mixed> $data Page attributes, an active English page by default
     * @param array<int, array<string, mixed>> $content Content elements
     * @param PageView $parent Parent page
     * @return PageView Created page
     */
    protected function page( array $data, array $content, PageView $parent ) : PageView
    {
        $elementId = $this->element();
        $fileId = $this->ids( $content )[0] ?? $this->file();

        $footer = [
            ['type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, static::KEYWORDS );
    }


    /**
     * Persists and publishes a shared demo element and returns its ID.
     *
     * @param string $type Element type
     * @param string $name Element name
     * @param array<string, mixed> $data Element data
     * @return string Element ID
     */
    protected function saveElement( string $type, string $name, array $data ) : string
    {
        $element = Element::forceCreate( [
            'lang' => 'en',
            'type' => $type,
            'name' => $name,
            'data' => ['type' => $type, 'data' => $data],
            'editor' => 'demo',
        ] );

        $version = $element->versions()->forceCreate( [
            'lang' => 'en',
            'data' => [
                'lang' => 'en',
                'type' => $type,
                'name' => $name,
                'data' => $data,
            ],
            'editor' => 'demo',
        ] );

        $element->forceFill( ['latest_id' => $version->id] )->saveQuietly();
        $element->publish( $version );

        return (string) $element->refresh()->id;
    }


    /**
     * Persists and publishes a demo File with its initial version.
     *
     * @param array<string, mixed> $data File data
     * @param File|null $file Prepared File with a preallocated UUID
     * @return string File ID
     */
    protected function saveFile( array $data, ?File $file = null ) : string
    {
        // the file is stored completely at once, so its version doesn't need to be published afterwards
        $version = new Version();
        $version->setUniqueIds();

        $file ??= new File();
        $file->forceFill( $data + ['latest_id' => $version->id, 'editor' => 'demo'] )->save();

        $version->forceFill( [
            'versionable_id' => $file->id,
            'versionable_type' => $file->getMorphClass(),
            'lang' => $data['lang'] ?? null,
            'data' => $data,
            'published' => true,
            'editor' => 'demo',
        ] )->save();

        return (string) $file->id;
    }


    /**
     * Persists and publishes a demo page below the given parent and returns it.
     *
     * @param array<string, mixed> $data Page attributes, an active English page by default
     * @param array<int, array<string, mixed>> $content Content elements
     * @param PageView $parent Parent page
     * @param string $elementId Shared footer element ID
     * @param string $fileId Default social media file ID
     * @param array<int, array<string, mixed>> $footer Footer content elements
     * @param string $keywords Meta keywords
     * @param array<int, string> $fileIds Additional file IDs to attach
     * @param array<string, array<string, mixed>|object> $meta Meta entries keyed by type
     * @return PageView Created page
     */
    protected function savePage( array $data, array $content, PageView $parent, string $elementId, string $fileId,
        array $footer, string $keywords, array $fileIds = [], array $meta = [] ) : PageView
    {
        $data += ['lang' => 'en', 'type' => 'page', 'status' => 1];
        $description = static::DESCRIPTIONS[$data['path'] ?? ''] ?? $data['title'] ?? '';

        $meta = $data['meta'] ?? $meta ?: $this->meta( $description, $keywords, $data['title'] ?? '', $description, $fileId );

        $content = $this->elements( array_merge( $content, $footer ) );

        $node = new Page( ['source' => $data['lang']] );
        $node->id = $data['id'] ?? null; // pages referenced before they exist
        $node->appendToNode( Page::findOrFail( $parent->id ) )->save();

        $page = $node->variants()->create( array_diff_key( $data, ['id' => 1] ) + [
            'theme' => $this->theme,
            'editor' => 'demo',
            'meta' => $meta,
            'content' => $content,
        ] )->view;

        $data = array_diff_key( $data, ['content' => 1, 'meta' => 1, 'id' => 1] ) + [
            'domain' => '',
            'theme' => $this->theme,
        ];

        return $this->publishPage( $page, $data, ['meta' => $meta, 'content' => $content], $elementId, [$fileId, ...$fileIds] );
    }


    /**
     * Persists and publishes the demo root page and returns it.
     *
     * @param string $title Page title
     * @param array<string, mixed> $config Config entries keyed by type
     * @param array<string, mixed> $meta Meta entries keyed by type
     * @param array<int, array<string, mixed>> $content Content elements
     * @param string $elementId Shared footer element ID
     * @param string $fileId Default file ID
     * @param int $cache Cache time in minutes
     * @return PageView Root page
     */
    protected function saveRoot( string $title, array $config, array $meta, array $content, string $elementId,
        string $fileId, int $cache = 5 ) : PageView
    {
        $node = new Page( ['source' => 'en'] );
        $node->save();

        $data = [
            'lang' => 'en',
            'name' => 'Home',
            'title' => $title,
            'path' => '',
            'tag' => 'root',
            'theme' => $this->theme,
            'status' => 1,
            'cache' => $cache,
        ];
        $aux = ['config' => $config, 'meta' => $meta, 'content' => $this->elements( $content )];

        $page = $node->variants()->create( $data + $aux + ['editor' => 'demo'] )->view;

        return $this->publishPage( $page, $data + ['domain' => ''], $aux, $elementId, [$fileId] );
    }


    /**
     * Creates the initial version of a demo page including its references and publishes it.
     *
     * @param PageView $page Created page
     * @param array<string, mixed> $data Version data
     * @param array<string, mixed> $aux Config, meta and content of the version
     * @param string $elementId Shared footer element ID
     * @param array<int, string> $fileIds File IDs referenced besides the ones in the config, meta and content
     * @return PageView Published page
     */
    protected function publishPage( PageView $page, array $data, array $aux, string $elementId, array $fileIds = [] ) : PageView
    {
        $version = $page->newDraft( [
            'lang' => $page->lang,
            'data' => $data,
            'aux' => $aux,
            'editor' => 'demo',
        ], [
            'elements' => array_filter( [$elementId] ),
            'files' => array_values( array_unique( array_merge( $fileIds, $this->ids( $aux ) ) ) ),
        ] );
        $version->unreferenced = true; // new pages have no published references

        $page->publish( $version );

        return $page;
    }


    /**
     * Creates (once) a cropped image for slideshows and returns its file ID.
     *
     * @param string $key Key of the PHOTOS entry
     * @return string File ID
     */
    protected function slideImg( string $key ) : string
    {
        return $this->cropped( $key, 1500, 750 );
    }


    /**
     * Stores and publishes (once) an SVG demo File and returns its file ID.
     */
    protected function svgFile( string $svg, string $filename, string $name, string $desc ) : string
    {
        if( isset( $this->files[$filename] ) ) {
            return $this->files[$filename];
        }

        $file = new File();
        $file->setUniqueIds();
        $path = $file->dir() . '/' . $filename;

        if( !FileStorage::disk( 'public' )->put( $path, $svg ) ) {
            throw new \Aimeos\Cms\Exception( sprintf( 'Unable to store logo "%s"', $path ) );
        }

        return $this->files[$filename] = $this->saveFile( [
            'mime' => 'image/svg+xml',
            'lang' => 'en',
            'name' => $name,
            'path' => $path,
            'previews' => ['500' => $path],
            'description' => ['en' => $desc],
        ], $file );
    }


    /**
     * Creates the shared demo video file and returns its ID.
     *
     * @return string File ID
     */
    protected function videoFile() : string
    {
        if( !isset( $this->videoFile ) )
        {
            $poster = 'https://images.unsplash.com/photo-1526374965328-7f61d4dc18c5?w=500&q=80&fm=jpg&fit=crop';

            $this->videoFile = $this->saveFile( [
                'mime' => 'video/mp4',
                'lang' => 'en',
                'name' => 'PagibleAI CMS Quick Tour',
                'path' => 'https://media.w3.org/2010/05/sintel/trailer.mp4',
                'previews' => ['500' => $poster],
                'description' => ['en' => 'See how PagibleAI CMS simplifies content creation with AI assistance'],
            ] );
        }

        return $this->videoFile;
    }


    /**
     * Creates (once) a wide image for full-width heros and returns its file ID.
     *
     * @param string $key Key of the PHOTOS entry
     * @return string File ID
     */
    protected function wide( string $key ) : string
    {
        return $this->cropped( $key, 1920, 1080, [960, 1920] );
    }
}
