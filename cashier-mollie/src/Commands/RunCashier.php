<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Commands;

use Aimeos\Cms\CashierMollie;
use Aimeos\Cms\Tenancy;
use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;


/**
 * Processes due Cashier Mollie order items in the tenants of their owners.
 */
class RunCashier extends Command
{
    protected $signature = 'cms:cashier:run';

    protected $description = 'Processes due Cashier Mollie order items in the tenants of their owners';


    /**
     * Creates and pays the orders of due items like "cashier:run", grouped by the tenants of their owners.
     */
    public function handle( CashierMollie $provider ) : int
    {
        $items = Cashier::$orderItemModel::shouldProcess()->with( ['owner' => fn( $query ) => $query->withoutGlobalScopes()] )->get();
        $count = 0;
        $status = self::SUCCESS;

        [$known, $unknown] = $items->partition( fn( $item ) => $item->owner );

        if( $unknown->isNotEmpty() ) {
            $this->warn( sprintf( 'Skipped %d order items of unknown owners.', $unknown->count() ) );
        }

        foreach( $known->groupBy( fn( $item ) => $provider->tenantOf( $item->owner ) ) as $tenant => $list )
        {
            try
            {
                $count += Tenancy::run( (string) $tenant, fn() => $list->chunkByOwnerAndCurrency()
                    ->map( fn( $chunk ) => Cashier::$orderModel::createFromItems( $chunk )->processPayment() )
                    ->count()
                );
            }
            catch( \Throwable $e )
            {
                report( $e );
                $this->error( sprintf( 'Failed to process the order items of tenant "%s": %s', $tenant, $e->getMessage() ) );
                $status = self::FAILURE;
            }
        }

        $this->info( sprintf( 'Created %d orders.', $count ) );
        return $status;
    }
}
