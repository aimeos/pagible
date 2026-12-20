<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Html;
use Aimeos\Cms\Import\InvalidOption;
use Aimeos\Cms\Utils;


/**
 * Maps the TYPO3 page trees to the domains of the imported pages and returns the base URL of the TYPO3 files.
 */
class Site
{
    /** Maximum number of ancestors checked to protect against cyclic page trees */
    protected const MAX_DEPTH = 100;

    /** @var array<int, string> Domains by UID of the TYPO3 root page */
    protected array $domains = [];

    /** Domain of the page trees without own domain */
    protected string $domain = '';

    /** @var array<int, string> Values of the --domain options with root page UID by UID of the TYPO3 root page */
    protected array $options = [];

    /** @var array<int, array{lang: string, domain: string}> Languages of the site configurations by TYPO3 language UID */
    protected array $languages = [];

    /** @var array<int, string> Fallback types of the languages of the site configurations by TYPO3 language UID */
    protected array $fallbacks = [];

    /** @var array<int, array{languages: array<int, array{lang: string, domain: string}>, fallbacks: array<int, string>, chains: array<int, list<int>>, default: string}> Languages of the site configurations by UID of the root page */
    protected array $sites = [];

    /** @var array<int, int|null> UIDs of the root pages of the site configurations by TYPO3 page UID */
    protected array $siteRoots = [];

    /** @var array<int, string> Hosts of the site configurations and their languages */
    protected array $hosts = [];

    /** TYPO3 page tree, available after pages() */
    protected ?Tree $tree = null;

    /** Languages of the TYPO3 pages, available after pages() */
    protected ?Languages $imported = null;

    /** Language code of the --lang option or its default value */
    protected string $lang = '';

    /** TRUE if the --lang option is given */
    protected bool $explicit = false;


    /**
     * Initializes the domains from the --domain options and the TYPO3 domain records.
     *
     * Plain domains (e.g. "example.com") are used as default, domains with root page UID
     * (e.g. "example.com:1") for the page tree of that root page. The domain records are only
     * used if there's no default domain, otherwise they are only hosts of the TYPO3 site.
     *
     * @param array<mixed> $options Values of the --domain option
     * @param \Closure(): array<int, string> $domains Returns the domains of the sys_domain table by root page UID
     * @throws InvalidOption If the root page UID of an option value isn't a number, e.g. "example.com:abc"
     */
    public function __construct( array $options, \Closure $domains )
    {
        foreach( $options as $entry )
        {
            [$domain, $root] = array_pad( explode( ':', $entry = (string) $entry, 2 ), 2, '' );

            if( $root !== '' && !ctype_digit( $root ) ) {
                throw new InvalidOption( __( 'Invalid --domain value ":value", use <domain> or <domain>:<root page UID> like --domain=example.com:1', ['value' => $entry] ) );
            }

            if( (int) $root ) {
                $this->domains[(int) $root] = $domain;
                $this->options[(int) $root] = $entry;
            } else {
                $this->domain = $domain;
            }
        }

        $records = $domains();

        if( $this->domain === '' ) {
            $this->domains += $records;
        } else {
            array_push( $this->hosts, ...array_values( $records ) );
        }
    }


    /**
     * Reads the site configurations of the TYPO3 installation, e.g. "config/sites/main/config.yaml".
     *
     * The domains of the site configurations are used for the page trees without domain from the
     * --domain options or the sys_domain table, which is only used by TYPO3 versions before 10.
     *
     * @param string $path Path to the TYPO3 installation
     * @param \Closure(string): void|null $warn Receives the messages about site configurations which can't be read
     * @return int Number of site configurations found
     * @throws \RuntimeException If the Symfony YAML component isn't installed
     */
    public function configure( string $path, ?\Closure $warn = null ): int
    {
        // the wildcards are expanded but not the characters of the installation path like "[" or "*"
        $base = static::globEscape( rtrim( $path, '/' ) );
        $files = glob( $base . '/config/sites/*/config.yaml' ) ?: [];
        $files = $files ?: ( glob( $base . '/typo3conf/sites/*/config.yaml' ) ?: [] );

        if( $files && !class_exists( \Symfony\Component\Yaml\Yaml::class ) ) {
            throw new \RuntimeException( 'Reading the TYPO3 site configurations requires "symfony/yaml", install it using "composer require symfony/yaml"' );
        }

        foreach( $files as $file )
        {
            try
            {
                $config = \Symfony\Component\Yaml\Yaml::parseFile( $file );
            }
            catch( \Symfony\Component\Yaml\Exception\ParseException $e )
            {
                $warn && $warn( "Skipped TYPO3 site configuration \"{$file}\": " . $e->getMessage() );
                continue;
            }

            if( !is_array( $config ) || !( $root = (int) ( $config['rootPageId'] ?? 0 ) ) ) {
                continue;
            }

            $host = self::host( (string) ( $config['base'] ?? '' ) ) ?: self::variant( (array) ( $config['baseVariants'] ?? [] ) );
            $site = ['languages' => [], 'fallbacks' => [], 'chains' => [], 'default' => ''];
            // the hosts of all contexts, e.g. a staging domain, can be used in links to files
            array_push( $this->hosts, $host, ...self::variants( (array) ( $config['baseVariants'] ?? [] ) ) );

            if( $host !== '' && $this->domain === '' ) {
                $this->domains[$root] ??= $host;
            }

            foreach( (array) ( $config['languages'] ?? [] ) as $language )
            {
                if( !is_array( $language ) || ( $language['enabled'] ?? true ) === false ) {
                    continue;
                }

                $uid = (int) ( $language['languageId'] ?? 0 );
                $code = self::code( $language );

                // the default language of the site is the language of the pages if no --lang option is given
                if( $uid === 0 )
                {
                    $site['default'] = $code;
                    continue;
                }

                $domain = self::host( (string) ( $language['base'] ?? '' ) ) ?: self::variant( (array) ( $language['baseVariants'] ?? [] ) );
                array_push( $this->hosts, $domain, ...self::variants( (array) ( $language['baseVariants'] ?? [] ) ) );
                $domain = $domain !== $host ? $domain : '';

                // languages with the same code on the same domain, e.g. "de_DE" and "de_CH", use the region for all but the first one
                $used = array_column( array_filter( $site['languages'], fn( $entry ) => $entry['domain'] === $domain ), 'lang' );

                if( $code !== '' && ( $domain === '' && $site['default'] === $code || in_array( $code, $used, true ) ) ) {
                    $code = self::regional( $language ) ?: $code;
                }

                if( $code !== '' ) {
                    $site['languages'][$uid] = ['lang' => $code, 'domain' => $domain];
                }

                $type = (string) ( $language['fallbackType'] ?? 'strict' );
                $site['fallbacks'][$uid] = in_array( $type, ['strict', 'fallback', 'free'], true ) ? $type : 'strict';
                $site['chains'][$uid] = array_values( array_filter( array_map( 'intval', explode( ',', (string) ( $language['fallbacks'] ?? '' ) ) ), fn( $id ) => $id > 0 && $id !== $uid ) );
            }

            $this->sites[$root] = $site;
            $this->languages += $site['languages'];
            $this->fallbacks += $site['fallbacks'];
        }

        return count( $files );
    }


    /**
     * Returns the fallback type of the TYPO3 language from the site configuration of the root page or of the first site using the language.
     *
     * @param int|null $root UID of the root page of the site configuration or NULL for the first site using the language
     * @return string "strict", "fallback" or "free"
     */
    public function fallback( int $langUid, ?int $root = null ): string
    {
        return ( $root !== null ? $this->sites[$root]['fallbacks'][$langUid] ?? null : null ) ?? $this->fallbacks[$langUid] ?? 'strict';
    }


    /**
     * Returns the UIDs of the languages used if a page isn't translated into the language, without the default language.
     *
     * @param int|null $root UID of the root page of the site configuration or NULL for the first site using the language
     * @return list<int> Language UIDs in their order
     */
    public function chain( int $langUid, ?int $root = null ): array
    {
        if( $root !== null && isset( $this->sites[$root]['chains'][$langUid] ) ) {
            return $this->sites[$root]['chains'][$langUid];
        }

        foreach( $this->sites as $site )
        {
            if( isset( $site['chains'][$langUid] ) ) {
                return $site['chains'][$langUid];
            }
        }

        return [];
    }


    /**
     * Tests if a site configuration exists for the TYPO3 root page.
     */
    public function configured( int $root ): bool
    {
        return isset( $this->sites[$root] );
    }


    /**
     * Returns the code of the default language of the site configuration or an empty string if unknown.
     *
     * @param int|null $root UID of the root page of the site configuration
     */
    public function defaultLang( ?int $root ): string
    {
        return $root !== null ? $this->sites[$root]['default'] ?? '' : '';
    }


    /**
     * Tests if a domain is configured for the TYPO3 root page.
     */
    public function has( object $root ): bool
    {
        return isset( $this->domains[(int) ( $root->uid ?? 0 )] );
    }


    /**
     * Returns the languages of the site configurations by TYPO3 language UID.
     *
     * TYPO3 language UIDs are configured per site, so the same UID can be another language in another site.
     *
     * @param int|null $root UID of the root page of the site configuration or NULL for the languages of all sites, the first site wins
     * @return array<int, array{lang: string, domain: string}>
     */
    public function languages( ?int $root = null ): array
    {
        return $root !== null ? $this->sites[$root]['languages'] ?? [] : $this->languages;
    }


    /**
     * Returns the languages of each site configuration by UID of the root page and TYPO3 language UID.
     *
     * @return array<int, array<int, array{lang: string, domain: string}>>
     */
    public function sites(): array
    {
        return array_map( fn( $site ) => $site['languages'], $this->sites );
    }


    /**
     * Returns the language code of a site language, e.g. "de" for the locale "de_DE.UTF-8", or an empty string if it's invalid.
     *
     * @param array<mixed> $language Language of the site configuration
     */
    protected static function code( array $language ): string
    {
        $code = trim( (string) ( $language['iso-639-1'] ?? $language['twoLetterIsoCode'] ?? '' ) )
            ?: (string) preg_replace( '/[_.@-].*$/s', '', trim( (string) ( $language['locale'] ?? '' ) ) );
        $code = strtolower( $code );

        return Utils::isValidLang( $code ) ? $code : '';
    }


    /**
     * Returns the language code including the region of the TYPO3 site language, e.g. "de-CH", or an empty string.
     *
     * @param array<string, mixed> $language Language configuration
     */
    protected static function regional( array $language ): string
    {
        $code = trim( (string) ( $language['hreflang'] ?? '' ) )
            ?: str_replace( '_', '-', (string) preg_replace( '/[.@].*$/s', '', trim( (string) ( $language['locale'] ?? '' ) ) ) );
        $parts = explode( '-', $code, 2 );
        $code = strtolower( $parts[0] ) . ( isset( $parts[1] ) ? '-' . strtoupper( $parts[1] ) : '' );

        return str_contains( $code, '-' ) && Utils::isValidLang( $code ) ? $code : '';
    }


    /**
     * Returns the host of the base variants, the one for the production context or the first one with a host.
     *
     * @param array<mixed> $variants Base variants with "base" and "condition" entries
     */
    protected static function variant( array $variants ): string
    {
        $first = '';

        foreach( $variants as $variant )
        {
            if( !is_array( $variant ) || ( $host = self::host( (string) ( $variant['base'] ?? '' ) ) ) === '' ) {
                continue;
            }

            if( preg_match( '/applicationContext\s*(?:==|matches)\s*["\']\^?Production/i', (string) ( $variant['condition'] ?? '' ) ) ) {
                return $host;
            }

            $first = $first ?: $host;
        }

        return $first;
    }


    /**
     * Returns the hosts of all base variants.
     *
     * @param array<mixed> $variants Base variants with "base" and "condition" entries
     * @return array<int, string> Host names, empty strings for variants without host
     */
    protected static function variants( array $variants ): array
    {
        return array_map( fn( $variant ) => is_array( $variant ) ? self::host( (string) ( $variant['base'] ?? '' ) ) : '', array_values( $variants ) );
    }


    /**
     * Returns the host of a site or language base like "https://example.com/en/", or an empty string for relative bases like "/en/".
     */
    protected static function host( string $base ): string
    {
        // environment variables like "%env(BASE_DOMAIN)%" can't be resolved
        if( str_contains( $base, '%env(' ) ) {
            return '';
        }

        $host = parse_url( str_starts_with( $base, '//' ) || preg_match( '#^' . Html::SCHEME . '//#i', $base ) ? $base : '//' . $base, PHP_URL_HOST );

        return is_string( $host ) && str_contains( $host, '.' ) || $host === 'localhost' ? strtolower( (string) $host ) : '';
    }


    /**
     * Returns the domain of the page tree or the default domain.
     *
     * @param object|null $root TYPO3 root page of the page tree or NULL for the default domain
     */
    public function domain( ?object $root = null ): string
    {
        return $this->domains[(int) ( $root->uid ?? 0 )] ?? $this->domain;
    }


    /**
     * Returns the hosts of the TYPO3 site, i.e. the domains of the page trees, the domain records, the ones of the
     * site configurations including all base variants and the domains of the languages, e.g. of the --language options.
     *
     * @return array<int, string> Unique host names, optionally with port
     */
    public function hosts(): array
    {
        return array_values( array_unique( array_filter( [$this->domain, ...array_values( $this->domains ), ...$this->hosts, ...( $this->imported?->domains() ?? [] )] ) ) );
    }


    /**
     * Returns the base URL of the TYPO3 files, by default the conventional fileadmin URL of the first domain.
     *
     * @param string $base Base URL from the --file-base option or empty string
     */
    public function fileBase( string $base ): string
    {
        if( $base !== '' ) {
            return $base;
        }

        if( ( $host = $this->domain ?: (string) reset( $this->domains ) ) === '' ) {
            return '';
        }

        return rtrim( Files::isUrl( $host ) ? $host : 'https://' . $host, '/' ) . '/fileadmin';
    }


    /**
     * Uses the TYPO3 page tree and the languages of the pages for the methods mapping the pages to their sites.
     *
     * The site configurations must be read before because the languages depend on them.
     *
     * @param Tree $tree TYPO3 page tree
     * @param Languages $languages Languages of the TYPO3 pages
     * @param string $lang Language code of the --lang option or its default value
     * @param bool $explicit TRUE if the --lang option is given
     */
    public function pages( Tree $tree, Languages $languages, string $lang, bool $explicit ): static
    {
        $this->tree = $tree;
        $this->imported = $languages;
        $this->lang = $lang;
        $this->explicit = $explicit;
        $this->siteRoots = [];

        return $this;
    }


    /**
     * Returns the values of the --domain options whose root page UID isn't a TYPO3 page.
     *
     * Domains have no port, so values like "localhost:8000" are a domain with an unknown root page UID.
     *
     * @return list<string> Values of the --domain options
     * @throws \LogicException If pages() hasn't been called yet
     */
    public function unknownRoots(): array
    {
        return array_values( array_filter( $this->options, fn( $uid ) => $this->tree()->page( $uid ) === null, ARRAY_FILTER_USE_KEY ) );
    }


    /**
     * Returns the TYPO3 page tree passed to pages().
     *
     * @throws \LogicException If pages() hasn't been called yet
     */
    protected function tree(): Tree
    {
        return $this->tree ?? throw new \LogicException( 'The TYPO3 pages must be passed to pages() first.' );
    }


    /**
     * Returns the languages of the TYPO3 pages passed to pages().
     *
     * @throws \LogicException If pages() hasn't been called yet
     */
    protected function imported(): Languages
    {
        return $this->imported ?? throw new \LogicException( 'The TYPO3 pages must be passed to pages() first.' );
    }


    /**
     * Returns the language of the pages in default language whose translations aren't imported.
     *
     * Without --lang, the default languages of the sites differ and translations into them are skipped per page.
     */
    public function defaultImportLang(): string
    {
        return $this->explicit || !$this->sites ? $this->lang : '';
    }


    /**
     * Tests if the TYPO3 page is imported as root page of a domain.
     *
     * Top-level pages are root pages and site roots inside the page tree if they have their own domain,
     * which includes the root pages of site configurations even if TYPO3 doesn't flag them as site root.
     */
    public function isRoot( object $t3Page ): bool
    {
        return $this->tree()->pid( $t3Page ) === 0
            || $this->has( $t3Page ) && ( !empty( $t3Page->is_siteroot ) || $this->configured( (int) ( $t3Page->uid ?? 0 ) ) );
    }


    /**
     * Returns the UID of the root page of the site configuration the TYPO3 page or page translation belongs to.
     *
     * @return int|null Root page UID or NULL if the page isn't part of a configured site
     */
    public function siteRoot( object $t3Page ): ?int
    {
        $uid = (int) ( ( $t3Page->l10n_parent ?? 0 ) ?: ( $t3Page->uid ?? 0 ) );

        if( array_key_exists( $uid, $this->siteRoots ) ) {
            return $this->siteRoots[$uid];
        }

        $root = null;

        for( $next = $uid, $depth = 0; $next > 0 && $depth < self::MAX_DEPTH; $depth++ )
        {
            if( $this->configured( $next ) )
            {
                $root = $next;
                break;
            }

            $next = (int) ( $this->tree()->page( $next )->pid ?? 0 );
        }

        return $this->siteRoots[$uid] = $root;
    }


    /**
     * Returns the language of the TYPO3 page in default language.
     *
     * The --lang option applies to all pages if it's given, otherwise the default language of the
     * site configuration of the page is used and the default value of --lang for pages without one.
     */
    public function langOf( object $t3Page ): string
    {
        if( $this->explicit ) {
            return $this->lang;
        }

        return $this->defaultLang( $this->siteRoot( $t3Page ) ) ?: $this->lang;
    }


    /**
     * Returns the domain of the TYPO3 page from its next root page.
     */
    public function domainOf( object $t3Page ): string
    {
        $page = $this->tree()->root( $t3Page );

        // site roots with own domain inside the page tree start a new domain
        for( $next = $t3Page, $depth = 0; $next && $depth < self::MAX_DEPTH; $next = $this->tree()->parent( $next ), $depth++ )
        {
            if( $this->isRoot( $next ) )
            {
                $page = $next;
                break;
            }
        }

        return $this->domain( $page );
    }


    /**
     * Returns the domains of the TYPO3 root page and the translations with own domain and their languages.
     *
     * @return array<string, string> Language codes by domain, the domain of the root page first
     */
    public function hostsOf( object $t3Root ): array
    {
        $hosts = [$this->domain( $t3Root ) => $this->langOf( $t3Root )];

        foreach( $this->translationLanguages( $t3Root, $this->imported()->imported( $this->defaultImportLang() ) ) as $language )
        {
            if( $language['domain'] !== '' ) {
                $hosts[$language['domain']] ??= $language['lang'];
            }
        }

        return $hosts;
    }


    /**
     * Returns the TYPO3 language of the host returned by hostsOf() for building the URLs of its pages.
     *
     * @param object $t3Root TYPO3 root page of the host
     * @param string $host Domain of the root page or of a translation with own domain
     * @return array{uid: int, source: string, chain: array<int, int>}|null TYPO3 language like used by Urls or NULL for the default language
     */
    public function hostTranslation( object $t3Root, string $host ): ?array
    {
        if( $host === ( $domain = $this->domain( $t3Root ) ) ) {
            return null;
        }

        foreach( $this->translationLanguages( $t3Root, $this->imported()->imported( $this->defaultImportLang() ) ) as $uid => $language )
        {
            if( $language['domain'] === $host ) {
                return ['uid' => $uid, 'source' => $domain, 'chain' => $this->chain( $uid, $this->siteRoot( $t3Root ) )];
            }
        }

        return null;
    }


    /**
     * Returns the known languages of the translations of the TYPO3 page except the language of the page itself.
     *
     * @param iterable<mixed> $langUids TYPO3 language UIDs of the translations
     * @return array<int, array{lang: string, domain: string}> Languages in the order of the UIDs by TYPO3 language UID
     */
    public function translationLanguages( object $t3Page, iterable $langUids ): array
    {
        $lang = $this->langOf( $t3Page );
        $siteRoot = $this->siteRoot( $t3Page );
        $languages = [];

        foreach( $langUids as $uid )
        {
            if( ( $language = $this->imported()->get( $uid = (int) $uid, $siteRoot ) ) && $language['lang'] !== $lang ) {
                $languages[$uid] ??= $language;
            }
        }

        return $languages;
    }


    /**
     * Escapes the wildcard characters of a literal path for glob(), e.g. "/srv/site[1]" to "/srv/site\[1\]".
     */
    protected static function globEscape( string $path ): string
    {
        return (string) preg_replace( '/[\\\\*?\[\]]/', '\\\\$0', $path );
    }
}
