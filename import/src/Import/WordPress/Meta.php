<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Elements;


/**
 * Builds the meta data of WordPress posts from the settings of SEO plugins, the excerpt and the categories and tags.
 *
 * WordPress core has no meta description, themes and SEO plugins use the excerpt. Yoast SEO and Rank Math store
 * their settings in the post meta, see SEO_KEYS. Their values can contain variables, which are replaced by Variables.
 * The settings of deactivated plugins aren't used, see seoPlugins().
 *
 * @phpstan-import-type PostVars from Variables
 */
class Meta
{
    /** @var array<int, string> Post meta keys of Yoast SEO and Rank Math with the SEO settings of the posts */
    public const SEO_KEYS = [
        '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_meta-robots-nofollow',
        '_yoast_wpseo_opengraph-title', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_focuskw',
        'rank_math_title', 'rank_math_description', 'rank_math_canonical_url', 'rank_math_robots', 'rank_math_facebook_title', 'rank_math_facebook_description',
        'rank_math_focus_keyword',
    ];
    /** @var array<int, string> Post meta keys of Yoast SEO and Rank Math with the primary category of the posts used by their permalinks */
    public const PRIMARY_KEYS = ['_yoast_wpseo_primary_category', 'rank_math_primary_category'];
    /** @var array<string, string> Patterns matching the active plugin files of Yoast SEO and Rank Math by plugin */
    public const SEO_PLUGINS = ['yoast' => '#^wordpress-seo(?:-premium)?/#', 'rankMath' => '#^seo-by-rank-math(?:-pro)?/#'];

    /** Replaces the variables in the SEO settings and fills the templates of the SEO plugins */
    public readonly Variables $variables;
    /** @var array{yoast: array<int, string>, rankMath: array<int, string>} Robots settings of the posts without own settings */
    protected array $robots;

    /**
     * Initializes the object.
     *
     * @param array{name?: string, description?: string, dateFormat?: string, yoast?: array<mixed>, rankMath?: array<mixed>, plugins?: array<int, string>|null} $site
     *  Site title and tagline, date format, the title settings of the SEO plugins and the active plugins, see Reader::site()
     * @param bool $noindex TRUE if search engines are discouraged from indexing the whole site
     * @param (\Closure(string): ?string)|null $canonical Returns the canonical URL for the imported pages or NULL to leave it out
     * @param string $lang Language of the imported pages used for the names of months and days in dates
     */
    public function __construct( array $site = [], protected bool $noindex = false, protected ?\Closure $canonical = null, string $lang = 'en' )
    {
        $yoast = $site['yoast'] ?? [];
        $rankMath = $site['rankMath'] ?? [];

        // the settings of the plugins are only used if the plugin is active, the options stay after deactivating it
        $plugins = self::seoPlugins( $site['plugins'] ?? null );
        $active = ['yoast' => in_array( 'yoast', $plugins, true ), 'rankMath' => in_array( 'rankMath', $plugins, true )];

        $this->variables = new Variables( $site, $active, $lang );

        // Rank Math uses the robots of the post type if they are customized, otherwise the global ones
        $list = ( $rankMath['pt_post_custom_robots'] ?? '' ) === 'on' ? $rankMath['pt_post_robots'] ?? [] : $rankMath['robots_global'] ?? [];

        $this->robots = [
            'yoast' => $active['yoast'] && !empty( $yoast['noindex-post'] ) ? ['noindex'] : [],
            'rankMath' => $active['rankMath'] && is_array( $list ) ? array_values( array_filter( $list, 'is_string' ) ) : [],
        ];
    }


    /**
     * Returns the SEO plugins whose settings are used.
     *
     * The settings of deactivated plugins stay in the options and post meta, but WordPress doesn't use them.
     * If the active plugins are unknown, the settings of all plugins are used.
     *
     * @param array<int, string>|null $plugins Active plugins like "wordpress-seo/wp-seo.php" or NULL if unknown, see Reader::site()
     * @return array<int, string> Keys of SEO_PLUGINS, i.e. "yoast" and "rankMath"
     */
    public static function seoPlugins( ?array $plugins ): array
    {
        return array_keys( array_filter( self::SEO_PLUGINS, fn( $pattern ) => $plugins === null || preg_grep( $pattern, $plugins ) ) );
    }


    /**
     * Returns the SEO title of the post or NULL if none is set.
     *
     * @param array<string, string> $seo Values of the SEO plugins by post meta key
     * @param string $title Title of the post replacing the "title" variable
     * @param string $excerpt Plain text introduction of the post replacing the "excerpt" variable
     * @param PostVars $post Values of the post replacing the other variables like "date" or "category"
     */
    public function title( array $seo, string $title, string $excerpt = '', array $post = [] ): ?string
    {
        return $this->variables->value( $seo, ['_yoast_wpseo_title', 'rank_math_title'], $title, $excerpt, $post )
            ?? $this->variables->template( 'title', $seo, $title, $excerpt, $post );
    }


    /**
     * Returns the meta data of the post.
     *
     * @param array<string, string> $seo Values of the SEO plugins by post meta key
     * @param array<int, string> $terms Names of the categories and tags of the post used as keywords
     * @param string $description Plain text introduction of the post used if no description is set
     * @param string $title Title of the post used for social media if no social media title is set
     * @param string|null $fileId ID of the featured image shown by social media
     * @param PostVars $post Values of the post replacing the variables like "date" or "category"
     * @return array<string, array{type: string, data: array<string, mixed>, files: array<int, string>}> Meta data keyed by type
     */
    public function build( array $seo, array $terms, string $description, string $title, ?string $fileId, array $post = [] ): array
    {
        $excerpt = $description;
        $description = $this->variables->value( $seo, ['_yoast_wpseo_metadesc', 'rank_math_description'], $title, $excerpt, $post )
            ?? $this->variables->template( 'description', $seo, $title, $excerpt, $post ) ?? $description;
        $socialTitle = $this->variables->value( $seo, ['_yoast_wpseo_opengraph-title', 'rank_math_facebook_title'], $title, $excerpt, $post );

        return Elements::meta(
            description: $description,
            keywords: implode( ', ', $this->keywords( $seo, $terms ) ),
            socialTitle: $socialTitle !== null || $fileId ? $socialTitle ?? $this->title( $seo, $title, $excerpt, $post ) ?? $title : null,
            socialDescription: $this->variables->value( $seo, ['_yoast_wpseo_opengraph-description', 'rank_math_facebook_description'], $title, $excerpt, $post ) ?? $description,
            fileId: $fileId,
            canonical: $this->canonical( $seo ),
            robots: $this->noindex ? 'noindex, nofollow' : $this->robots( $seo )
        );
    }


    /**
     * Returns the canonical URL of the post for the imported pages.
     *
     * @param array<string, string> $seo Values of the SEO plugins by post meta key
     * @return string|null Absolute URL or path, NULL if none is set or it's invalid
     */
    protected function canonical( array $seo ): ?string
    {
        foreach( ['_yoast_wpseo_canonical', 'rank_math_canonical_url'] as $key )
        {
            $url = Variables::plain( $seo[$key] ?? '' );

            if( Elements::isCanonical( $url ) ) {
                return $this->canonical ? ( $this->canonical )( $url ) : $url;
            }
        }

        return null;
    }


    /**
     * Returns the focus keyphrases of the SEO plugins and the categories and tags as keywords.
     *
     * Yoast SEO stores one focus keyphrase, Rank Math a comma separated list of focus keywords.
     *
     * @param array<string, string> $seo Values of the SEO plugins by post meta key
     * @param array<int, string> $terms Names of the categories and tags of the post
     * @return array<int, string> Keywords without duplicates ignoring the case
     */
    protected function keywords( array $seo, array $terms ): array
    {
        $list = [...explode( ',', $seo['_yoast_wpseo_focuskw'] ?? '' ), ...explode( ',', $seo['rank_math_focus_keyword'] ?? '' ), ...$terms];
        $keywords = [];

        foreach( $list as $keyword )
        {
            if( ( $keyword = Variables::plain( $keyword ) ) !== '' ) {
                $keywords[mb_strtolower( $keyword )] ??= $keyword;
            }
        }

        return array_values( $keywords );
    }


    /**
     * Returns the robots settings of the post from the SEO plugins.
     *
     * Yoast SEO stores "1" for "noindex" and "2" for "index" in "_yoast_wpseo_meta-robots-noindex" and "1" for
     * "nofollow" in "_yoast_wpseo_meta-robots-nofollow", Rank Math stores a serialized list like ["noindex", "nofollow"].
     * Posts without own settings use the default settings of the plugins for posts.
     *
     * @param array<string, string> $seo Values of the SEO plugins by post meta key
     * @return string Comma separated robots values like "noindex, nofollow"
     */
    protected function robots( array $seo ): string
    {
        $robots = match( $seo['_yoast_wpseo_meta-robots-noindex'] ?? '' ) {
            '1' => ['noindex'],
            '2' => ['index'],
            default => $this->robots['yoast'],
        };

        if( ( $seo['_yoast_wpseo_meta-robots-nofollow'] ?? '' ) === '1' ) {
            $robots[] = 'nofollow';
        }

        $list = isset( $seo['rank_math_robots'] ) ? Database::unserialize( $seo['rank_math_robots'] ) : $this->robots['rankMath'];

        foreach( is_array( $list ) ? $list : [] as $value )
        {
            if( is_string( $value ) ) {
                $robots[] = $value;
            }
        }

        return implode( ', ', $robots );
    }
}
