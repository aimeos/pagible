<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms;

use Aimeos\Cms\Http\Middleware\CashierWebhook;
use Illuminate\Support\ServiceProvider as Provider;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Console\WebhookCommand;
use Laravel\Cashier\Events\WebhookReceived;


class CashierStripeServiceProvider extends Provider
{
    /**
     * Registers required events, verified webhook handling, webhook guarding, and tax calculation.
     */
    public function boot(): void
    {
        if( config( 'cms.cashier.tax' ) ) {
            Cashier::calculateTaxes();
        }

        $events = (array) ( config( 'cashier.webhook.events' ) ?: WebhookCommand::DEFAULT_EVENTS );

        config( ['cashier.webhook.events' => array_values( array_unique( [...$events, ...CashierStripe::EVENTS] ) )] );

        CashierWebhook::register( 'cashier.webhook.secret', WebhookReceived::class,
            fn( WebhookReceived $event ) => app( CashierStripe::class )->webhook( $event->payload )
        );
    }


    /**
     * Registers Stripe as the active Pagible Cashier provider.
     */
    public function register(): void
    {
        $this->app->singleton( CashierStripe::class );
        $this->app->alias( CashierStripe::class, CashierProvider::class );
    }
}
