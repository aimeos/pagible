<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Typo3;

use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Typo3;
use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Models\PageView;
use Illuminate\Support\Collection;


/**
 * Imports the TYPO3 page translations as page variants.
 */
trait Translations
{
    /** @var array<int, int> UIDs of the TYPO3 languages whose translations are imported */
    protected array $langUids = [];

    /** @var array<int, array<int, string>> URL paths of the TYPO3 page translations in the known languages by page UID and language UID */
    protected array $translated = [];

    /** @var array<int, Collection<int, mixed>> TYPO3 page translations of the upcoming pages by page UID */
    protected array $translations = [];


    /**
     * Collects the URL paths of the page translations in the known languages.
     *
     * Only the URL paths of the translations are kept for the links to them, the other
     * columns are fetched for the upcoming pages when they are imported.
     *
     * @param Collection<int, object> $pages Imported TYPO3 pages in default language
     * @return int Number of translations of the imported pages in the known languages
     */
    protected function loadTranslations( Collection $pages ): int
    {
        // the languages of the site configurations are per site like for the import of the translations
        $root = fn( int $uid ) => $this->site->siteRoot( (object) ['uid' => $uid] );
        ['slugs' => $this->translated, 'unknown' => $unknown] = $this->languages->translations( $this->reader->translatedSlugs(), $root );
        $this->translations = [];

        if( $unknown !== [] ) {
            $this->warn( Variants::unknown( $unknown, 'TYPO3', '<uid>' ) );
        }

        // translations of pages which aren't imported like folders aren't counted
        $uids = $pages->mapWithKeys( fn( $page ) => [(int) ( $page->uid ?? 0 ) => true] )->all();

        return array_sum( array_map( 'count', array_intersect_key( $this->translated, $uids ) ) );
    }


    /**
     * Creates or updates the variants of the page from its TYPO3 translations.
     *
     * @param array<string, mixed> $pageData Data of the source variant
     * @param bool $new TRUE if the page has just been created and has no variants yet
     */
    protected function saveTranslations( object $t3Page, PageView $page, array $pageData, bool $new = false ): void
    {
        $sourceDomain = (string) ( $pageData['domain'] ?? '' );
        $records = $this->translationRecords( $t3Page );
        // the variants of all languages including trashed ones are fetched at once
        $variants = $records->isNotEmpty() && !$new ? $this->variants( $page ) : [];
        $languages = $this->site->translationLanguages( $t3Page, $records->pluck( 'sys_language_uid' ) );
        $translations = [];

        foreach( $records->unique( 'sys_language_uid' ) as $record )
        {
            if( !( $language = $languages[$langUid = (int) ( $record->sys_language_uid ?? 0 )] ?? null ) ) {
                continue;
            }

            if( $this->skipsTranslation( $variants[$language['lang']] ?? null, (string) ( $record->title ?? '' ), $language['lang'] ) ) {
                continue;
            }

            $translations[] = ['record' => $record, 'langUid' => $langUid, 'language' => $language, 'content' => $this->records->page( $t3Page, $langUid )];
        }

        // the file references and files of all languages are fetched at once before the converters are copied
        if( $translations )
        {
            $all = Collection::make( array_column( $translations, 'content' ) )->flatten( 1 );
            $this->prefetchFiles( $this->prefetchRecords( $this->typo3, $all ), false );
        }

        $this->currentPage = $t3Page;

        foreach( $translations as ['record' => $record, 'langUid' => $langUid, 'language' => $language, 'content' => $contentRecords] )
        {
            // links in the content point to the translated pages or the ones in the fallback languages
            $chain = $this->site->chain( $langUid, $this->site->siteRoot( $t3Page ) );
            $translation = [
                'uid' => $langUid,
                'source' => $language['domain'] !== '' && $language['domain'] !== $sourceDomain ? $sourceDomain : '',
                'chain' => $chain,
            ];
            $typo3 = $this->typo3->withRewriter( $this->rewriter( $translation ) );

            $content = $this->withMeta( $this->buildContent( $contentRecords, $typo3, $language['lang'] ), $record, $translation );
            $data = array_replace( $this->buildPageData( $record, '', '', $this->translatedRedirect( $t3Page, $record, $translation ) ), [
                'tag' => $pageData['tag'] ?? Pages::TAG_PAGE,
                'lang' => $language['lang'],
            ] );

            $this->saveVariant( $page, $language, Typo3\Urls::slug( $record->slug ?? '' ), $data, $content, $variants[$language['lang']] ?? null );
        }
    }


    /**
     * Returns the redirect target of the translation of a TYPO3 external URL, shortcut or mount point page.
     *
     * Translations of external URL pages can have their own URL, the shortcut targets point to their translations.
     *
     * @param array{uid: int, source: string, chain?: array<int, int>} $translation TYPO3 language of the translation
     */
    protected function translatedRedirect( object $t3Page, object $record, array $translation ): string
    {
        $page = $t3Page;

        if( (int) ( $t3Page->doktype ?? 1 ) === Typo3\Tree::EXTERNAL && trim( $url = (string) ( $record->url ?? '' ) ) !== '' ) {
            $page = (object) ( ['url' => $url] + get_object_vars( $t3Page ) );
        }

        return $this->urls->redirect( $page, $translation );
    }


    /**
     * Returns the translations of the TYPO3 page, fetching them if they aren't prefetched with the upcoming pages.
     *
     * @return Collection<int, mixed> TYPO3 page translations ordered by UID
     */
    protected function translationRecords( object $t3Page ): Collection
    {
        if( !isset( $this->translated[$uid = (int) ( $t3Page->uid ?? 0 )] ) ) {
            return Collection::make();
        }

        return $this->translations[$uid] ??= $this->reader->translatedPages( [$uid], $this->langUids );
    }


    /**
     * Returns the existing page of the TYPO3 page if its translations are saved by the import.
     *
     * @param PageView|null $page Existing page with the URL of the TYPO3 page
     */
    protected function translatedPage( object $t3Page, ?PageView $page ): ?PageView
    {
        if( !$page || !isset( $this->translated[(int) ( $t3Page->uid ?? 0 )] ) ) {
            return null;
        }

        return $this->claimable( $page, $this->site->langOf( $t3Page ) ) && !$this->unchangedPage( $t3Page ) ? $page : null;
    }


    /**
     * Remembers the URL of the saved translation for the next sibling pages.
     *
     * @param PageView $variant Saved variant
     */
    protected function variantSaved( PageView $variant ): void
    {
        $this->savedPath( (string) $variant->domain, (string) $variant->path );
    }
}
