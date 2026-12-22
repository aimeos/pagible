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

The checkout page is shown in the language of the buyer: the language of the page for pricing elements and the `locale` of the product data for checkouts of your application. Regional languages without own Stripe language use the base language, e.g. German for `de-CH`, and languages Stripe doesn't support use the language of the browser.

## Taxes

With `CMS_CASHIER_TAX=true`, which calls Laravel Cashier's `Cashier::calculateTaxes()` and therefore enables Stripe Tax for all Cashier payments of your application, the checkout calculates the taxes with [Stripe Tax](https://docs.stripe.com/tax), requires the billing address and lets businesses enter their tax ID, e.g. their EU VAT ID for the reverse charge. The address, name and tax ID are saved to the Stripe customer.

One-time payments also create an invoice, because businesses need one with both tax IDs for the reverse charge, and subscriptions get invoices anyway. Stripe charges a fee for each invoice of a one-time payment. Set `CMS_CASHIER_INVOICES=false` to create no invoices for one-time payments, or `CMS_CASHIER_INVOICES=true` to create them without calculating taxes, e.g. if you're exempt from VAT. Unset, invoices follow the tax calculation, also if your application calls `Cashier::calculateTaxes()` itself. Enter your business details and tax ID for the invoices in the Stripe dashboard and enable emailing invoices to customers.

Activate Stripe Tax in test and live mode before, otherwise Stripe rejects the checkout:

* Enter the origin address of your business in the tax settings.
* Choose the default tax behavior of prices: **inclusive** if taxes are included in the price, as required for consumers in the EU, or **exclusive** to add them at checkout.
* Choose the default tax code or the tax code of your products, e.g. one for software as a service.
* Add the tax registrations of the countries you collect taxes in, e.g. the EU One-Stop-Shop. Stripe calculates no tax for countries without a registration.

Stripe applies the reverse charge to any tax ID in a valid format and verifies EU VAT IDs afterwards without blocking the checkout. Review unverified tax IDs of your customers in the Stripe dashboard, because you owe the tax if a buyer entered an invalid one.

## Terms

Set `CMS_CASHIER_TERMS` to show a required checkbox for accepting your terms before customers can pay, for one-time payments and subscriptions. The value is the translation key of the text next to the checkbox:

```
CMS_CASHIER_TERMS=cashier.terms
```

Add the text in each language to your translation files, e.g. `lang/en/cashier.php` and `lang/de/cashier.php`. It can have up to 1200 characters and may contain Markdown links:

```php
return [
    'terms' => 'I agree to the [terms](https://example.com/terms) and want access right away. I know that I lose my right of withdrawal with it.',
];
```

The text is shown in the language of the buyer or of the checkout page (see [Checkout](#checkout)), e.g. from `lang/pt-BR/cashier.php`, `lang/pt_BR/cashier.php` or `lang/pt/cashier.php` for `pt-BR`, and from `lang/no/cashier.php` or `lang/nb/cashier.php` for Norwegian, and in the fallback language of your application if there's no translation. If Stripe chooses the language of the browser, the current language of your application is used. A text instead of a translation key is shown as is in all languages.

In the EU, consumers can withdraw from online purchases within 14 days. For digital content, the right of withdrawal only ends early if they expressly agree that delivery starts right away and confirm that they lose the right, so the text should include both. Have a lawyer check the wording.

Enter the URL of your terms in the public details of your Stripe account in test and live mode before, otherwise Stripe rejects the checkout. Without a value, no checkbox is shown.

## License

MIT
