<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Concerns;

use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Database\Eloquent\SoftDeletes;


/**
 * Configures the payment-derived access projection on the host user model.
 *
 * @phpstan-require-extends \Illuminate\Database\Eloquent\Model
 */
trait CashierAccess
{
    /**
     * Removes the purchase history of users when they are deleted permanently.
     */
    public static function bootCashierAccess(): void
    {
        $event = in_array( SoftDeletes::class, class_uses_recursive( static::class ) ) ? 'forceDeleted' : 'deleted';

        static::registerModelEvent( $event, function( self $user ) {
            CashierEvent::withoutTenancy()->where( 'user_id', (string) $user->getKey() )->delete();
        } );
    }


    /**
     * Casts and protects the reserved users.access projection.
     */
    public function initializeCashierAccess(): void
    {
        $this->mergeCasts( ['access' => 'array'] );
        $this->mergeGuarded( ['access'] );
        $this->setHidden( array_unique( [...$this->getHidden(), 'access'] ) );
    }
}
