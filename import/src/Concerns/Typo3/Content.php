<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Concerns\Typo3;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\SharedElements;
use Aimeos\Cms\Import\Typo3;
use Illuminate\Support\Collection;
use Aimeos\Cms\DB as CmsDB;


/**
 * Converts the TYPO3 content records of the pages into content and shared elements.
 */
trait Content
{
    /** TYPO3 page in default language whose content is imported, used for links to the current page */
    protected ?object $currentPage = null;

    /** Number of rewritten links to the current page like "t3://page?uid=current" */
    protected int $currentLinks = 0;

    /** Number of the shared elements per TYPO3 content record which are fetched in advance, the others are fetched when the record is converted */
    protected const SHARED_POSITIONS = 4;

    /** @var array<string, array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>}> References to the shared elements by TYPO3 content and language */
    protected array $shared = [];

    /** @var array<string, array<string, \Aimeos\Cms\Models\Element|null>> Prefetched shared elements of the upcoming pages by name and language, NULL if used since */
    protected array $sharedElements = [];


    /**
     * Keeps only the last references to the shared elements before the batch is committed.
     *
     * The shared elements of other TYPO3 content are found by their name again when they are used.
     */
    #[\Override]
    protected function committing(): void
    {
        parent::committing();
        $this->shared = Database::limit( $this->shared, static::PREFETCH_SIZE );
    }


    /**
     * Builds content elements array from TYPO3 tt_content records.
     *
     * @param Collection<int, mixed> $records Content records returned by Records::page()
     * @param Typo3\Content $typo3 Converter of the content elements
     * @param string $lang Language code of the content elements
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>}
     */
    protected function buildContent( Collection $records, Typo3\Content $typo3, string $lang ): array
    {
        $elements = $fileIds = $elementIds = $anchors = [];

        // the file references of all content elements of the page and the files of previous imports are fetched at once
        $this->prefetchFiles( $this->prefetchRecords( $typo3, $records ), false );

        foreach( $records as $record )
        {
            $result = $this->attempt( 'content element [' . ( $record->uid ?? '?' ) . ']', fn() => $this->convert( $record, $typo3, $lang ) );

            if( $result )
            {
                // links to the TYPO3 content anchors like "#c123" point to the first element of the record, translations use the anchor of their source
                $anchor = Typo3\Urls::anchor( (int) ( $record->l18n_parent ?? 0 ) ?: (int) ( $record->uid ?? 0 ) );

                if( isset( $result['elements'][0] ) && !isset( $anchors[$anchor] ) ) {
                    $result['elements'][0]['id'] = $anchors[$anchor] = $anchor;
                }

                $group = $this->groups[(int) ( $record->_pagible_column ?? 0 )] ?? null;
                $elements = array_merge( $elements, $group ? array_map( fn( $element ) => array_replace( $element, ['group' => $group] ), $result['elements'] ) : $result['elements'] );
                $fileIds = array_merge( $fileIds, $result['fileIds'] );
                $elementIds = array_merge( $elementIds, $result['elementIds'] );
            }
        }

        return [
            'elements' => $elements,
            'fileIds' => array_values( array_unique( $fileIds ) ),
            'elementIds' => array_values( array_unique( $elementIds ) ),
        ];
    }


    /**
     * Fetches the file references and the Bootstrap Package items of the content records at once.
     *
     * @param Typo3\Content $typo3 Converter of the content elements
     * @param Collection<int, mixed> $records Content records returned by Records::page()
     * @return array<int, string> Unique source URLs or paths of the files referenced by the content records
     */
    protected function prefetchRecords( Typo3\Content $typo3, Collection $records ): array
    {
        $typo3->refs()->prefetch( $records );
        return $this->files->paths( $typo3->refs()->references(), $typo3->refs()->texts( $records ) );
    }


    /**
     * Fetches the existing shared elements of the content records at once and replaces the ones fetched before.
     *
     * The number of elements of a record is only known after converting it, so the elements of the first
     * positions are fetched for all languages. Names without element in a language are known to be missing.
     *
     * @param Collection<int, mixed> $records Content records of the upcoming pages and the targets of their shortcuts
     */
    protected function prefetchShared( Collection $records ): void
    {
        $names = [];

        foreach( $this->records->shared( $records ) as $record )
        {
            for( $position = 0; $position < static::SHARED_POSITIONS; $position++ ) {
                $names[] = $this->sharedElementName( $record, $position );
            }
        }

        $this->sharedElements = [];
        $names = array_values( array_unique( $names ) );
        $this->sharedElements = SharedElements::fetch( $names, $this->editor ) + array_fill_keys( $names, [] );
    }


    /**
     * Returns the existing shared elements for the names in the language and fetches the ones not prefetched at once.
     *
     * The prefetched elements are only used once because the element may be changed or rolled back afterwards.
     *
     * @param array<int, string> $names Names of the shared elements
     * @param string $lang Pagible language code
     * @return array<string, \Aimeos\Cms\Models\Element|false> Existing element or FALSE if there's none by name
     */
    protected function sharedElements( array $names, string $lang ): array
    {
        $result = $missing = [];

        foreach( $names as $name )
        {
            if( isset( $this->sharedElements[$name] ) && ( !array_key_exists( $lang, $this->sharedElements[$name] ) || $this->sharedElements[$name][$lang] ) )
            {
                $result[$name] = $this->sharedElements[$name][$lang] ?? false;
                $this->sharedElements[$name][$lang] = null;
            }
            else
            {
                $missing[] = $name;
            }
        }

        $found = $missing ? SharedElements::fetch( $missing, $this->editor, $lang ) : [];

        foreach( $missing as $name ) {
            $result[$name] = $found[$name][$lang] ?? false;
        }

        return $result;
    }


    /**
     * Returns the rewriter for the files and links in the HTML of the content elements.
     *
     * Links to pages in another language, e.g. "t3://page?uid=1&_language=2", point to the page in that language.
     *
     * @param array{uid: int, source: string, chain?: array<int, int>}|null $translation TYPO3 language of translated content or NULL for the source content
     */
    protected function rewriter( ?array $translation = null ): Typo3\Links
    {
        return new Typo3\Links(
            fn( string $url ) => $this->attempt( "file {$url}", fn() => $this->files->html( $url ) ),
            function( int $uid, string $fragment, ?int $langUid = null ) use ( $translation ) {
                // links to the current page depend on the page showing the content
                $this->currentLinks += $uid === 0 ? 1 : 0;

                return ( $uid = $uid ?: (int) ( $this->currentPage->uid ?? 0 ) ) > 0
                    ? $this->urls->page( $uid, $fragment, $this->linkTranslation( $uid, $langUid, $translation ) ) : null;
            },
            fn( int $uid ) => $this->attempt( "file [{$uid}]", fn() => ( $sysFile = $this->files->byUid( $uid ) ) ? $this->files->file( $sysFile ) : null ),
            $this->files->pattern(),
            fn( int $storage, string $identifier ) => $this->attempt( "file {$storage}:{$identifier}", fn() => $this->files->file(
                $this->files->byIdentifier( $storage, $identifier )
                    ?? (object) ['storage' => $storage, 'identifier' => $identifier, 'name' => basename( $identifier )]
            ) ),
            fn( string $message ) => $this->warn( $message ),
            $this->files->isLocal( ... )
        );
    }


    /**
     * Returns the TYPO3 language a link to the page points to.
     *
     * Links to translations on another domain than the one of the content, e.g. from content on "example.com"
     * to the French translation on "example.fr", contain the domain of the translation for absolute URLs.
     *
     * @param int|null $langUid Language UID of the link, e.g. from "_language=2", or NULL for the language of the content
     * @param array{uid: int, source: string, chain?: array<int, int>}|null $translation TYPO3 language of the content
     * @return array{uid: int, source: string, chain?: array<int, int>, domain?: string}|null TYPO3 language of the link target or NULL for the default language
     */
    protected function linkTranslation( int $uid, ?int $langUid, ?array $translation ): ?array
    {
        if( $langUid === null || $langUid === ( $translation['uid'] ?? 0 ) ) {
            return $translation;
        }

        $source = $translation['source'] ?? '';

        if( $langUid === 0 ) {
            return $source !== '' ? ['uid' => 0, 'source' => $source] : null;
        }

        if( !( $page = $this->tree->page( $uid ) ) ) {
            return ['uid' => $langUid, 'source' => $source, 'chain' => $this->site->chain( $langUid )];
        }

        $link = ['uid' => $langUid, 'source' => $source, 'chain' => $this->site->chain( $langUid, $this->site->siteRoot( $page ) )];

        if( ( $domain = $this->languageDomain( $page, $langUid ) ) !== $this->languageDomain( $this->currentPage ?? $page, $translation['uid'] ?? 0 ) ) {
            $link['domain'] = $domain;
        }

        return $link;
    }


    /**
     * Returns the domain of the TYPO3 page in the given language.
     *
     * Translations without own domain are on the domain of the page in default language.
     *
     * @param int $langUid TYPO3 language UID, 0 for the default language
     */
    protected function languageDomain( object $t3Page, int $langUid ): string
    {
        $language = $langUid > 0 ? $this->site->translationLanguages( $t3Page, [$langUid] )[$langUid] ?? null : null;

        return ( $language['domain'] ?? '' ) ?: $this->site->domainOf( $t3Page );
    }


    /**
     * Converts the tt_content record and stores its elements as shared elements if it's referenced by other pages.
     *
     * @param Typo3\Content $typo3 Converter of the content element
     * @param string $lang Language code of the content element
     * @return array{elements: array<int, array<string, mixed>>, fileIds: array<int, string>, elementIds: array<int, string>}|null
     */
    protected function convert( object $record, Typo3\Content $typo3, string $lang ): ?array
    {
        // content shown on several pages is converted and stored only once per language
        $key = isset( $record->_pagible_shared ) ? $this->sharedElementName( $record, 0 ) . '/' . $lang : null;

        if( $key && isset( $this->shared[$key] ) ) {
            return $this->shared[$key];
        }

        $currentLinks = $this->currentLinks;

        if( !( $result = $typo3->convert( $record ) ) ) {
            return null;
        }

        // content linking to the current page isn't shared because the links differ on each page
        if( !$key || $this->currentLinks > $currentLinks ) {
            return ['elements' => $result['elements'], 'fileIds' => $result['fileIds'] ?? [], 'elementIds' => []];
        }

        $names = array_map( fn( $position ) => $this->sharedElementName( $record, $position ), array_keys( $result['elements'] ) );
        $existing = $this->sharedElements( $names, $lang );

        // the shared elements of the record are stored together or not at all
        $elementIds = CmsDB::connection()->transaction( fn() => array_map(
            fn( $name, $element ) => SharedElements::save( $name, $lang, $element, $result['fileIds'] ?? [], $this->editor, $existing[$name] ),
            $names, $result['elements']
        ) );
        $references = array_map( fn( $id ) => ['type' => 'reference', 'refid' => $id, 'group' => 'main'], $elementIds );

        return $this->shared[$key] = ['elements' => $references, 'fileIds' => [], 'elementIds' => $elementIds];
    }


    /**
     * Returns the persistent, source-specific name used to find shared elements on re-import.
     */
    protected function sharedElementName( object $record, int $position ): string
    {
        return sprintf(
            'TYPO3 element %s/%d/%d/%d',
            substr( sha1( $this->connection ), 0, 12 ),
            (int) ( $record->_pagible_shared_page ?? $record->pid ?? 0 ),
            (int) ( $record->_pagible_shared_uid ?? $record->uid ?? 0 ),
            $position
        );
    }
}
