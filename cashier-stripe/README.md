# Pagible Cashier Stripe

Stripe provider package for [Pagible Cashier](https://github.com/aimeos/pagible-cashier). It requires Laravel Cashier Stripe and conflicts with all other Pagible and upstream Cashier providers, so only one provider package can be installed per application.

## Installation

```bash
composer require aimeos/pagible-cashier-stripe
```

## User model

Add `Aimeos\Cms\Concerns\CashierAccess` and `Laravel\Cashier\Billable` to the application user model as described in the [Pagible Cashier guide](https://github.com/aimeos/pagible-cashier).

## Environment

Configure the public application URL and the Stripe API credentials:

```dotenv
APP_URL=https://example.com
STRIPE_KEY=pk_...
STRIPE_SECRET=sk_...
```

## Install command

The installer publishes and runs the migrations. In interactive runs, it validates the Stripe prerequisites, displays the registered webhook URL, and offers to create the endpoint with **yes** as the default:

```bash
php artisan cms:install:cashier
```

For an automated deployment, webhook creation is skipped unless it is requested explicitly. `--webhook` creates it without a second prompt:

```bash
php artisan cms:install:cashier --webhook --no-interaction
```

## Webhooks

Checkout and webhook processing remain unavailable until `STRIPE_WEBHOOK_SECRET` is configured.

Instead of the installer, you can also use Cashier's own `php artisan cashier:webhook` command. The package adds the events it requires to `cashier.webhook.events`, so the endpoint created by that command includes them too.

To create the endpoint manually in the Stripe dashboard instead, point it to `https://example.com/stripe/webhook`. Select Cashier's default webhook events (see the [Laravel Cashier documentation](https://laravel.com/docs/billing#handling-stripe-webhooks)) and ensure it also includes these events:

* `checkout.session.completed`
* `checkout.session.async_payment_succeeded`
* `customer.subscription.created`
* `customer.subscription.updated`
* `customer.subscription.deleted`
* `invoice.paid`
* `charge.refunded`
* `charge.dispute.created`

Retrieve the endpoint's signing secret from the Stripe dashboard and configure it:

```dotenv
STRIPE_WEBHOOK_SECRET=whsec_...
```

See the Pagible Cashier guide for the [webhook behaviour](https://github.com/aimeos/pagible-cashier#webhooks).

## Verify

Reload cached configuration, then verify the local setup:

```bash
php artisan config:clear
php artisan cms:cashier:check
```

The installer and readiness check finish with a **Developer next steps** section containing failed local checks and the remaining Stripe dashboard and purchase-flow tasks.

## Pricing fields

* **Payment reference:** A Stripe price ID (`price_...`).
* **Payment type:** Must match whether the Stripe price is recurring (`subscription`) or one-time (`once`).
* **Billing interval:** Not used.
* **Currency:** Must be the currency of the Stripe price; use one Stripe price per currency.

See the [Pagible Cashier guide](https://github.com/aimeos/pagible-cashier) for the access catalog, pricing element, and restricted-page workflow.

## Checkout

Checkout opens Stripe's hosted checkout page. Buyers can enter promotion codes created in the Stripe dashboard if your application starts the checkout with `'promotions' => true` in the product data (see [Checkout from your application](https://github.com/aimeos/pagible-cashier#checkout-from-your-application)). Checkouts of pricing elements never accept promotion codes. Restrict codes to their products in the Stripe dashboard anyway, so a code for one product can't be used for another one that accepts codes.

Checkouts made free by a 100% promotion code grant access too, with the Checkout session ID (`cs_...`) as payment source.

## License

MIT
