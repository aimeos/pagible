<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Http\Middleware;

use Aimeos\Cms\CashierMollie;
use Aimeos\Cms\CashierMolliePayment;
use Illuminate\Http\Request;


/**
 * Validates untrusted Mollie webhook input and handles it in the tenant of the payment owner.
 */
class MollieWebhook
{
    /**
     * Continues only for a valid Mollie payment identifier.
     */
    public function handle( Request $request, \Closure $next ) : mixed
    {
        CashierMolliePayment::id( $request->input( 'id' ) );

        return app( CashierMollie::class )->tenant( $request, $next );
    }
}
