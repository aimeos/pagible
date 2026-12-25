<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Exceptions\InvalidInputException;


/**
 * Validates the values of tenant settings against their field definitions.
 */
class SettingsValidation
{
    /** Maximum number of entries in lists if the field doesn't define less */
    private const MAX_ENTRIES = 100;

    /** Maximum number of characters of strings if the field doesn't define a maximum */
    private const MAX_LENGTH = 255;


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
        $options = array_map( fn( $option ) => is_array( $option ) ? $option['value'] ?? null : $option, (array) ( $field['options'] ?? [] ) );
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
     * @param array<string, mixed> $field Field definition with "min", "max" and optional "step"
     * @param mixed $value Value to validate
     * @return int|float|null Number or NULL if invalid
     */
    private static function number( array $field, mixed $value ) : int|float|null
    {
        if( !is_int( $value ) && !is_float( $value ) && !( is_string( $value ) && is_numeric( $value ) ) ) {
            return null;
        }

        $value = +$value;

        if( !is_finite( $value ) || $value < $field['min'] || $value > $field['max'] ) {
            return null;
        }

        // tolerance for binary rounding errors of fractional steps like 0.1
        $steps = ( $value - $field['min'] ) / ( $field['step'] ?? 1 );

        return abs( $steps - round( $steps ) ) < 1e-9 ? $value : null;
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
     * Returns the string if it's within the length limits and matches the pattern of the field.
     *
     * @param array<string, mixed> $field Field definition with optional "min", "max" and "pattern"
     * @param mixed $value Value to validate
     * @return string|null String or NULL if invalid
     */
    private static function string( array $field, mixed $value ) : ?string
    {
        if( !is_string( $value ) || mb_strlen( $value ) > (int) ( $field['max'] ?? self::MAX_LENGTH ) ) {
            return null;
        }

        if( $value !== '' && ( mb_strlen( $value ) < (int) ( $field['min'] ?? 0 )
            || isset( $field['pattern'] ) && preg_match( '#' . str_replace( '#', '\#', $field['pattern'] ) . '#u', $value ) !== 1 )
        ) {
            return null;
        }

        return $value;
    }


    /**
     * Validates a setting value and casts it to the type of the field.
     *
     * @param array<string, mixed> $field Field definition with resolved options
     * @param mixed $value Value which isn't NULL
     * @param string $name Configuration key or path of the sub-field used in error messages
     * @return mixed Validated value
     * @throws InvalidInputException If the value is invalid
     */
    private static function value( array $field, mixed $value, string $name ) : mixed
    {
        $invalid = fn( ?string $msg = null ) => new InvalidInputException( $msg ?? __( 'Invalid value of setting ":name"', ['name' => $name] ) );

        if( !empty( $field['required'] ) && ( $value === '' || $value === [] || ( $value === false && !empty( $field['secret'] ) ) ) ) {
            throw $invalid( __( 'Setting ":name" requires a value', ['name' => $name] ) );
        }

        if( !empty( $field['secret'] ) ) {
            return self::secret( $field, $value ) ?? throw $invalid();
        }

        switch( $field['type'] ?? null )
        {
            case 'switch':
                return is_bool( $value ) ? $value : throw $invalid();

            case 'number':
            case 'slider':
                return self::number( $field, $value ) ?? throw $invalid();

            case 'select':
                return self::choice( $field, $value ) ?? throw $invalid();

            case 'composite':
                return self::fields( (array) $field['fields'], $value, $name ) ?? throw $invalid();
        }

        return self::string( $field, $value ) ?? throw $invalid();
    }
}
