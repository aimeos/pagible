<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Events\SettingsSaved;
use Aimeos\Cms\Models\Setting;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;


/**
 * Tenant settings overwriting registered configuration values.
 *
 * Packages register the configuration keys which tenants can change in the boot() method
 * of their service provider. Settings::get() returns the tenant value of a registered key
 * or the configuration value if the tenant doesn't overwrite it. Tenant values replace the
 * configuration values completely, arrays aren't merged.
 *
 * Never call Settings::get() during register()/boot() or for routes, they are set up once
 * for all tenants.
 */
class Settings
{
    /** Maximum number of characters of a secret value */
    public const MAX_SECRET = 1000;

    /** Cache key of the stored values, prefixed by the tenant */
    private const CACHE = 'cms-settings';

    /** Seconds the stored values are cached */
    private const CACHE_TTL = 86400;

    /** Seconds the lock for refilling or removing the cache is held at most */
    private const LOCK_TTL = 10;

    /** Seconds to wait for the lock before reading or removing without it */
    private const LOCK_WAIT = 5;

    /** @var array<int, string> Field types usable for settings */
    private const TYPES = ['composite', 'number', 'select', 'slider', 'string', 'switch'];


    /**
     * Returns the registered settings, their values and global defaults for the admin panel.
     *
     * Secret values are never returned, only if they are stored by the tenant (TRUE) or not
     * (FALSE). Secrets of the configuration are always FALSE because tenants can't keep them.
     *
     * @return array<int, array<string, mixed>> List of settings with group, key, field, value, default and overridden flag
     */
    public static function describe() : array
    {
        $stored = self::stored();
        $result = [];

        foreach( Hooks::get()->settings as $key => $field )
        {
            $group = $field['group'];
            $field = (array) self::field( $key );
            $default = self::secrets( $field, self::mask( $field, config( $key ) ), fn() => false );
            $overridden = array_key_exists( $key, $stored );

            $result[] = [
                'group' => $group,
                'key' => $key,
                'field' => $field,
                'value' => $overridden ? self::mask( $field, $stored[$key] ) : $default,
                'default' => $default,
                'overridden' => $overridden,
            ];
        }

        return $result;
    }


    /**
     * Returns the field definition of a registered setting with resolved options.
     *
     * @param string $key Configuration key, e.g. "cms.navdepth"
     * @return array<string, mixed>|null Field definition or NULL if the key isn't registered
     */
    public static function field( string $key ) : ?array
    {
        return ( $field = self::registered( $key ) ) !== null ? self::resolve( array_diff_key( $field, ['group' => true] ) ) : null;
    }


    /**
     * Returns the value of the current tenant or the configuration value.
     *
     * Only registered keys can be overwritten by tenants, others are always read from the
     * configuration. Secrets are decrypted on each call and fail if they can't be decrypted.
     *
     * @param string $key Configuration key, e.g. "cms.navdepth"
     * @param mixed $default Value if neither the tenant nor the configuration contain a value
     * @return mixed Tenant or configuration value
     */
    public static function get( string $key, mixed $default = null ) : mixed
    {
        $stored = self::stored();

        if( array_key_exists( $key, $stored ) && ( $field = self::registered( $key ) ) !== null ) {
            return self::reveal( $field, $stored[$key] ) ?? $default;
        }

        return config( $key, $default );
    }


    /**
     * Returns an internal value of the current tenant which isn't configurable in the settings panel.
     *
     * Internal values are stored like settings but aren't registered, so they are neither shown
     * nor can be changed by Settings::save() and there's no configuration value as fallback.
     *
     * @param string $key Internal key, e.g. "cms.links.revoked"
     * @param mixed $default Value if the tenant has no value stored
     * @return mixed Stored value of the tenant or the default value
     */
    public static function internal( string $key, mixed $default = null ) : mixed
    {
        return self::registered( $key ) === null ? self::stored()[$key] ?? $default : $default;
    }


    /**
     * Stores an internal value of the current tenant, the caller checks the permissions.
     *
     * @param string $key Internal key which must not be registered as setting, e.g. "cms.links.revoked"
     * @param mixed $value JSON encodable value
     * @param Authenticatable|null $user User changing the value
     * @throws \LogicException If the key is registered as setting
     */
    public static function persist( string $key, mixed $value, ?Authenticatable $user = null ) : void
    {
        if( self::registered( $key ) !== null ) {
            throw new \LogicException( sprintf( 'Setting "%s" must be saved by Settings::save()', $key ) );
        }

        Setting::query()->upsert( [self::row( $key, $value, Utils::editor( $user ) )], ['tenant_id', 'key'], ['value', 'editor', 'updated_at'] );

        self::forget();
    }


    /**
     * Returns the value like get() but without decrypting the secrets.
     *
     * Secrets are TRUE if they are set and FALSE if not, so this works even if they can't be
     * decrypted anymore, e.g. after restoring a backup created with a different APP_KEY.
     * Composite values only contain the registered sub-fields.
     *
     * @param string $key Configuration key, e.g. "cms.ai.write"
     * @param mixed $default Value if neither the tenant nor the configuration contain a value
     * @return mixed Tenant or configuration value without secrets
     */
    public static function masked( string $key, mixed $default = null ) : mixed
    {
        if( ( $field = self::registered( $key ) ) === null ) {
            return config( $key, $default );
        }

        $stored = self::stored();
        $value = array_key_exists( $key, $stored ) ? $stored[$key] : config( $key );

        return self::mask( $field, $value ) ?? $default;
    }


    /**
     * Tests if the current tenant overwrites the configuration value.
     *
     * @param string $key Configuration key, e.g. "cms.ai.write"
     * @return bool TRUE if the tenant value is used instead of the configuration value
     */
    public static function overridden( string $key ) : bool
    {
        return array_key_exists( $key, self::stored() ) && self::registered( $key ) !== null;
    }


    /**
     * Registers the configuration keys tenants can overwrite.
     *
     * The fields use the format of the schema.json fields (type, label, hint, required, min,
     * max, step, options, multiple, pattern) and "composite" fields contain sub-fields in "fields".
     * Supported types are composite, number, select, slider, string and switch.
     * String fields can be "secret" whose values are stored encrypted and never returned.
     * Options can be passed as closure, so they are evaluated when they are used.
     * The current configuration value is the default value of the fields.
     *
     * @param string $group Group of the settings, usually the package name, e.g. "core"
     * @param array<string, array<string, mixed>> $fields Field definitions by configuration key
     * @throws \InvalidArgumentException If the group, a key or a field definition is invalid
     * @throws \LogicException If a key is already registered
     */
    public static function register( string $group, array $fields ) : void
    {
        if( preg_match( '/^[a-z0-9_-]{1,50}$/', $group ) !== 1 ) {
            throw new \InvalidArgumentException( sprintf( 'Invalid settings group "%s"', $group ) );
        }

        $hooks = Hooks::get();

        foreach( $fields as $key => $field )
        {
            if( !is_string( $key ) || preg_match( '/^cms\.[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/', $key ) !== 1 || strlen( $key ) > 100 ) {
                throw new \InvalidArgumentException( sprintf( 'Invalid setting key "%s"', $key ) );
            }

            if( isset( $hooks->settings[$key] ) ) {
                throw new \LogicException( sprintf( 'Setting "%s" is already registered', $key ) );
            }

            self::check( $key, $field );
            $hooks->settings[$key] = ['group' => $group] + $field;
        }
    }


    /**
     * Saves the values of the current tenant, NULL resets a setting to the configuration value.
     *
     * Secrets keep their stored value if TRUE is passed or if they are omitted in composite
     * values, FALSE or an empty string removes them. The last write of a key wins.
     *
     * @param array<string, mixed> $values Values by configuration key
     * @param Authenticatable $user User saving the settings
     * @throws Exceptions\PermissionException If the user isn't allowed to save the settings
     * @throws Exceptions\InvalidInputException If a key or a value is invalid
     */
    public static function save( array $values, Authenticatable $user ) : void
    {
        Permission::check( 'setting:save', $user );
        Permission::checkUnrestricted( $user );

        $values = SettingsValidation::values( $values );
        $editor = Utils::editor( $user );
        $tenant = Tenancy::value();
        $stored = self::stored();
        $rows = $reset = [];

        foreach( $values as $key => $value )
        {
            // removed secrets and kept ones which aren't stored reset the setting too
            if( $value === null || ( $value = self::conceal( (array) self::registered( $key ), $value, $stored[$key] ?? null ) ) === null ) {
                $reset[] = $key;
                continue;
            }

            $rows[] = self::row( $key, $value, $editor );
        }

        DB::connection()->transaction( function() use ( $reset, $rows ) {
            if( $rows ) {
                Setting::query()->upsert( $rows, ['tenant_id', 'key'], ['value', 'editor', 'updated_at'] );
            }

            if( $reset ) {
                Setting::query()->whereIn( 'key', $reset )->delete();
            }
        } );

        // reloaded on the next read, so settings saved concurrently by others are cached too
        self::forget();

        Watch::dispatch( SettingsSaved::class, fn() => self::audit( $user, array_column( $rows, 'key' ), $reset, $tenant ) );
    }


    /**
     * Creates the audit event of saved settings.
     *
     * @param Authenticatable $user User who saved the settings
     * @param array<int, string> $saved Keys of the saved settings
     * @param array<int, string> $reset Keys of the settings reset to the configuration values
     * @param string $tenant Tenant ID
     * @return SettingsSaved Audit event without values because they can be secrets
     */
    private static function audit( Authenticatable $user, array $saved, array $reset, string $tenant ) : SettingsSaved
    {
        $request = app()->bound( 'request' ) ? app( 'request' ) : null;

        return new SettingsSaved(
            actorEmail: (string) data_get( $user, 'email' ),
            saved: $saved,
            reset: $reset,
            ip: (string) ( $request?->ip() ?? '' ),
            userAgent: (string) ( $request?->userAgent() ?? '' ),
            tenant: $tenant,
        );
    }


    /**
     * Validates a field definition and its sub-fields.
     *
     * @param string $name Configuration key or path of the sub-field used in error messages
     * @param mixed $field Field definition
     * @param bool $nested TRUE for sub-fields of composite fields
     * @throws \InvalidArgumentException If the field definition is invalid
     */
    private static function check( string $name, mixed $field, bool $nested = false ) : void
    {
        if( !is_array( $field ) || !in_array( $type = $field['type'] ?? null, self::TYPES, true ) ) {
            throw new \InvalidArgumentException( sprintf( 'Invalid field type of setting "%s"', $name ) );
        }

        if( in_array( $type, ['number', 'slider'], true )
            && ( !is_numeric( $field['min'] ?? null ) || !is_numeric( $field['max'] ?? null ) || $field['min'] > $field['max'] )
        ) {
            throw new \InvalidArgumentException( sprintf( 'Setting "%s" requires numeric "min" and "max" values', $name ) );
        }

        if( isset( $field['step'] ) && ( !is_numeric( $field['step'] ) || $field['step'] <= 0 ) ) {
            throw new \InvalidArgumentException( sprintf( 'Step of setting "%s" must be a positive number', $name ) );
        }

        if( $type === 'select' && !is_array( $field['options'] ?? null ) && !( $field['options'] ?? null ) instanceof \Closure ) {
            throw new \InvalidArgumentException( sprintf( 'Options of setting "%s" must be an array or a closure', $name ) );
        }

        if( !empty( $field['secret'] ) && $type !== 'string' ) {
            throw new \InvalidArgumentException( sprintf( 'Only string fields can be secret in setting "%s"', $name ) );
        }

        if( $type === 'composite' )
        {
            $subfields = $field['fields'] ?? null;

            if( $nested || !is_array( $subfields ) || $subfields === [] ) {
                throw new \InvalidArgumentException( sprintf( 'Setting "%s" requires sub-fields and can\'t be nested', $name ) );
            }

            foreach( $subfields as $code => $subfield )
            {
                if( !is_string( $code ) || preg_match( '/^[A-Za-z0-9_-]{1,50}$/', $code ) !== 1 ) {
                    throw new \InvalidArgumentException( sprintf( 'Invalid sub-field name in setting "%s"', $name ) );
                }

                self::check( $name . '.' . $code, $subfield, true );
            }
        }
    }


    /**
     * Encrypts the secrets of the value, TRUE or omitted secrets keep the stored ones.
     *
     * @param array<string, mixed> $field Field definition
     * @param mixed $value Validated value which isn't NULL
     * @param mixed $stored Stored value of the tenant or NULL if there's none
     * @return mixed Value with encrypted secrets or NULL if nothing remains to be stored
     */
    private static function conceal( array $field, mixed $value, mixed $stored ) : mixed
    {
        return self::secrets( $field, $value, function( mixed $secret, ?string $code ) use ( $stored ) {
            if( $secret === null || $secret === true ) {
                $old = $code === null ? $stored : ( $stored[$code] ?? null );
                return is_string( $old ) ? $old : null;
            }

            return is_string( $secret ) && $secret !== '' ? Crypt::encryptString( $secret ) : null;
        } );
    }


    /**
     * Replaces the secrets by TRUE if they are set and FALSE if not.
     *
     * @param array<string, mixed> $field Field definition
     * @param mixed $value Stored or configuration value
     * @return mixed Value without secrets
     */
    private static function mask( array $field, mixed $value ) : mixed
    {
        // only the registered sub-fields, configuration arrays can contain more entries
        if( $field['type'] === 'composite' ) {
            $value = array_intersect_key( is_array( $value ) ? $value : [], (array) $field['fields'] );
        }

        return self::secrets( $field, $value, fn( mixed $secret ) => is_string( $secret ) && $secret !== '' );
    }


    /**
     * Returns the registered field definition without resolving the options.
     *
     * @return array<string, mixed>|null Field definition or NULL if the key isn't registered
     */
    private static function registered( string $key ) : ?array
    {
        return Hooks::get()->settings[$key] ?? null;
    }


    /**
     * Evaluates the options closures of the field and its sub-fields and adds the secret length.
     *
     * @param array<string, mixed> $field Field definition
     * @return array<string, mixed> Field definition with option lists
     */
    private static function resolve( array $field ) : array
    {
        if( !empty( $field['secret'] ) ) {
            $field['max'] ??= self::MAX_SECRET;
        }

        if( ( $options = $field['options'] ?? null ) instanceof \Closure ) {
            $field['options'] = (array) $options();
        }

        if( is_array( $field['fields'] ?? null ) ) {
            $field['fields'] = array_map( fn( $subfield ) => self::resolve( $subfield ), $field['fields'] );
        }

        return $field;
    }


    /**
     * Decrypts the secrets of the stored value.
     *
     * @param array<string, mixed> $field Field definition
     * @param mixed $value Stored value
     * @return mixed Value with decrypted secrets
     * @throws \Illuminate\Contracts\Encryption\DecryptException If a secret can't be decrypted
     */
    private static function reveal( array $field, mixed $value ) : mixed
    {
        return self::secrets( $field, $value, fn( mixed $secret ) => is_string( $secret ) ? Crypt::decryptString( $secret ) : null );
    }


    /**
     * Returns the database row of a tenant value.
     *
     * @param string $key Setting or internal key
     * @param mixed $value JSON encodable value
     * @param string $editor Name of the editor changing the value
     * @return array{tenant_id: string, key: string, value: string, editor: string}
     */
    private static function row( string $key, mixed $value, string $editor ) : array
    {
        return [
            'tenant_id' => Tenancy::value(),
            'key' => $key,
            'value' => json_encode( $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
            'editor' => $editor,
        ];
    }


    /**
     * Replaces the secret of a string field or the secrets of a composite value.
     *
     * The callback gets the secret (NULL if missing) and the sub-field code (NULL for string
     * fields), secrets of composite values are removed if the callback returns NULL.
     *
     * @param array<string, mixed> $field Field definition
     * @param mixed $value Field value
     * @param \Closure $fn Callback returning the new secret
     * @return mixed Value with replaced secrets
     */
    private static function secrets( array $field, mixed $value, \Closure $fn ) : mixed
    {
        if( !empty( $field['secret'] ) ) {
            return $fn( $value, null );
        }

        if( $field['type'] !== 'composite' || !is_array( $value ) ) {
            return $value;
        }

        foreach( (array) $field['fields'] as $code => $subfield )
        {
            if( !empty( $subfield['secret'] ) && ( $value[$code] = $fn( $value[$code] ?? null, $code ) ) === null ) {
                unset( $value[$code] );
            }
        }

        return $value;
    }


    /**
     * Removes the cached values of the current tenant after they have been changed.
     *
     * Done under the lock of stored(), so a refill which read the values before the change
     * can't write them back after the cache has been removed.
     */
    private static function forget() : void
    {
        $key = Tenancy::key( self::CACHE );

        try {
            Cache::lock( $key . ':lock', self::LOCK_TTL )->block( self::LOCK_WAIT, fn() => Cache::memo()->forget( $key ) );
        } catch( LockTimeoutException $e ) {
            Cache::memo()->forget( $key ); // better than keeping the old values for a day
        }
    }


    /**
     * Returns the stored values of the current tenant, secrets are still encrypted.
     *
     * Cached for a day and memoized for the request, saving the settings removes the cache.
     * Refilled under a lock shared with forget(), so concurrent changes are never overwritten
     * by older values, e.g. revoked access links.
     *
     * @return array<string, mixed> Stored values by configuration key
     */
    private static function stored() : array
    {
        $key = Tenancy::key( self::CACHE );

        if( is_array( $stored = Cache::memo()->get( $key ) ) ) {
            return $stored;
        }

        $load = fn() => Setting::query()->pluck( 'value', 'key' )->all();

        try {
            return Cache::lock( $key . ':lock', self::LOCK_TTL )->block( self::LOCK_WAIT, function() use ( $key, $load ) {
                // refilled by another request while waiting, the memoized miss must be bypassed
                if( !is_array( $stored = Cache::get( $key ) ) ) {
                    $stored = $load();
                }

                Cache::memo()->put( $key, $stored, self::CACHE_TTL );
                return $stored;
            } );
        } catch( LockTimeoutException $e ) {
            return $load(); // correct values without caching them
        }
    }
}
