# Pagible Cashier Paddle

Paddle provider package for [Pagible Cashier](https://github.com/aimeos/pagible-cashier). It requires Laravel Cashier Paddle and conflicts with all other Pagible and upstream Cashier providers, so only one provider package can be installed per application.

## Installation

```bash
composer require aimeos/pagible-cashier-paddle
```

## User model

Add `Aimeos\Cms\Concerns\CashierAccess` and `Laravel\Paddle\Billable` to the application user model as described in the [Pagible Cashier guide](https://github.com/aimeos/pagible-cashier).

## Environment

Configure the public application URL and the provider credentials:

```dotenv
APP_URL=https://example.com
PADDLE_CLIENT_SIDE_TOKEN=...
PADDLE_API_KEY=...
# Enable for local and staging sandbox accounts:
PADDLE_SANDBOX=true
```

## Install command

The installer publishes and runs the migrations:

```bash
php artisan cms:install:cashier
```

## Webhooks

Checkout and webhook processing remain unavailable until `PADDLE_WEBHOOK_SECRET` is configured.

Create a Paddle notification destination for the application's public `/paddle/webhook` URL. Configure it to send Cashier's normal event set and ensure it includes `transaction.completed`, `subscription.created`, `subscription.canceled`, `adjustment.created`, and `adjustment.updated`. The two adjustment events are required for refund and chargeback revocation.

Copy that destination's endpoint secret into the application configuration:

```dotenv
PADDLE_WEBHOOK_SECRET=...
```

See the Pagible Cashier guide for the [webhook behaviour](https://github.com/aimeos/pagible-cashier#webhooks).

## Verify

Reload cached configuration, then verify the local setup and review the printed Paddle dashboard checklist:

```bash
php artisan config:clear
php artisan cms:cashier:check
```

## Pricing fields

* **Payment reference:** A Paddle price ID (`pri_...`).
* **Payment type:** Must match whether the Paddle price is recurring (`subscription`) or one-time (`once`).
* **Billing interval:** Not used.

See the [Pagible Cashier guide](https://github.com/aimeos/pagible-cashier) for the access catalog, pricing element, and restricted-page workflow.

## Checkout

Checkout opens the inline Paddle.js checkout. Paddle only displays it after you set a default payment link in the Paddle dashboard (**Checkout > Checkout configuration**). For live accounts, the domain of that link must also be approved by Paddle; sandbox accounts work on any domain.

## License

MIT
