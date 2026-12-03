<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Variants;
use Aimeos\Cms\Utils;
use Illuminate\Support\Collection;


/**
 * Maps the Drupal language codes to the languages, domains and URL path prefixes of the imported pages.
 */
class Languages
{
    /** Language code of Drupal values whose language is undefined */
    public const UNDEFINED = 'und';
    /** Language codes of Drupal values without language, undefined and not applicable */
    public const NEUTRAL = [self::UNDEFINED, 'zxx'];

    /** @var array<int|string, string>|null URL path prefixes of the languages detected by the URL path, NULL if not read yet */
    protected ?array $prefixes = null;
    /** URL source of the language detection, NULL if not read yet */
    protected ?string $source = null;

    /**
     * Initializes the object.
     *
     * @param Schema $schema Configuration of the Drupal database
     * @param array<string, array{lang: string, domain: string}|null> $languages Languages by Drupal language code from the --language option
     */
    public function __construct( protected Schema $schema, protected array $languages )
    {
    }


    /**
     * Returns the domains of the languages with their own domain.
     *
     * @return array<int, string>
     */
    public function domains(): array
    {
        return array_values( array_unique( array_filter( array_column( array_filter( $this->languages ), 'domain' ) ) ) );
    }


    /**
     * Returns the language of a Drupal language code.
     *
     * Codes without a --language option are used as they are if they are valid,
     * except the special codes "und" (not specified) and "zxx" (not applicable).
     *
     * @param string $langcode Drupal language code
     * @return array{lang: string, domain: string}|null Language or NULL if unknown
     */
    public function language( string $langcode ): ?array
    {
        if( !array_key_exists( $langcode, $this->languages ) )
        {
            $code = strtolower( $langcode );
            $valid = Utils::isValidLang( $code ) && !in_array( $code, self::NEUTRAL, true );
            $this->languages[$langcode] = $valid ? Variants::language( $code ) : null;
        }

        return $this->languages[$langcode];
    }


    /**
     * Splits the translated records into the ones of known languages and the codes of the unknown languages.
     *
     * @param Collection<int, \stdClass> $rows Translated records with Drupal language code in "langcode"
     * @return array{rows: Collection<int, \stdClass>, unknown: array<int, string>} Records of known languages and the unknown codes
     */
    public function known( Collection $rows ): array
    {
        $known = fn( string $langcode ) => $this->language( $langcode ) !== null;
        $unknown = $rows->map( fn( \stdClass $row ) => (string) $row->langcode )->unique()->reject( $known )->values()->all();

        return ['rows' => $rows->filter( fn( $row ) => $known( (string) $row->langcode ) ), 'unknown' => $unknown];
    }


    /**
     * Returns the URL path prefix of the language if Drupal detects the language by the URL path.
     *
     * Languages with a separate domain from the --language option don't get a prefix.
     *
     * @param string $langcode Drupal language code
     * @return string Prefix without slashes, e.g. "de", or empty string for none
     */
    public function prefix( string $langcode ): string
    {
        $this->source ??= (string) ( ( (array) ( $this->schema->config( 'language.negotiation' )['url'] ?? [] ) )['source'] ?? 'path_prefix' );

        if( $this->source !== 'path_prefix' || ( $this->language( $langcode )['domain'] ?? '' ) !== '' ) {
            return '';
        }

        return $this->prefixes()[$langcode] ?? '';
    }


    /**
     * Returns the URL path prefixes of all languages configured for the language detection by URL.
     *
     * The prefixes are only read once.
     *
     * @return array<int|string, string> Prefixes without slashes by Drupal language code, also empty ones
     */
    public function prefixes(): array
    {
        if( $this->prefixes === null )
        {
            $url = (array) ( $this->schema->config( 'language.negotiation' )['url'] ?? [] );
            $this->prefixes = array_map( fn( $prefix ) => trim( (string) $prefix, '/' ), (array) ( $url['prefixes'] ?? [] ) );
        }

        return $this->prefixes;
    }
}
