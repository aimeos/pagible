<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Html;
use Aimeos\Cms\Utils;


/**
 * Resolves the Pagible URLs of TYPO3 pages and the targets of TYPO3 shortcut and external URL pages.
 *
 * The translation passed to the methods is the TYPO3 language of the content which is built:
 * its UID, the domain of the source page if the translation is on a separate domain and
 * optionally the UIDs of the fallback languages of the site configuration in their order. Links to
 * translations on another domain than the content contain the domain of the translation too.
 *
 * @phpstan-type Translation array{uid: int, source: string, chain?: array<int, int>, domain?: string}|null
 */
class Urls
{
    /**
     * @param Tree $tree TYPO3 page tree with the pages and the targets of shortcuts to subpages
     * @param array<int, array<int, string>> $slugs URL paths of the TYPO3 page translations by the UID of the page in default language and the language UID
     */
    public function __construct( protected Tree $tree, protected array $slugs )
    {
    }


    /**
     * Returns the Pagible path for a TYPO3 page UID or NULL if the page is unknown or has no target.
     *
     * @param Translation $translation
     */
    public function page( int $uid, string $fragment = '', ?array $translation = null ): ?string
    {
        // spacers, folders and recyclers aren't imported, backend user sections and pages for frontend users aren't linked by TYPO3
        if( !( $page = $this->tree->page( $uid ) ) || !Tree::linkable( $page ) ) {
            return null;
        }

        $url = $this->redirects( $page )
            ? $this->destination( $page, $translation, [] )
            : $this->url( $page, $translation );

        if( $url === '' ) {
            return null;
        }

        return $url . ( ( $fragment = self::fragment( $fragment ) ) !== '' ? '#' . $fragment : '' );
    }


    /**
     * Resolves the redirect target of TYPO3 external URL, shortcut and mount point pages.
     *
     * @param Translation $translation TYPO3 language of the translated page or NULL for the default language
     */
    public function redirect( object $t3Page, ?array $translation = null ): string
    {
        return $this->redirects( $t3Page ) ? $this->destination( $t3Page, $translation, [] ) : '';
    }


    /**
     * Tests if the TYPO3 page redirects to another page or URL instead of showing its own content.
     *
     * Mount points only show the mounted page if "mount_pid_ol" is set, otherwise their own content is shown.
     */
    public function redirects( object $t3Page ): bool
    {
        return match( (int) ( $t3Page->doktype ?? 1 ) ) {
            Tree::EXTERNAL, Tree::SHORTCUT => true,
            Tree::MOUNT_POINT => !empty( $t3Page->mount_pid_ol ),
            default => false,
        };
    }


    /**
     * Returns the ID of the first Pagible element of the TYPO3 content record, which replaces its anchor like "c123".
     *
     * The ID is derived from the UID, so links to content elements of pages imported later can be rewritten too.
     */
    public static function anchor( int $uid ): string
    {
        return Elements::stableId( hash( 'sha256', 'typo3-content:' . $uid, true ) );
    }


    /**
     * Returns the fragment of the URL, the anchors of the TYPO3 content records like "c123" are replaced by the IDs of their elements.
     */
    public static function fragment( string $fragment ): string
    {
        $fragment = ltrim( $fragment, '#' );
        return preg_match( '/^c(\d+)$/D', $fragment, $match ) ? self::anchor( (int) $match[1] ) : $fragment;
    }


    /**
     * Extracts a clean slug from a TYPO3 page slug/path.
     */
    public static function slug( ?string $path ): string
    {
        return trim( $path ?? '', '/' );
    }


    /**
     * Resolves a TYPO3 shortcut destination to an external URL or Pagible path.
     *
     * @param Translation $translation
     * @param array<int, bool> $seen
     */
    protected function destination( object $t3Page, ?array $translation, array $seen ): string
    {
        $uid = (int) ( $t3Page->uid ?? 0 );

        if( isset( $seen[$uid] ) ) {
            return '';
        }

        $seen[$uid] = true;
        $doktype = (int) ( $t3Page->doktype ?? 0 );

        // only http(s) URLs and paths are allowed, not e.g. "javascript:" URLs
        if( $doktype === Tree::EXTERNAL ) {
            return $this->external( trim( (string) ( $t3Page->url ?? '' ) ), $translation, $seen );
        }

        // mount points showing the mounted page tree use the URL of the mounted page
        if( $doktype === Tree::MOUNT_POINT && !empty( $t3Page->mount_pid_ol ) )
        {
            $target = $this->tree->page( (int) ( $t3Page->mount_pid ?? 0 ) );
            return $target ? $this->destination( $target, $translation, $seen ) : '';
        }

        if( $doktype === Tree::SHORTCUT )
        {
            $target = $this->tree->page( $this->tree->shortcut( $t3Page ) );

            // shortcuts to themselves are ignored
            return $target && (int) $target->uid !== $uid ? $this->destination( $target, $translation, $seen ) : '';
        }

        // the targets of shortcuts and mount points must be linkable themselves
        return Tree::linkable( $t3Page ) ? $this->url( $t3Page, $translation ) : '';
    }


    /**
     * Returns the target of an external URL page.
     *
     * Links to pages (t3://page) are resolved and URLs without scheme like "www.example.com" are
     * prefixed by "https://" like TYPO3 does. Only http(s) URLs and paths are allowed.
     *
     * @param Translation $translation TYPO3 language of the translation
     * @param array<int, bool> $seen UIDs of the pages already visited
     */
    protected function external( string $url, ?array $translation, array $seen ): string
    {
        if( preg_match( '#^t3://page\?(?:.*&)?uid=(\d+)(?:[^\#]*)(?:\#(.*))?$#i', $url, $match ) )
        {
            $target = $this->tree->page( (int) $match[1] );
            $path = $target ? $this->destination( $target, $translation, $seen ) : '';

            return $path !== '' && !empty( $match[2] ) ? $path . '#' . self::fragment( $match[2] ) : $path;
        }

        if( $url !== '' && !preg_match( '#^(?:' . Html::SCHEME . '|/)#i', $url ) && preg_match( '#^[\w-]+(?:\.[\w-]+)+(?:[/:?\#]|$)#', $url ) ) {
            $url = 'https://' . $url;
        }

        return Utils::isValidUrl( $url, false ) ? $url : '';
    }


    /**
     * Returns the URL of an imported TYPO3 page in the language of the content which is built.
     *
     * Links in translated content point to the translation of the page. If the page isn't
     * translated, they point to the translation in the first fallback language of the site
     * configuration or to the page in the default language, using an absolute URL if the
     * translation is on another domain. Like in TYPO3, pages hidden in the default language
     * or hidden if they aren't translated ("l18n_cfg") aren't linked then.
     *
     * @param Translation $translation
     */
    protected function url( object $t3Page, ?array $translation ): string
    {
        $path = self::slug( $t3Page->slug ?? '' );
        $config = (int) ( $t3Page->l18n_cfg ?? 0 );

        // pages hidden in the default language aren't linked
        if( $translation === null ) {
            return $config & 1 ? '' : '/' . $path;
        }

        $uid = (int) ( $t3Page->uid ?? 0 );

        foreach( [$translation['uid'], ...( $translation['chain'] ?? [] )] as $langUid )
        {
            if( ( $slug = $this->slugs[$uid][$langUid] ?? null ) !== null )
            {
                // translations on another domain than the content are linked by absolute URLs
                $domain = $langUid === $translation['uid'] ? $translation['domain'] ?? '' : '';
                return ( $domain !== '' ? 'https://' . $domain : '' ) . '/' . self::slug( $slug );
            }
        }

        // pages hidden if they aren't translated and pages hidden in the default language aren't linked without translation
        // explicit links to the default language ("_language=0") only skip pages hidden in the default language
        if( $config & ( $translation['uid'] === 0 ? 1 : 3 ) ) {
            return '';
        }

        return $translation['source'] !== '' ? 'https://' . $translation['source'] . '/' . $path : '/' . $path;
    }
}
