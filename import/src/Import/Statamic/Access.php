<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Date;


/**
 * Returns the access rules of the Statamic entries from the protection and date settings of their collections.
 */
class Access
{
    /**
     * @param \Closure(string): array<string, mixed> $settings Returns the settings of the collection by handle
     */
    public function __construct( protected \Closure $settings )
    {
    }


    /**
     * Returns the protection scheme of the entry, e.g. "password" or "logged_in".
     *
     * The protect value of the entry overrides the one its collection injects into all of its entries.
     *
     * @param array<string, mixed> $data Decoded entry data
     * @return string Protection scheme or an empty string if everyone can see the entry
     */
    public function protection( object $entry, array $data ): string
    {
        $inject = (array) ( ( $this->settings )( (string) ( $entry->collection ?? '' ) )['inject'] ?? [] );
        $scheme = $data['protect'] ?? $inject['protect'] ?? null;

        return is_string( $scheme ) ? $scheme : '';
    }


    /**
     * Returns how the date of the entry hides it now and after its date.
     *
     * Collections can hide their entries with a date in the future (scheduled) or in the past (expired). The "private"
     * date behavior hides the entries completely, the "unlisted" one only from listings. Entries with a date in the
     * future change their behavior at their date, e.g. events which expire then.
     *
     * @return array{behavior: string, reason: string, at: int|null, then: string|null}|null Current date behavior ("private", "unlisted" or "public"), reason why it's hidden, the time when the behavior changes and the behavior then or NULL if the date doesn't hide the entry
     */
    public function dateRestriction( object $entry ): ?array
    {
        $settings = ( $this->settings )( (string) ( $entry->collection ?? '' ) );
        $time = Date::timestamp( $entry->date ?? null, true );

        // the date of entries is only used by Statamic in dated collections
        if( $time === Date::UNKNOWN_TIME || empty( $settings['dated'] ) ) {
            return null;
        }

        $future = $time > time();
        $hides = fn( mixed $behavior ) => in_array( $behavior, ['private', 'unlisted'], true ) ? $behavior : 'public';
        $behavior = $hides( $settings[$future ? 'future_date_behavior' : 'past_date_behavior'] ?? null );
        $then = $future ? $hides( $settings['past_date_behavior'] ?? null ) : null;

        if( $behavior === 'public' && ( $then ?? 'public' ) === 'public' ) {
            return null;
        }

        $reason = $future ? 'it is scheduled for ' . gmdate( 'Y-m-d H:i', $time ) . ' UTC' : 'it expired on ' . gmdate( 'Y-m-d H:i', $time ) . ' UTC';

        return ['behavior' => $behavior, 'reason' => $reason, 'at' => $future ? $time : null, 'then' => $then];
    }
}
