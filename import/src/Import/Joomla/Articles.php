<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;


/**
 * Joomla articles imported as pages or translations, selected by Index::articles().
 *
 * Only the IDs, category IDs, times, menu items, visibility and URL paths of the articles are kept because there can
 * be many articles.
 *
 * ArticleRoutes: routes of the articles (Kind::Article->value) and the translated articles (Kind::ARTICLE_TRANSLATION) by ID,
 * unlike the routes collected by Index::collect(), which only contain the RoutePath objects of the not associated articles by ID.
 * The routes of the translated articles are the URL paths Joomla uses in the sites of their languages and their Joomla
 * language tags, e.g. "de-DE", which are claimed in the domains of their languages by UrlAssignment.
 *
 * @phpstan-type ArticleRoutes array{a: array<int|string, RoutePath>, ta: array<int|string, array{path: string, tag: string}>}
 */
final readonly class Articles
{
    /**
     * Initializes the object.
     *
     * @param array<int|string, int> $categoryIds Category IDs of the articles imported as pages by article ID ordered by their position in the categories
     * @param array<int|string, list<int|string>> $translations IDs of the translations by article ID
     * @param array<int|string, int> $times Modification times of the articles and translations by ID, only if requested
     * @param array<int|string, \stdClass> $items Menu items Joomla uses for the articles and translations by ID
     * @param array<int|string, bool> $visible IDs of all articles Joomla shows as keys, also the skipped ones and the translations
     * @param ArticleRoutes $routes URL paths Joomla uses or NULL and aliases of the articles (Kind::Article) and URL paths and language tags
     *  of the translations (Kind::ARTICLE_TRANSLATION) by ID, both ordered by ID, so the paths stay the same in the next imports
     */
    public function __construct(
        public array $categoryIds,
        public array $translations,
        public array $times,
        public array $items,
        public array $visible,
        public array $routes
    ) {
    }


    /**
     * Returns if the article is imported as page.
     *
     * @param int|string $id Joomla article ID
     * @return bool TRUE if the article is imported as page, FALSE if not
     */
    public function imports( int|string $id ): bool
    {
        return isset( $this->categoryIds[$id] );
    }


    /**
     * Returns if Joomla uses a menu item for the article or translation.
     *
     * @param int|string $id Joomla article ID
     * @return bool TRUE if a menu item exists for the article, FALSE if not
     */
    public function hasMenuItem( int|string $id ): bool
    {
        return isset( $this->items[$id] );
    }


    /**
     * Returns the IDs of the translations of the article.
     *
     * @param int|string $id Joomla article ID
     * @return list<int|string> IDs of the translations, empty if there are none
     */
    public function translationIds( int|string $id ): array
    {
        return $this->translations[$id] ?? [];
    }
}
