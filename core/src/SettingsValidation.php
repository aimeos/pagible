<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Exceptions\InvalidInputException;


/**
 * Validates the values of tenant settings and file meta data against their field definitions.
 */
class SettingsValidation
{
    /** Hex colors with three, four, six or eight digits */
    public const COLOR = '^#(?:[0-9A-Fa-f]{3,4}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{8})$';

    /** Maximum number of entries in lists if the field doesn't define less */
    private const MAX_ENTRIES = 100;

    /** Maximum number of characters of strings if the field doesn't define a maximum */
    public const MAX_LENGTH = 255;

    /** Maximum number of characters of file meta data URLs if the field doesn't define a maximum */
    public const MAX_URL = 2048;

    /** Domain, "localhost" or IPv4 address with optional port */
    private const HOST = '(?:(?:[0-9a-z]+(?:-[0-9a-z]+)*\.)+[a-z]{2,}|localhost|(?:[0-9]{1,3}\.){3}[0-9]{1,3})(?::[0-9]{1,5})?';

    /** URLs accepted by the input field of the admin panel */
    private const URL = '~^(?:[?#].*|(?:https?://(?:[^/@: ]+(?::[^/@: ]+)?@)?' . self::HOST . '|(?:' . self::HOST . ')?)(?:/.*)?)$~iD';


    /**
     * Returns the allowed values of a select field.
     *
     * @param array<string, mixed> $field Field definition with "options"
     * @return list<mixed> Option values
     */
    public static function options( array $field ) : array
    {
        return array_map( fn( $option ) => is_array( $option ) ? $option['value'] ?? null : $option, array_values( (array) ( $field['options'] ?? [] ) ) );
    }


    /**
     * Returns the PHP regular expression for the "pattern" of a field.
     *
     * @param string $pattern Regular expression without delimiters
     * @return string Regular expression for the preg_*() functions
     */
    public static function regex( string $pattern ) : string
    {
        // patterns can contain all printable characters
        return "\x01" . $pattern . "\x01uD";
    }


    /**
     * Validates a value and casts it to the type of the field.
     *
     * @param array<string, mixed> $field Field definition with resolved options
     * @param mixed $value Value which isn't NULL
     * @param string $name Configuration or meta data key or path of the sub-field used in error messages
     * @return mixed Validated value
     * @throws InvalidInputException If the value is invalid
     */
    public static function value( array $field, mixed $value, string $name ) : mixed
    {
        $invalid = fn( ?string $msg = null ) => new InvalidInputException( $msg ?? __( 'Invalid value of setting ":name"', ['name' => $name] ) );

        if( !empty( $field['required'] ) && ( $value === '' || $value === [] || ( $value === false && !empty( $field['secret'] ) ) ) ) {
            throw $invalid( __( 'Setting ":name" requires a value', ['name' => $name] ) );
        }

        if( !empty( $field['secret'] ) ) {
            return self::secret( $field, $value ) ?? throw $invalid();
        }

        return match( $field['type'] ?? null ) {
            'switch' => is_bool( $value ) ? $value : null,
            'number', 'slider' => self::number( $field, $value ),
            'select' => self::choice( $field, $value ),
            'composite' => self::fields( (array) $field['fields'], $value, $name ),
            'date' => self::date( $field, $value ),
            default => self::string( $field, $value ),
        } ?? throw $invalid();
    }


    /**
     * Validates tenant settings and casts the values to the types of their fields.
     *
     * Unknown keys and invalid values are rejected, error messages never contain the values
     * because they can be secrets. NULL resets a setting, TRUE keeps the stored secret and
     * FALSE removes it.
     *
     * @param array<mixed> $values Values by configuration key
     * @return array<string, mixed> Validated values by configuration key
     * @throws InvalidInputException If a key or a value is invalid
     */
    public static function values( array $values ) : array
    {
        $result = [];

        foreach( $values as $key => $value )
        {
            if( !is_string( $key ) || ( $field = Settings::field( $key ) ) === null ) {
                throw new InvalidInputException( __( 'Unknown setting ":key"', ['key' => mb_substr( (string) $key, 0, 100 )] ) );
            }

            $result[$key] = $value === null ? null : self::value( $field, $value, $key );
        }

        return $result;
    }


    /**
     * Validates the value of a select setting against the options of the field.
     *
     * @param array<string, mixed> $field Field definition with resolved options
     * @param mixed $value Value to validate
     * @return string|int|float|bool|array<int, string|int|float|bool>|null Validated value or NULL if invalid
     */
    private static function choice( array $field, mixed $value ) : string|int|float|bool|array|null
    {
        $options = self::options( $field );
        $valid = fn( $entry ) => is_scalar( $entry ) && in_array( $entry, $options, true );

        if( empty( $field['multiple'] ) ) {
            return $valid( $value ) ? $value : null;
        }

        $max = min( (int) ( $field['max'] ?? self::MAX_ENTRIES ), self::MAX_ENTRIES );

        if( !is_array( $value ) || !array_is_list( $value ) ) {
            return null;
        }

        $count = count( $value );

        if( $count > $max || $count < (int) ( $field['min'] ?? 0 ) || $count !== count( array_unique( $value, SORT_REGULAR ) )
            || array_filter( $value, fn( $entry ) => !$valid( $entry ) )
        ) {
            return null;
        }

        return $value;
    }


    /**
     * Returns the date if it's valid and within the limits of the field.
     *
     * @param array<string, mixed> $field Field definition with optional "min" and "max" dates
     * @param mixed $value Value to validate
     * @return string|null Date as "YYYY-MM-DD" or NULL if invalid
     */
    private static function date( array $field, mixed $value ) : ?string
    {
        return is_string( $value ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m )
            && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] )
            && $value >= (string) ( $field['min'] ?? '' ) && $value <= (string) ( $field['max'] ?? $value ) ? $value : null;
    }


    /**
     * Validates the sub-fields of a composite setting.
     *
     * @param array<string, array<string, mixed>> $fields Sub-field definitions
     * @param mixed $value Object or associative array
     * @param string $name Configuration key used in error messages
     * @return array<string, mixed>|null Validated values without NULL values or NULL if the structure is invalid
     */
    private static function fields( array $fields, mixed $value, string $name ) : ?array
    {
        if( is_object( $value ) ) {
            $value = (array) $value;
        }

        if( !is_array( $value ) || $value && array_is_list( $value ) ) {
            return null;
        }

        if( array_diff_key( $value, $fields ) ) {
            throw new InvalidInputException( __( 'Unknown entries in setting ":name"', ['name' => $name] ) );
        }

        $result = [];

        foreach( $fields as $code => $field )
        {
            if( ( $value[$code] ?? null ) === null )
            {
                if( !empty( $field['required'] ) ) {
                    throw new InvalidInputException( __( 'Setting ":name" requires a value', ['name' => $name . '.' . $code] ) );
                }

                continue;
            }

            $result[$code] = self::value( $field, $value[$code], $name . '.' . $code );
        }

        return $result;
    }


    /**
     * Returns the number if it's within the limits of the field and a multiple of its step.
     *
     * Like the number and slider fields of the admin panel, the step is 1 if none is defined,
     * so only whole numbers are valid by default.
     *
     * @param array<string, mixed> $field Field definition with optional "min", "max" and "step"
     * @param mixed $value Value to validate
     * @return int|float|null Number or NULL if invalid
     */
    private static function number( array $field, mixed $value ) : int|float|null
    {
        if( !is_int( $value ) && !is_float( $value ) && !( is_string( $value ) && is_numeric( $value ) ) ) {
            return null;
        }

        $value = +$value;

        $min = (float) ( $field['min'] ?? 0 );
        $step = (float) ( $field['step'] ?? 1 ) ?: 1;

        if( !is_finite( $value ) || isset( $field['min'] ) && $value < $min || isset( $field['max'] ) && $value > (float) $field['max'] ) {
            return null;
        }

        // tolerance for binary rounding errors of fractional steps like 0.1
        $diff = round( ( $value - $min ) / $step ) * $step + $min - $value;

        return abs( $diff ) <= 4 * PHP_FLOAT_EPSILON * max( 1, abs( $value ), abs( $min ) ) ? $value : null;
    }


    /**
     * Returns the secret if it's a boolean or a string within the maximum length.
     *
     * Booleans and empty strings are handled when the secrets are stored.
     *
     * @param array<string, mixed> $field Field definition
     * @param mixed $value Value to validate
     * @return string|bool|null Secret or NULL if invalid
     */
    private static function secret( array $field, mixed $value ) : string|bool|null
    {
        return is_bool( $value ) || is_string( $value ) && mb_strlen( $value ) <= (int) ( $field['max'] ?? Settings::MAX_SECRET ) ? $value : null;
    }


    /**
     * Returns the string if it's within the length limits and matches the pattern and type of the field.
     *
     * @param array<string, mixed> $field Field definition with optional "min", "max" and "pattern"
     * @param mixed $value Value to validate
     * @return string|null String or NULL if invalid
     */
    private static function string( array $field, mixed $value ) : ?string
    {
        // invalid UTF-8 can't be stored as JSON
        if( !is_string( $value ) || !mb_check_encoding( $value, 'UTF-8' )
            || mb_strlen( $value ) > (int) ( $field['max'] ?? self::MAX_LENGTH )
        ) {
            return null;
        }

        if( $value !== '' && ( mb_strlen( $value ) < (int) ( $field['min'] ?? 0 )
            || isset( $field['pattern'] ) && @preg_match( self::regex( (string) $field['pattern'] ), $value ) !== 1 )
        ) {
            return null;
        }

        return match( $field['type'] ?? null ) {
            'color' => preg_match( self::regex( self::COLOR ), $value ) === 1,
            // the strict check would resolve the host by DNS
            'url' => Utils::isValidUrl( $value, strict: false )
                && preg_match( empty( $field['absolute'] ) ? self::URL : '#^https?://#', $value ) === 1,
            default => true,
        } ? $value : null;
    }
}
