<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Elements;


/**
 * Builds the meta data of the TYPO3 pages from their SEO and social media fields.
 */
class Meta
{
    /**
     * Initializes the object.
     *
     * @param Urls $urls Resolves the URLs of the TYPO3 pages for canonical links like "t3://page?uid=1"
     * @param \Closure(int): ?string $image Imports the social media image of the TYPO3 page or page translation by UID and returns its file ID
     */
    public function __construct( protected Urls $urls, protected \Closure $image )
    {
    }


    /**
     * Builds the meta data of the page from the SEO and social media fields of the TYPO3 page.
     *
     * @param object $t3Page TYPO3 page or page translation
     * @param array{uid: int, source: string}|null $translation TYPO3 language of the translation or NULL for the source page
     * @return array{meta: array<string, array{type: string, data: array<string, mixed>, files: array<int, string>}>, fileIds: array<int, string>}
     */
    public function build( object $t3Page, ?array $translation = null ): array
    {
        $description = trim( (string) ( $t3Page->description ?? '' ) );
        $fileId = null;

        // the og_image column isn't fetched, the og_title column of the SEO extension tells if the pages have images
        if( property_exists( $t3Page, 'og_title' ) ) {
            $fileId = ( $this->image )( (int) ( $t3Page->uid ?? 0 ) );
        }

        // the Twitter card texts are used if there are no Open Graph texts
        $title = trim( (string) ( $t3Page->og_title ?? '' ) ) ?: trim( (string) ( $t3Page->twitter_title ?? '' ) );

        $meta = Elements::meta(
            description: $description,
            keywords: (string) ( $t3Page->keywords ?? '' ),
            socialTitle: $title !== '' || $fileId ? ( $title ?: ( trim( (string) ( $t3Page->seo_title ?? '' ) ) ?: (string) ( $t3Page->title ?? '' ) ) ) : null,
            socialDescription: trim( (string) ( $t3Page->og_description ?? '' ) ) ?: trim( (string) ( $t3Page->twitter_description ?? '' ) ) ?: $description,
            fileId: $fileId,
            canonical: $this->canonical( (string) ( $t3Page->canonical_link ?? '' ), $translation ) ?: null,
            robots: implode( ',', array_filter( [!empty( $t3Page->no_index ) ? 'noindex' : null, !empty( $t3Page->no_follow ) ? 'nofollow' : null] ) )
        );

        return ['meta' => $meta, 'fileIds' => $fileId ? [$fileId] : []];
    }


    /**
     * Returns the canonical URL of the TYPO3 page or an empty string if it's invalid.
     *
     * @param string $link Canonical link of the TYPO3 page, e.g. "t3://page?uid=1", "/path" or "https://example.com/path"
     * @param array{uid: int, source: string}|null $translation TYPO3 language of the translation or NULL for the source page
     */
    protected function canonical( string $link, ?array $translation ): string
    {
        $canonical = trim( $link );

        if( preg_match( '#^t3://page\?(?:.*&)?uid=(\d+)#i', $canonical, $matches ) ) {
            $canonical = (string) $this->urls->page( (int) $matches[1], '', $translation );
        }

        return Elements::isCanonical( $canonical ) ? $canonical : '';
    }
}
