<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;


/**
 * Formats the values of simple Drupal fields as HTML like Drupal's default formatters show them.
 */
class Formatter
{
    /** Time zone of the dates configured in Drupal, NULL if not read yet */
    protected ?\DateTimeZone $timezone = null;

    /**
     * Initializes the object.
     *
     * @param Data $data Configuration and entities of the Drupal database
     * @param Urls $urls URLs of the imported pages
     * @param (\Closure(string): void)|null $warn Shows a warning, e.g. for invalid dates, ignored if NULL
     * @param (\Closure(int, string): bool)|null $restricted Tests if the access to the node is restricted for anonymous users by node ID and language code, ignored if NULL
     */
    public function __construct( protected Data $data, protected Urls $urls, protected ?\Closure $warn = null, protected ?\Closure $restricted = null )
    {
    }


    /**
     * Returns the HTML of a field value of a simple field type like Drupal's default formatters show it.
     *
     * @param string $entityType Entity type ID, e.g. "node"
     * @param string $bundle Bundle name or empty string if unknown
     * @param string $field Field name, e.g. "field_date"
     * @param array{type: string, settings?: array<string, mixed>} $storage Field storage
     * @param \Closure(string): mixed $value Returns the value of the field column, e.g. "value" or "target_id"
     * @param string $langcode Drupal language code
     * @return string|null HTML, empty string if there's no value or NULL if it's not a simple field type
     */
    public function text( string $entityType, string $bundle, string $field, array $storage, \Closure $value, string $langcode ): ?string
    {
        $text = (string) $value( 'value' );
        // time zone of the Drupal 7 dates which aren't shown in the site time zone
        $zone = (string) $value( 'timezone' );

        return match( $storage['type'] ) {
            'datetime' => e( $this->date( $text, $zone ) ),
            'daterange' => e( implode( ' – ', array_filter( [$this->date( $text, $zone ), $this->date( (string) $value( 'end_value' ), $zone )] ) ) ),
            'timestamp', 'created', 'changed' => $text !== '' ? e( $this->date( '@' . $text ) ) : '',
            'integer', 'decimal', 'float', 'telephone' => e( $text ),
            'email' => $text !== '' ? '<a href="mailto:' . e( $text ) . '">' . e( $text ) . '</a>' : '',
            'boolean' => e( $this->booleanLabel( $entityType, $bundle, $field, $text !== '' && $text !== '0', $langcode ) ),
            'list_string', 'list_integer', 'list_float' => e( $this->allowedValue( $entityType, $field, $text, $langcode ) ),
            'entity_reference' => match( $storage['settings']['target_type'] ?? '' ) {
                'node' => $this->nodeLink( (int) $value( 'target_id' ), $langcode ),
                'taxonomy_term' => $this->termLink( (int) $value( 'target_id' ), $langcode ),
                'user' => e( (string) ( $this->data->entity( 'users_field_data', 'uid', (int) $value( 'target_id' ) )->name ?? '' ) ),
                default => null,
            },
            default => null,
        };
    }


    /**
     * Returns the label of a field as HTML prefix if the default view display shows it.
     *
     * @param string $entityType Entity type ID, e.g. "node"
     * @param string $bundle Bundle name or empty string if unknown
     * @param string $field Field name, e.g. "field_date"
     * @param string $langcode Drupal language code
     * @return string HTML like "<strong>Date:</strong> " or empty string
     */
    public function label( string $entityType, string $bundle, string $field, string $langcode ): string
    {
        if( $bundle === '' ) {
            return '';
        }

        $display = (array) ( $this->data->schema()->config( "core.entity_view_display.{$entityType}.{$bundle}.default" )['content'][$field] ?? [] );
        $label = trim( (string) ( $this->data->schema()->config( "field.field.{$entityType}.{$bundle}.{$field}", $langcode )['label'] ?? '' ) );

        if( $label === '' || in_array( $display['label'] ?? 'above', ['hidden', 'visually_hidden'], true ) ) {
            return '';
        }

        return '<strong>' . e( $label ) . ':</strong> ';
    }


    /**
     * Returns the link to the imported page of the node or its title if the node isn't imported.
     *
     * Restricted nodes are skipped like unpublished ones because Drupal only shows them to users who
     * can view them and their titles would be visible to everyone on the linking pages otherwise.
     *
     * @return string HTML or empty string if the node doesn't exist, is unpublished or its access is restricted
     */
    public function nodeLink( int $nid, string $langcode ): string
    {
        if( !( $node = $this->visibleNode( $nid, $langcode ) ) || ( $title = trim( (string) $node->title ) ) === '' ) {
            return '';
        }

        return ( $url = $this->urls->node( $nid, $langcode ) ) ? '<a href="' . e( $url ) . '">' . e( $title ) . '</a>' : e( $title );
    }


    /**
     * Returns the translation of the node shown in the language if it's published and anonymous users can view it.
     *
     * The default translation is shown if there's none in the language, so its access is checked
     * instead because the grants of the language don't apply to it.
     *
     * @param int $nid Node ID
     * @param string $langcode Drupal language code of the linking content
     * @return \stdClass|null Record of the node_field_data table or NULL if the node doesn't exist, is unpublished or its access is restricted
     */
    public function visibleNode( int $nid, string $langcode ): ?\stdClass
    {
        $node = $this->data->entity( 'node_field_data', 'nid', $nid, $langcode );

        if( !$node || empty( $node->status )
            || $this->restricted && ( $this->restricted )( $nid, (string) ( $node->langcode ?? $langcode ) )
        ) {
            return null;
        }

        return $node;
    }


    /**
     * Returns the HTML link to the page of the taxonomy term.
     *
     * Only terms of the vocabularies from the --terms option have pages, others are skipped like
     * before because their links would lead nowhere.
     *
     * @param int $tid Term ID
     * @param string $langcode Drupal language code
     * @return string HTML link or empty string if the term has no page
     */
    protected function termLink( int $tid, string $langcode ): string
    {
        $term = $this->data->entity( 'taxonomy_term_field_data', 'tid', $tid, $langcode );

        if( !( $url = $this->urls->term( $tid, $langcode ) ) || ( $name = trim( (string) ( $term->name ?? '' ) ) ) === '' ) {
            return '';
        }

        return '<a href="' . e( $url ) . '">' . e( $name ) . '</a>';
    }


    /**
     * Returns the label of a list field value from the allowed values of the field storage.
     *
     * Supports the list of value/label pairs of Drupal 9.2+ and the map of values to labels used before.
     */
    protected function allowedValue( string $entityType, string $field, string $value, string $langcode ): string
    {
        $allowed = (array) ( $this->data->schema()->config( "field.storage.{$entityType}.{$field}", $langcode )['settings']['allowed_values'] ?? [] );

        foreach( $allowed as $key => $item )
        {
            if( is_array( $item ) && (string) ( $item['value'] ?? '' ) === $value ) {
                return (string) ( $item['label'] ?? $value );
            }

            if( !is_array( $item ) && (string) $key === $value ) {
                return (string) $item;
            }
        }

        return $value;
    }


    /**
     * Returns the label of a boolean field value from the field settings.
     */
    protected function booleanLabel( string $entityType, string $bundle, string $field, bool $value, string $langcode ): string
    {
        $settings = (array) ( $this->data->schema()->config( "field.field.{$entityType}.{$bundle}.{$field}", $langcode )['settings'] ?? [] );

        return (string) ( $value ? ( $settings['on_label'] ?? 'On' ) : ( $settings['off_label'] ?? 'Off' ) );
    }


    /**
     * Returns a Drupal date in the site time zone.
     *
     * Dates without time, also with year or month only, are returned as they are, dates with time are stored in UTC by Drupal.
     * Invalid dates and time zones are reported and the value is returned as it is.
     *
     * @param string $value Date like "2024-05-01", "2024-05-01T10:00:00" or Unix timestamp prefixed by "@"
     * @param string $zone Time zone to show the date in instead of the site time zone or empty for the site time zone
     * @return string Date like "2024-05-01" or "2024-05-01 12:00"
     */
    protected function date( string $value, string $zone = '' ): string
    {
        if( $value === '' || $value === '@' || preg_match( '/^\d{4}(?:-\d{2}){0,2}$/', $value ) ) {
            return ltrim( $value, '@' );
        }

        // values of other columns named "timezone" which aren't time zones are ignored
        try {
            $tz = $zone !== '' ? new \DateTimeZone( $zone ) : $this->timezone();
        } catch( \Exception $e ) {
            $tz = $this->timezone();
        }

        try
        {
            $date = new \DateTimeImmutable( $value, new \DateTimeZone( 'UTC' ) );
            return $date->setTimezone( $tz )->format( 'Y-m-d H:i' );
        }
        catch( \Exception $e )
        {
            if( $this->warn ) {
                ( $this->warn )( "  Kept invalid Drupal date \"{$value}\": " . $e->getMessage() );
            }

            return ltrim( $value, '@' );
        }
    }


    /**
     * Returns the time zone of the dates configured in Drupal.
     *
     * The time zone is read once for all dates. An invalid time zone is reported once and UTC is used instead.
     */
    protected function timezone(): \DateTimeZone
    {
        if( $this->timezone ) {
            return $this->timezone;
        }

        $tz = (string) ( $this->data->schema()->config( 'system.date' )['timezone']['default'] ?? '' );

        try
        {
            return $this->timezone = new \DateTimeZone( $tz !== '' ? $tz : 'UTC' );
        }
        catch( \Exception $e )
        {
            if( $this->warn ) {
                ( $this->warn )( "  Using UTC for the dates instead of the invalid Drupal time zone \"{$tz}\"" );
            }
        }

        return $this->timezone = new \DateTimeZone( 'UTC' );
    }
}
