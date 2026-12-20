<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Models;

use Aimeos\Cms\Events\CashierChanged;
use Aimeos\Cms\Watch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Purchase history entry of a payment-derived access change or an ignored CMS payment.
 *
 * Entries are stored on the connection of the users table, so access changes and their
 * history entries are committed or rolled back together. Every created entry is dispatched
 * as CashierChanged audit event after the commit.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $action "grant", "renew", "revoke", or "ignored"
 * @property string $provider
 * @property string $source_id
 * @property string $role
 * @property int $quantity
 * @property string $reason
 * @property \Illuminate\Support\Carbon|null $ends_at
 * @property \Illuminate\Support\Carbon $occurred_at
 * @method static \Illuminate\Database\Eloquent\Builder<static> withoutTenancy()
 */
class CashierEvent extends Model
{
    use MassPrunable;

    public $timestamps = false;

    /** @var array<string, mixed> */
    protected $attributes = [
        'quantity' => 1,
        'reason' => '',
    ];

    protected $table = 'cms_cashier_events';


    /**
     * Returns the connection of the users table, so history entries share its transactions.
     */
    public function getConnectionName()
    {
        return $this->connection !== null ? parent::getConnectionName() : ( new ( self::userClass() )() )->getConnectionName();
    }


    /**
     * Returns the entries of all tenants older than "cms.cashier.retention" days, none if not at least one.
     *
     * @return Builder<static>
     */
    public function prunable() : Builder
    {
        $days = config( 'cms.cashier.retention' );
        $query = static::withoutTenancy();

        return is_numeric( $days ) && $days >= 1
            ? $query->where( 'occurred_at', '<', now()->subDays( (int) $days ) )
            : $query->whereRaw( '1 = 0' );
    }


    /**
     * Returns the user of the entry, NULL if the user doesn't exist anymore.
     *
     * @return BelongsTo<Model, $this>
     */
    public function user() : BelongsTo
    {
        return $this->belongsTo( self::userClass(), 'user_id' );
    }


    /**
     * Limits queries to the current tenant and dispatches created entries to the watch log.
     */
    protected static function booted() : void
    {
        static::addGlobalScope( new \Aimeos\Cms\Scopes\Tenancy() );
        static::created( fn( self $entry ) => Watch::dispatch( CashierChanged::class, fn() => new CashierChanged( $entry ) ) );
    }


    /**
     * @return array<string, string>
     */
    protected function casts() : array
    {
        return [
            'ends_at' => 'datetime',
            'occurred_at' => 'datetime',
            'quantity' => 'integer',
        ];
    }


    /**
     * Returns the configured user model class.
     *
     * @return class-string<Model>
     */
    private static function userClass() : string
    {
        return config( 'auth.providers.users.model', 'App\\Models\\User' );
    }
}
