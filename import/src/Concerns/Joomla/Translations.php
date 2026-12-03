<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Joomla;

use Aimeos\Cms\DB as CmsDB;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Joomla;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Models\PageView;


/**
 * Objects of the current run, prefetching of the folders and saving of the translations shared by the traits importing the articles, the home pages and the menu.
 *
 * Used once by JoomlaImport, so the objects of the run are declared in one place only. The traits Categories,
 * Changes, Home, Menu and Reports rely on the class using this trait too.
 */
trait Translations
{
    /** Objects importing the Joomla site, set by handle() before anything is imported */
    private Joomla\Wiring $wiring;
    /** Imported articles and folders and the objects building the pages, set by startRun() before anything is imported */
    private Joomla\Run $run;


    /**
     * Fetches the pages of the folders and link pages saved next, the variants of the translated ones and the files of the images at once.
     *
     * Unlike the pages and variants of the articles, which are replaced per chunk, the ones of the folders are added,
     * so pageByPath(), variants() and createFile() don't fetch them one by one. Known URL paths aren't fetched again.
     *
     * @param array<string, bool> $slugs TRUE if the folder has translations whose variants are needed by URL path
     * @param array<int, string> $images Paths and URLs of the images of the folders
     */
    protected function prefetchFolders( array $slugs, array $images = [] ): void
    {
        $missing = array_filter( array_map( 'strval', array_keys( $slugs ) ), fn( $slug ) => !$this->isPrefetched( $slug ) );
        $this->prefetchPages( $missing );

        $pageIds = $this->prefetchedIds( array_map( 'strval', array_keys( array_filter( $slugs ) ) ) );

        // the variants of the articles of the current chunk are kept and must not be evicted, remaining folders fetch their own
        $pageIds = array_diff( array_unique( $pageIds ), array_map( 'strval', array_keys( $this->prefetchedVariants ) ) );
        $this->prefetchVariants( array_slice( $pageIds, 0, max( 0, CmsDB::IN_SIZE - count( $this->prefetchedVariants ) ) ), true );
        // the files of the articles of the current chunk are still used
        $this->prefetchFiles( array_map( fn( string $path ) => Files::url( $path, $this->fileBase ), $images ), false );
    }


    /**
     * Shows why the saved folder or link page of a category or menu item is disabled and saves its translations as variants.
     *
     * @param array{page: PageView, status: Status} $saved Saved page and its status
     * @param \stdClass $row Category or menu item of the page
     * @param Joomla\Kind::Category|Joomla\Kind::Menu $kind Type of the row
     * @param string $slug URL path of the page
     * @param string|null $reason Why the page is disabled or NULL if it's published
     * @return PageView Saved page
     */
    protected function savePageTranslations( array $saved, \stdClass $row, Joomla\Kind $kind, string $slug, ?string $reason ): PageView
    {
        $page = $saved['page'];
        $translations = $kind === Joomla\Kind::Category ? $this->run->categoryTranslations( $row ) : $this->run->menuTranslations( $row );
        $label = Joomla\Row::title( $row ) . " (/{$slug})";

        $this->notice( 'Disabled', $label, $reason );
        $variants = $this->savedVariants( $page, $saved['status'], $translations );
        $this->saveTranslations( $page, $translations, $kind, $variants, $reason !== null );
        $this->formerTranslations( $page, $translations, $variants, $label );

        return $page;
    }


    /**
     * Returns the variants of a saved page needed by saveTranslations().
     *
     * @param Status $status Status of the saved page
     * @param list<\stdClass> $rows Associated articles, categories or menu items in other languages
     * @return array<string, PageView> Variants by language code, none for new pages and pages without translations
     */
    protected function savedVariants( PageView $page, Status $status, array $rows ): array
    {
        // the variants of all languages including trashed ones are fetched at once
        return $status !== Status::Imported && $rows !== [] ? $this->variants( $page ) : [];
    }


    /**
     * Creates or updates the variants of the page from the associated articles, categories or menu items.
     *
     * @param list<\stdClass> $rows Associated articles, categories or menu items in other languages
     * @param Joomla\Kind $kind Type of the rows
     * @param array<string, PageView> $variants Variants of the page fetched before by language code
     * @param bool $disabled TRUE if the page is disabled, so its translations are disabled too, FALSE to use their own status
     */
    protected function saveTranslations( PageView $page, array $rows, Joomla\Kind $kind, array $variants, bool $disabled = false ): void
    {
        foreach( $rows as $row ) {
            $this->saveTranslation( $page, Joomla\Translation::of( $row, $kind ), $variants, $disabled );
        }
    }


    /**
     * Creates or updates the variant of the page from an associated article, category or menu item.
     *
     * Variants of the root page use the language code as URL path or the root of their separate domain.
     *
     * @param Joomla\Translation $translation Associated row and the language it's shown in
     * @param array<string, PageView> $variants Variants of the page fetched before by language code
     * @param bool $disabled TRUE if the page is disabled, so the translation is disabled too, FALSE to use its own status
     */
    protected function saveTranslation( PageView $page, Joomla\Translation $translation, array $variants, bool $disabled = false ): void
    {
        $row = $translation->row;
        $status = $disabled ? Pages::STATUS_DISABLED : null;

        if( !( $language = $this->wiring->site->languages->language( $translation->tag ) ) ) {
            return;
        }

        // translations changed in Pagible aren't overwritten
        $existing = $variants[$language['lang']] ?? null;

        if( $this->skipsTranslation( $existing, Joomla\Row::title( $row ), $language['lang'] ) ) {
            return;
        }

        $slug = $page->tag === Pages::TAG_ROOT ? $this->wiring->paths->rootPath( $language ) : $this->run->urls->translatedPath( $translation );
        // translations without own menu item are shown in the menu item of their category in their language
        $variant = $this->run->pages->translation( $translation, $slug, $this->wiring->router->languageRoutes( $translation->tag ), $status );

        if( $variant )
        {
            $this->notice( $variant->translationNotice(), Joomla\Row::title( $row ) . " (/{$slug}) [{$language['lang']}]", $variant->reason );
            $this->saveVariant( $page, $language, $slug, $variant->data, $variant->content, $existing );
        }
    }


    /**
     * Warns about the variants of the import whose Joomla translation isn't imported any more.
     *
     * Removed Joomla associations or translations which aren't imported any more don't delete the variants of the pages,
     * they are kept with their last imported content until they are deleted in Pagible. Only the variants fetched for
     * the translations are checked, so pages which lost all their translations aren't reported. Trashed variants and
     * variants changed in Pagible are ignored.
     *
     * @param list<\stdClass> $rows All associated articles, categories or menu items in other languages
     * @param array<string, PageView> $variants Variants of the page fetched before by language code
     * @param string $subject Title and URL path of the page
     */
    protected function formerTranslations( PageView $page, array $rows, array $variants, string $subject ): void
    {
        $languages = $this->wiring->site->languages;
        $langs = [(string) $page->lang => true, (string) $page->source => true];

        foreach( $rows as $row )
        {
            if( $language = $languages->language( Joomla\Row::language( $row ) ) ) {
                $langs[$language['lang']] = true;
            }
        }

        foreach( $variants as $lang => $variant )
        {
            if( !isset( $langs[$lang] ) && $variant->editor === $this->editor && $variant->getAttribute( 'variant_deleted_at' ) === null ) {
                $this->warn( "  Former translation: {$subject} [{$lang}] (no Joomla translation in this language is imported any more, e.g. its association was removed, delete the variant in Pagible if it's not needed)" );
            }
        }
    }
}
