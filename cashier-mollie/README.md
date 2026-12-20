# Pagible Cashier Mollie

Mollie provider package for [Pagible Cashier](https://github.com/aimeos/pagible-cashier). It requires Cashier Mollie and conflicts with all other Pagible and upstream Cashier providers, so only one provider package can be installed per application.

## Installation

```bash
composer require aimeos/pagible-cashier-mollie
```

## User model

Add `Aimeos\Cms\Concerns\CashierAccess` and `Laravel\Cashier\Billable` to the application user model as described in the [Pagible Cashier guide](https://github.com/aimeos/pagible-cashier).

## Environment

Configure the public application URL and the Mollie API key:

```dotenv
APP_URL=https://example.com
MOLLIE_KEY=test_...
```

`APP_URL` must be reachable by Mollie because the webhook URLs sent with payments, e.g. the renewal payments created by the scheduler, are built from it. Use a live key in production and enable the required payment methods in your Mollie dashboard.

## Install command

The installer publishes and runs the migrations:

```bash
php artisan cms:install:cashier
```

Run Laravel's scheduler continuously. The package schedules its `cms:cashier:run` command every five minutes to create subscription renewal payments. It works like Mollie's `cashier:run` command but processes the due order items in the tenants of their owners, so schedule it instead of `cashier:run` in tenant-aware applications.

## Webhooks

Mollie needs no webhook configuration in its dashboard because the webhook URLs are sent with each payment. They are registered at these paths, where `{token}` is derived from `APP_KEY`:

* `webhooks/mollie/{token}`
* `webhooks/mollie/aftercare/{token}`
* `webhooks/mollie/first-payment/{token}`

Keep these routes public. Rotating `APP_KEY` changes the paths, so keep the previous value in Laravel's `APP_PREVIOUS_KEYS` setting until all existing subscriptions have ended and Mollie no longer retries webhooks for the old paths. Previous keys also keep existing subscription plans valid.

See the Pagible Cashier guide for the [webhook behaviour](https://github.com/aimeos/pagible-cashier#webhooks).

## Verify

Reload cached configuration, then verify the local setup and review the printed scheduler and webhook checklist:

```bash
php artisan config:clear
php artisan cms:cashier:check
```

## Pricing fields

* **Payment reference:** The decimal amount with exactly two digits, such as `19.00`, for both subscriptions and one-time payments.
* **Currency:** Its three-letter uppercase code.
* **Billing interval:** Required for subscriptions, from 1 to 365 days. One-time payments may omit it or use `0`.

No `cashier_plans.php` configuration is needed. Keep package names to 80 characters or fewer because they become the invoice description.

See the [Pagible Cashier guide](https://github.com/aimeos/pagible-cashier) for the access catalog, pricing element, and restricted-page workflow.

## Checkout

Checkout opens the hosted Mollie checkout.

## License

MIT
