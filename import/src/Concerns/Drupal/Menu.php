<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Drupal;

use Aimeos\Cms\Import\Drupal;
use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Pages;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Import\Tally;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;


/**
 * Imports the pages of the Drupal menu tree including the menu links to other targets and the Views pages.
 */
trait Menu
{
    /** Number of processed nodes after which the progress is shown */
    protected const PROGRESS_SIZE = 100;

    /** Counts of the imported menu links which don't point to nodes */
    protected Tally $linkTally;
    /** @var array<string, bool> Domains and URL paths used by the menu link pages of this import */
    protected array $linkPaths = [];
    /** @var array<string, bool> URL paths of the Views pages linked in the menu */
    protected array $placeholders = [];
    /** @var array<int, bool> IDs of the nodes which failed to import, so they aren't rendered again for other parents */
    protected array $failedNodes = [];
    /** @var array<int, bool> IDs of the not imported nodes whose child links are already imported below the parent */
    protected array $skippedNodes = [];
    /** @var array<string, array<string, PageView>> Variants of the parent pages whose menu links are imported by page ID */
    protected array $parentVariants = [];
    /** Number of processed nodes */
    protected int $processed = 0;


    /**
     * Resets the menu state of a previous run of the command.
     */
    protected function resetMenu(): void
    {
        $this->linkTally = new Tally();
        $this->linkPaths = $this->placeholders = $this->failedNodes = $this->skippedNodes = $this->parentVariants = [];
        $this->processed = 0;
    }


    /**
     * Imports the node and its menu children recursively unless already imported.
     *
     * If the node isn't imported, e.g. because it's unpublished or failed, its menu children are imported below the parent.
     */
    protected function importTree( int $nid, PageView $parent ): void
    {
        $node = $this->nodes->get( $nid );

        if( $this->createdPages->has( $nid ) ) {
            return;
        }

        if( !$node || isset( $this->failedNodes[$nid] ) )
        {
            $this->importSkipped( $nid, $parent );
            return;
        }

        $page = $this->transaction( "[{$node->nid}] {$node->title}", fn() => $this->importNode( $node, $parent ) );
        $this->data->forget( $nid );

        if( !$page ) {
            $this->failedNodes[$nid] = true;
        }

        if( ++$this->processed % static::PROGRESS_SIZE === 0 ) {
            $this->info( "Processed {$this->processed} of {$this->nodes->count()} nodes." );
        }

        if( $page ) {
            $this->importChildren( Drupal\Tree::nodeKey( $nid ), $page );
        } else {
            $this->importSkipped( $nid, $parent );
        }
    }


    /**
     * Imports the menu children of the node which isn't imported below the parent once.
     */
    private function importSkipped( int $nid, PageView $parent ): void
    {
        if( isset( $this->skippedNodes[$nid] ) ) {
            return;
        }

        $this->skippedNodes[$nid] = true;

        // the variants of the parent page are kept for its other menu links
        foreach( $this->tree->children( Drupal\Tree::nodeKey( $nid ) ) as $link ) {
            $this->importLink( $link, $parent );
        }
    }


    /**
     * Imports the menu links below the parent menu link.
     *
     * @param string $key Key of the parent menu link, e.g. "node:42" or "link:<uuid>"
     */
    protected function importChildren( string $key, PageView $parent ): void
    {
        foreach( $this->tree->children( $key ) as $link ) {
            $this->importLink( $link, $parent );
        }

        // the variants of the parent page are only shared by its menu links
        unset( $this->parentVariants[(string) $parent->id] );
    }


    /**
     * Imports the node of the menu link or a redirect page for links to other targets.
     *
     * If the target can't be imported, the child links are imported below the parent.
     *
     * @param array{nid: int|null, uuid: string, title: string, uri: string} $link Menu link
     */
    protected function importLink( array $link, PageView $parent ): void
    {
        if( $link['nid'] )
        {
            $this->importTree( $link['nid'], $parent );
            return;
        }

        $result = $this->importLinkPage( $link, $parent );

        $this->linkTally->add( $result['status'] ?? null );
        $this->importChildren( Drupal\Tree::linkKey( $link['uuid'] ), $result['page'] ?? $parent );
    }


    /**
     * Imports the page of a menu link which doesn't point to a node.
     *
     * Links to external URLs or existing pages become redirect pages shown in the navigation.
     * Links to Views pages become disabled placeholder pages using the URL of the Views page.
     *
     * @param array{nid: int|null, uuid: string, title: string, uri: string} $link Menu link
     * @return array{page: PageView, status: Status}|null Page and its status, NULL if the target isn't imported or the page failed
     */
    private function importLinkPage( array $link, PageView $parent ): ?array
    {
        $to = $this->redirects->target( $link['uri'], $this->createdPath( ... ) );
        $target = str_starts_with( $to, '/' ) ? $this->pageByPath( $to ) : null;

        if( ( $to === '' || str_starts_with( $to, '/' ) && !$target ) && ( $view = $this->views->find( $link['uri'] ) ) )
        {
            $this->placeholders[$view['path']] = true;
            return $this->transaction( "Views page {$view['path']}", fn() => $this->importView( $link, $view, $parent ) );
        }

        if( $to === '' || str_starts_with( $to, '/' ) && ( !$target || $target->to !== '' ) )
        {
            $this->warn( "  Skipped menu link: {$link['title']} ({$link['uri']}), target isn't imported" );
            return null;
        }

        $path = $this->linkPath( $link['title'] ?: $link['uuid'], $parent->tag !== Pages::TAG_ROOT ? trim( (string) $parent->path, '/' ) : '', $this->domain );
        $result = $this->transaction( "menu link {$link['title']}", function() use ( $link, $path, $to, $parent ) {
            if( $result = $this->importRedirect( $path, $to, $parent, $this->pageByPath( $path ), $link['title'], Pages::STATUS_PUBLISHED ) ) {
                $this->saveLinkTranslations( $link, $to, $result['page'], $parent, $result['status'] === Status::Imported );
            }

            return $result;
        } );

        if( $result ) {
            $this->info( '  ' . $result['status']->label() . " menu link: {$link['title']} (/{$path} → {$to})" );
        }

        return $result;
    }


    /**
     * Creates a disabled placeholder page for the Views page linked in the menu.
     *
     * The content of Views pages can't be imported, so editors have to add it and enable the page.
     * Placeholder pages of previous imports are kept as they are, only moved below the parent page. Pages at the
     * URL of the Views page which were never saved by the import belong to other editors and aren't used.
     *
     * @param array{nid: int|null, uuid: string, title: string, uri: string} $link Menu link
     * @param array{id: string, display: string, label: string, path: string} $view Views page
     * @return array{page: PageView, status: Status}|null Page and imported or unchanged, NULL if the URL is used by another page
     */
    protected function importView( array $link, array $view, PageView $parent ): ?array
    {
        $name = $link['title'] ?: $view['label'];

        $page = $this->pageByPath( $view['path'] );

        // translations aren't found by their path but their URLs can't be used by new pages
        if( !$page && $this->usedByTranslation( $view['path'] ) )
        {
            $this->warn( "  Skipped placeholder page: {$name} (/{$view['path']}) for the Views page \"{$view['id']}\" (URL is used by another page)" );
            return null;
        }

        if( !$page )
        {
            $page = $this->createPage( $this->pageData( $name, $view['path'], Pages::STATUS_DISABLED ), Elements::merge(), $parent );
            $this->markSaved( $page->variant_id );
            $this->warn( "  Created disabled placeholder page: {$name} (/{$view['path']}) for the Views page \"{$view['id']}\", add its content in Pagible and enable it" );
            $this->saveViewTranslations( $link, $view, $page, true );

            return ['page' => $page, 'status' => Status::Imported];
        }

        // pages of other editors are only placeholders changed in Pagible if the import saved a version of them before
        if( $page->to !== '' || $page->lang !== $this->lang
            || $page->editor !== $this->editor && ( $page->trashed() || !$page->versions()->where( 'editor', $this->editor )->exists() ) )
        {
            $this->warn( "  Skipped placeholder page: {$name} (/{$view['path']}) for the Views page \"{$view['id']}\" (URL is used by another page)" );
            return null;
        }

        // placeholder pages changed in Pagible stay where they are
        if( $page->editor === $this->editor )
        {
            $page = $this->restore( $page );
            $this->markSaved( $page->variant_id );

            $this->moveBelow( $page, $parent );

            $this->saveViewTranslations( $link, $view, $page );
        }

        $this->info( "  Unchanged placeholder page: {$name} (/{$view['path']})" );
        return ['page' => $page, 'status' => Status::Unchanged];
    }


    /**
     * Creates the disabled variants of the placeholder page in the languages of the imported translations.
     *
     * The variants use the translated title of the menu link and the path of the Views page with the
     * language prefix like in Drupal. Variants changed in Pagible since, e.g. enabled ones, are kept.
     *
     * @param array{nid: int|null, uuid: string, title: string, uri: string} $link Menu link
     * @param array{id: string, display: string, label: string, path: string} $view Views page
     * @param PageView $page Placeholder page
     * @param bool $created TRUE if the page has just been created and has no variants in other languages yet
     */
    protected function saveViewTranslations( array $link, array $view, PageView $page, bool $created = false ): void
    {
        $rows = $this->linkTranslations( $link['uuid'], fn( ?string $title ) => ( $title ?? '' ) ?: $link['title'] ?: $view['label'] );

        // the variants of all languages including trashed ones are fetched at once
        $this->saveVariants( $this->langcodes && !$created ? $this->variants( $page ) : [], $rows, function( array $row, ?PageView $existing ) use ( $view, $page )
        {
            $path = trim( $this->languages->prefix( $row['langcode'] ) . '/' . $view['path'], '/' );
            return $this->saveVariant( $page, $row['language'], $path, $this->pageData( $row['title'], $path, Pages::STATUS_DISABLED ), Elements::merge(), $existing );
        } );
    }


    /**
     * Returns the translations of the menu link in the languages of the imported translations.
     *
     * @param string $uuid UUID of the menu link
     * @param \Closure(string|null): string $title Returns the title of the variant from the translated title of the menu link or NULL if there's none
     * @return list<array{language: array{lang: string, domain: string}, title: string, langcode: string}> Language, title and Drupal language code of each translation
     */
    private function linkTranslations( string $uuid, \Closure $title ): array
    {
        // the language codes don't contain the one of the imported pages
        return $this->translationRows( $this->langcodes, fn( string $langcode ) => $langcode,
            fn( string $langcode, array $language ) => ['language' => $language, 'title' => $title( $this->tree->title( $uuid, $langcode ) ), 'langcode' => $langcode] );
    }


    /**
     * Warns about the Views pages which aren't linked in the menu and therefore not imported.
     */
    protected function reportViews(): void
    {
        $skipped = [];

        foreach( $this->views->all() as $path => $view )
        {
            if( !isset( $this->placeholders[$path] ) && !$this->pageByPath( $path ) ) {
                $skipped[] = "/{$path} ({$view['id']})";
            }
        }

        if( $skipped ) {
            $this->warn( 'Skipped ' . count( $skipped ) . ' Views pages which are not in the menu, add their content in Pagible if needed: ' . implode( ', ', $skipped ) );
        }
    }


    /**
     * Returns an URL path for the page of a menu link which isn't used by other menu links of this import.
     *
     * @param string $title Title of the menu link
     * @param string $base URL path of the parent page without slashes or empty string below the root page
     * @param string $domain Domain of the page
     */
    protected function linkPath( string $title, string $base, string $domain ): string
    {
        $base = $base !== '' ? $base . '/' : '';
        $slug = Utils::slugify( $title ) ?: 'link';
        $path = $base . $slug;

        for( $i = 2; isset( $this->linkPaths["{$domain}:{$path}"] ); $i++ ) {
            $path = "{$base}{$slug}-{$i}";
        }

        $this->linkPaths["{$domain}:{$path}"] = true;
        return $path;
    }


    /**
     * Creates or updates the variants of the menu link page in the languages of the imported translations.
     *
     * The variants use the translated title of the menu link if available and are placed below the
     * variant of the parent page in the same language. Internal targets point to the page of the
     * same language if it exists, e.g. "/de/shop" instead of "/shop".
     *
     * @param array{nid: int|null, uuid: string, title: string, uri: string} $link Menu link
     * @param string $to Redirect target of the menu link page
     * @param PageView $page Page of the menu link
     * @param PageView $parent Parent page
     * @param bool $created TRUE if the page has just been created and has no variants in other languages yet
     */
    protected function saveLinkTranslations( array $link, string $to, PageView $page, PageView $parent, bool $created = false ): void
    {
        if( !$this->langcodes ) {
            return;
        }

        // the variants of the page and its parent and the pages of the translated targets are fetched at once,
        // the variants of the parent page are reused for its other menu links
        $variants = $created ? [] : $this->variants( $page );
        $parents = $this->parentVariants[(string) $parent->id] ??= $this->variants( $parent );
        $targets = [];

        foreach( $this->langcodes as $langcode ) {
            $targets[$langcode] = '/' . trim( $this->languages->prefix( $langcode ) . $to, '/' );
        }

        $paths = str_starts_with( $to, '/' ) ? array_map( fn( $path ) => trim( $path, '/' ), array_values( array_diff( $targets, [$to] ) ) ) : [];
        $found = Pages::byPaths( $this->domain, $paths );

        $rows = $this->linkTranslations( $link['uuid'], fn( ?string $title ) => $title ?? $link['title'] );

        $this->saveVariants( $variants, $rows, function( array $row, ?PageView $existing ) use ( $link, $to, $page, $parents, $targets, $found )
        {
            $language = $row['language'];
            $variant = $parents[$language['lang']] ?? null;
            $base = $variant && $variant->getAttribute( 'variant_deleted_at' ) === null ? trim( (string) $variant->path, '/' ) : $this->languages->prefix( $row['langcode'] );
            $path = $this->linkPath( $row['title'] ?: $link['uuid'], $base, $language['domain'] ?: $this->domain );

            $prefixed = $targets[$row['langcode']];
            $target = str_starts_with( $to, '/' ) && $prefixed !== $to && isset( $found[trim( $prefixed, '/' )] ) ? $prefixed : $to;

            return $this->saveVariant( $page, $language, $path, ['to' => $target] + $this->pageData( $row['title'], $path, Pages::STATUS_PUBLISHED ), Elements::merge(), $existing );
        } );
    }
}
