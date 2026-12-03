<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Illuminate\Support\Collection;


/**
 * Tests the targets of URL and alias menu items with the menu items and routes, before the URLs of the pages are known.
 *
 * @see LinkCheck::linkable()
 */
final readonly class LinkCheck
{
    /**
     * Initializes the object.
     *
     * @param Menu $menu Menu items of the imported menu
     * @param Collection<array-key, \stdClass> $menuItems Published menu items of all menus by ID
     * @param Router $router Joomla routes returning the menu items of the links to views without ID
     * @param (\Closure(int|string): bool)|null $variant Tests if the translated menu item of another menu has a page variant
     *  because it translates a menu item of the imported menu with own page, see Urls::menuVariant(), or NULL if unknown
     */
    public function __construct(
        public Menu $menu,
        public Collection $menuItems,
        public Router $router,
        public ?\Closure $variant = null
    ) {
    }


    /**
     * Returns the check for the URL or alias menu item, which can only point to page variants if it isn't part of the imported menu.
     *
     * The menu items of the imported menu can't point to page variants because CategoryItems selects their pages before the
     * variants are known.
     */
    public function for( \stdClass $menuItem ): self
    {
        if( $this->variant === null || $this->menu->item( $menuItem->id ?? 0 ) === null ) {
            return $this;
        }

        return new self( $this->menu, $this->menuItems, $this->router );
    }


    /**
     * Returns the published menu item of the imported menu or another menu, the one of the imported menu first.
     *
     * @return \stdClass|null Menu item or NULL if there's no published one
     */
    public function item( int $id ): ?\stdClass
    {
        return $this->menu->item( $id ) ?? $this->menuItems->get( $id );
    }


    /**
     * Tests if the menu item gets a page, i.e. it's part of the imported menu or a translation with page variant.
     */
    public function paged( \stdClass $menuItem ): bool
    {
        return $this->menu->item( $menuItem->id ) !== null || ( $this->variant !== null && ( $this->variant )( $menuItem->id ) );
    }


    /**
     * Tests if the target of the URL or alias menu item can be supported, before the URLs of the pages are known.
     *
     * CategoryItems selects the link pages by this check, so only the URL and alias menu items which
     * Links::menuItemLink() can resolve claim URL paths. URL menu items with anchors, without link or with other
     * schemes like "javascript:" aren't supported. Internal links like "index.php?option=com_content&view=featured"
     * are tested like Links::resolve() handles them, see queryLinkable(). Alias menu items must point to another known
     * menu item, which is tested like Links::byMenuItem() resolves it, see targetLinkable(). Aliases and URLs pointing
     * back to a menu item of the chain aren't supported. Whether the article or category of the target is imported
     * isn't known yet, so these targets can still be unresolved by Links::menuItemLink().
     *
     * @param \stdClass $menuItem URL or alias menu item
     * @param array<int|string, true> $seen IDs of the URL and alias menu items of the chain already tested as keys
     */
    public function linkable( \stdClass $menuItem, array $seen = [] ): bool
    {
        $seen[$menuItem->id ?? 0] = true;

        if( MenuItem::type( $menuItem ) === MenuItem::TYPE_ALIAS )
        {
            return $this->itemLinkable( Links::aliasId( $menuItem ), $seen );
        }

        $link = trim( (string) ( $menuItem->link ?? '' ) );

        // Joomla URLs with query string like "index.php?option=com_content&view=article&id=5", see Links::urlTarget()
        if( ( $query = Links::indexQuery( $link ) ) !== null )
        {
            $params = Uri::query( $query[0] );
            return $this->queryLinkable( $params, Row::language( $menuItem ), $seen );
        }

        return Links::supportedUrl( $link );
    }


    /**
     * Tests if linkable() supports the target of the URL or alias menu item, also pointing to page variants if it's allowed to.
     *
     * Only menu items which aren't part of the imported menu can point to the page variants of translated menu items,
     * the ones of the imported menu can't because CategoryItems selects their pages before the variants are known.
     * The same check selects the translations with page variants, see CategoryItems::translationPaged(), and
     * resolves the targets, see Links::menuItemLink(), so both can't diverge.
     *
     * @param \stdClass $menuItem URL or alias menu item
     */
    public function menuLinkable( \stdClass $menuItem ): bool
    {
        return $this->for( $menuItem )->linkable( $menuItem );
    }


    /**
     * Tests if Links::resolve() can resolve the query parameters of an internal link, before the URLs of the pages are known.
     *
     * Like Links::resolve(), links without query parameters to the home page and links to articles, categories and category
     * lists are supported, whether their pages are imported isn't known yet, see Links::directView(). Links to views without ID
     * like the featured articles need the menu item Joomla uses for the view, other links like the ones of other components
     * need a known menu item showing the same, see Links::queryItemId(). Like Links::resolve(), the language parameter replaces the
     * language of the menu item and links with the language only like "index.php?lang=de" show the home page, see Links::queryLanguage().
     *
     * @param array<array-key, mixed> $params Query parameters of the link
     * @param string $tag Joomla language tag of the menu item containing the link
     * @param array<int|string, true> $seen IDs of the URL and alias menu items of the chain already tested as keys
     */
    protected function queryLinkable( array $params, string $tag, array $seen ): bool
    {
        [$params, $tag] = Links::queryLanguage( $params, $tag, $this->router->site->languages );

        if( Links::directView( $params ) !== null ) {
            return true;
        }

        $itemId = Links::queryItemId( $params, $tag, $this );
        return $itemId > 0 && $this->itemLinkable( $itemId, $seen );
    }


    /**
     * Tests if Links::byItemId() can resolve the menu item with the ID, before the URLs of the pages are known.
     *
     * @param int $id ID of the menu item of the imported menu or another menu
     * @param array<int|string, true> $seen IDs of the URL and alias menu items of the chain already tested as keys
     */
    protected function itemLinkable( int $id, array $seen ): bool
    {
        if( isset( $seen[$id] ) || !( $target = $this->item( $id ) ) ) {
            return false;
        }

        return $this->targetLinkable( $target, $seen );
    }


    /**
     * Tests if Links::byMenuItem() can resolve the target menu item, before the URLs of the pages are known.
     *
     * Home pages, articles and categories are supported, URL menu items are tested themselves. Folders, lists of
     * all categories and alias menu items only have own pages if they are part of the imported menu, alias menu
     * items only if they are linkable themselves. Like Urls::menuUrl(), the translations of these menu items
     * use their page variants if they have ones. URL menu items without link or with "#" are folders.
     *
     * @param \stdClass $target Menu item of the imported menu or another menu
     * @param array<int|string, true> $seen IDs of the URL and alias menu items of the chain already tested as keys
     */
    public function targetLinkable( \stdClass $target, array $seen = [] ): bool
    {
        $link = MenuItem::of( $target );
        $paged = $this->paged( $target );

        return match( true ) {
            MenuItem::home( $target ), $link->articleId() !== null => true,
            $link->kind === MenuItem::KIND_FOLDER => $paged,
            MenuItem::type( $target ) === MenuItem::TYPE_URL => $this->linkable( $target, $seen ),
            $link->kind === MenuItem::KIND_LINK => $paged && $this->linkable( $target, $seen ),
            $link->kind === MenuItem::KIND_CATEGORIES && $link->id === null => $paged,
            default => $link->categoryId() !== null,
        };
    }
}
