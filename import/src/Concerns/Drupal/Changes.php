<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Drupal;

use Aimeos\Cms\Import\Drupal;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Models\PageVariant;
use Aimeos\Cms\Models\PageView;


/**
 * Keeps the pages of the Drupal nodes which weren't changed since the date of the --since option.
 */
trait Changes
{
    /**
     * Returns the last modification timestamps of the nodes including their translations and draft revisions.
     *
     * Nodes whose menu links, terms or media were changed since the date are returned as changed too.
     *
     * @param array<int, int> $nids Node IDs
     * @param int $since Timestamp of the --since option
     * @return array<int, int> Timestamps by node ID
     */
    protected function fetchChanged( array $nids, int $since ): array
    {
        if( !$this->schema->hasColumn( 'node_field_data', 'changed' ) ) {
            $this->warn( 'No modification dates of the Drupal nodes found, all nodes are imported.' );
            return [];
        }

        $changed = $this->reader->changed( $nids );

        foreach( $this->reader->changedNodes( $since, $this->menuName(), fn( \stdClass $link ) => $this->urls->linkNid( $link ), $this->referenceFields() ) as $nid ) {
            $changed[$nid] = max( $changed[$nid] ?? 0, $since );
        }

        return $changed;
    }


    /**
     * Returns the fields which reference custom blocks or media or may embed them.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> Entity type, field name and "block_content", "media" or "text" by field table
     */
    protected function referenceFields(): array
    {
        $fields = [];

        foreach( $this->schema->fieldStorages() as $key => $storage )
        {
            [$type, $field] = explode( '.', $key, 2 );
            $target = (string) ( $storage['settings']['target_type'] ?? '' );

            if( $storage['type'] === 'entity_reference' && in_array( $target, ['block_content', 'media'], true ) ) {
                $fields[$this->schema->fieldTable( $type, $field )] = [$type, $field, $target];
            } elseif( in_array( $storage['type'], Drupal\Schema::TEXT_TYPES, true ) ) {
                $fields[$this->schema->fieldTable( $type, $field )] = [$type, $field, 'text'];
            }
        }

        return $fields;
    }


    /**
     * Updates the shared elements of the custom blocks changed since the date of the --since option.
     *
     * The blocks are only updated when the pages showing them are rendered otherwise, which doesn't
     * happen for the pages of unchanged nodes. If the number of shared elements of a block changed,
     * the pages showing it are rendered again to reference them.
     */
    protected function refreshBlocks(): void
    {
        if( $this->since === null || !( $uuids = $this->reader->changedBlocks( $this->since ) ) ) {
            return;
        }

        $langcodes = $this->nodes->pluck( 'langcode' )->map( strval( ... ) )->merge( $this->langcodes )->unique()->all();

        foreach( $this->blocks->refresh( $uuids, $langcodes, $this->nodes, $this->transaction( ... ) ) as $nid ) {
            $this->changed[$nid] = $this->since;
        }
    }


    /**
     * Keeps the page of a node which wasn't changed since the date of the --since option.
     *
     * The page is only moved below the new parent page and its dates and access are updated. The page
     * variants of its translations imported before are kept too, unless the URL alias or the language domain
     * of a translation changed, which doesn't change the translation itself, or a variant is missing or trashed.
     * Then the translations are saved again, which creates the missing variants and restores the trashed ones.
     * Missing and moved variants whose URL is used by another page are skipped by saveVariant() in every run,
     * so they don't cause rendering the translations again.
     *
     * @param object{nid: int, title: string, status: int, created?: int, changed?: int, langcode?: string} $node
     * @param array<int, string>|false|null $access Access values from Drupal\Access::node() for setAccess() or FALSE to keep the access
     */
    protected function keep( object $node, PageView $page, PageView $parent, string $slug, array|false|null $access ): PageView
    {
        $this->moveBelow( $page, $parent );

        $this->touch( $page, $node );
        $this->setAccess( $page, $access );

        $langcodes = array_keys( $this->translated[$node->nid] ?? [] );
        // the variants of all languages are fetched at once instead of one query per translation
        $variants = count( $langcodes ) ? $this->variants( $page ) : [];
        $moved = false;

        foreach( $langcodes as $langcode )
        {
            $language = $this->languages->language( (string) $langcode );

            if( !$language || $language['lang'] === $this->lang || ( $variant = $variants[$language['lang']] ?? null ) && $variant->editor !== $this->editor ) {
                continue;
            }

            if( $variant ) {
                $this->markSaved( $variant->variant_id );
            }

            // term pages don't link to the translations kept as disabled variants, see saveTranslations()
            if( $variant && empty( $variant->status ) ) {
                $this->hiddenTranslations[$node->nid][(string) $langcode] = true;
            }

            // translations whose URL alias or language domain changed since aren't changed themselves, the URL is the one of Variants::save()
            $domain = $language['domain'] !== '' ? $language['domain'] : (string) $page->domain;
            $path = trim( $this->urls->translationSlug( (object) ['nid' => $node->nid, 'langcode' => (string) $langcode, 'title' => $this->translated[$node->nid][$langcode]] ), '/' );

            // published translations restricted further than the page since are disabled by saveTranslations()
            if( !$moved && $variant && !empty( $variant->status ) && $this->access->stricter( $node, (string) $langcode ) ) {
                $moved = true;
            }

            // missing variants are created and trashed ones restored by Variants::save() like by an import without --since
            if( $moved || $variant && $variant->getAttribute( 'variant_deleted_at' ) !== null ) {
                $moved = true;
            } elseif( !$variant || (string) $variant->domain !== $domain || (string) $variant->path !== $path ) {
                $moved = !$this->usedVariantUrl( $domain, $path, $variant );
            }
        }

        if( $moved ) {
            $this->saveTranslations( $node, $page );
        }

        return $this->imported( $node->nid, $page, $node->title, $slug, Status::Unchanged );
    }


    /**
     * Tests if the URL of a missing or moved variant is used by another page like Variants::save() does.
     *
     * @param string $domain Domain of the translation
     * @param string $path URL path of the translation without slashes
     * @param PageView|null $variant Existing variant of the page in the language of the translation or NULL if there's none
     */
    protected function usedVariantUrl( string $domain, string $path, ?PageView $variant ): bool
    {
        return PageVariant::withTrashed()->where( 'domain', $domain )->where( 'path', $path )
            ->when( $variant?->variant_id, fn( $query, $id ) => $query->whereKeyNot( $id ) )->exists();
    }
}
