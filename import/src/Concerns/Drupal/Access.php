<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Drupal;

use Aimeos\Cms\Access as CmsAccess;
use Aimeos\Cms\Import\Drupal;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;


/**
 * Sets the access values of the imported pages and disables the pages of restricted Drupal nodes which failed to import.
 */
trait Access
{
    /** @var array<int, string> URL paths of the nodes whose access is restricted in Drupal by node ID */
    protected array $restricted = [];
    /** @var array<int, array<string, true>> Drupal language codes of the translations imported as disabled variants by node ID */
    protected array $hiddenTranslations = [];


    /**
     * Resets the restricted nodes and hidden translations of a previous run of the command.
     */
    protected function resetRestricted(): void
    {
        $this->restricted = [];
        $this->hiddenTranslations = [];
    }


    /**
     * Sets the access values of the page from the view grants of Drupal's node access modules.
     *
     * The access of the pages isn't changed if no node access module is used or the node is
     * unpublished because Drupal doesn't use the grants of unpublished nodes. The access values of
     * all restricted pages are loaded once, so unchanged access doesn't cause any query.
     *
     * @param array<int, string>|false|null $values Access values from Drupal\Access::node() or FALSE to keep the access
     */
    protected function setAccess( PageView $page, array|false|null $values ): void
    {
        if( $values === false ) {
            return;
        }

        $id = (string) $page->id;
        $values = $values !== null ? CmsAccess::normalize( $values ) : null;

        if( $this->pageAccess( $id ) !== $values ) {
            $this->changeAccess( $id, $values );
        }
    }


    /**
     * Disables the pages of previous imports whose nodes are restricted in Drupal but failed to import.
     *
     * Otherwise, their pages would stay public if the node was public before and the access
     * restrictions couldn't be imported. The variants and their published versions are fetched at once
     * and the variants of a page are disabled together, so a failure leaves the page and its variants enabled.
     */
    protected function protect(): void
    {
        $pageIds = [];

        foreach( $this->restricted as $nid => $slug )
        {
            $page = $this->createdPages->has( $nid ) ? null : $this->pageByPath( $slug );

            if( $page && $page->editor === $this->editor && $page->to === '' && $page->tag !== Pages::TAG_ROOT ) {
                // pages of several nodes are only disabled once
                $pageIds[(string) $page->id] = (string) $page->id;
            }
        }

        $variants = $this->restrictedVariants( $pageIds );
        $published = Pages::publishedVersions( array_map( fn( $variant ) => (string) $variant->variant_id, array_merge( ...array_values( $variants ) ) ) );

        foreach( $variants as $list )
        {
            $path = '/' . ltrim( (string) reset( $list )->path, '/' );

            foreach( $this->disablePage( $path, $list, $published ) as $variant ) {
                $this->warn( '  Disabled /' . ltrim( (string) $variant->path, '/' ) . " [{$variant->lang}] because its Drupal node is restricted but failed to import" );
            }
        }
    }


    /**
     * Returns the enabled variants of the pages saved by previous imports in their languages.
     *
     * Variants changed in Pagible since have another editor and aren't returned.
     *
     * @param array<string, string> $pageIds IDs of the pages
     * @return array<string, non-empty-array<int, PageView>> Pages in the languages of their variants by page ID
     */
    protected function restrictedVariants( array $pageIds ): array
    {
        if( $pageIds === [] ) {
            return [];
        }

        $langs = $views = $variants = [];

        foreach( PageVariant::whereIn( 'page_id', $pageIds )->where( 'editor', $this->editor )->where( 'status', '!=', Pages::STATUS_DISABLED )->get( ['page_id', 'lang'] ) as $item ) {
            $langs[(string) $item->page_id][] = (string) $item->lang;
        }

        // the pages in the languages of the variants are fetched at once, one query per language
        foreach( array_unique( array_merge( ...array_values( $langs ) ) ) as $lang )
        {
            /** @var PageView $view */
            foreach( PageView::language( $lang, true )->whereKey( array_keys( $langs ) )->get() as $view ) {
                $views[(string) $view->id][$lang] = $view;
            }
        }

        foreach( $pageIds as $pageId )
        {
            foreach( $langs[$pageId] ?? [] as $lang )
            {
                if( $view = $views[$pageId][$lang] ?? null ) {
                    $variants[$pageId][] = $view;
                }
            }
        }

        return $variants;
    }
}
