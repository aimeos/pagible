<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms;

use Symfony\Component\HttpFoundation\Cookie;


/**
 * Cookies with JSON values signed by the application key.
 *
 * The values can be read by the visitor but not changed. They are verified without session or
 * decryption, so they can be read before the "web" middleware and the cookie names must be
 * excluded from the cookie encryption.
 */
final class SignedCookie
{
    /**
     * Returns the verified value of the cookie in the current request.
     *
     * @param string $name Cookie name
     * @return array<array-key, mixed> Cookie value or empty array if it's missing or invalid
     */
    public static function get( string $name ) : array
    {
        $value = request()->cookies->get( $name );

        if( !is_string( $value ) || count( $parts = explode( '.', $value ) ) !== 2
            || !hash_equals( self::mac( $name, $parts[0] ), $parts[1] )
            || ( $json = base64_decode( strtr( $parts[0], '-_', '+/' ), true ) ) === false
        ) {
            return [];
        }

        return (array) json_decode( $json, true );
    }


    /**
     * Creates the cookie with the signed value.
     *
     * Path, domain and security flags are the ones of the session cookie.
     *
     * @param non-empty-string $name Cookie name
     * @param array<array-key, mixed> $value JSON encodable value
     * @param int $expires Unix timestamp when the cookie expires
     * @return Cookie Cookie to add to the response
     */
    public static function make( string $name, array $value, int $expires ) : Cookie
    {
        $data = rtrim( strtr( base64_encode( json_encode( $value, JSON_THROW_ON_ERROR ) ), '+/', '-_' ), '=' );

        return cookie( $name, $data . '.' . self::mac( $name, $data ) )->withExpires( $expires );
    }


    /**
     * Returns the signature of the cookie value bound to the cookie name.
     */
    private static function mac( string $name, string $data ) : string
    {
        $key = hash_hmac( 'sha256', 'cms.cookie.' . $name, (string) config( 'app.key' ), true );

        return rtrim( strtr( base64_encode( hash_hmac( 'sha256', $data, $key, true ) ), '+/', '-_' ), '=' );
    }
}
