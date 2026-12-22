<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Checkout;
use Laravel\Cashier\Http\Middleware\VerifyWebhookSignature;


/**
 * Stripe checkout and verified lifecycle handling.
 *
 * @phpstan-import-type ProductData from CashierProduct
 * @phpstan-import-type TokenData from CashierToken
 */
class CashierStripe extends CashierProvider
{
    public const EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'invoice.paid',
        'charge.refunded',
        'charge.dispute.created',
    ];

    // languages of the Stripe checkout page by lower case language code
    protected const LOCALES = [
        'bg' => 'bg', 'cs' => 'cs', 'da' => 'da', 'de' => 'de', 'el' => 'el', 'en' => 'en', 'en-gb' => 'en-GB',
        'es' => 'es', 'es-419' => 'es-419', 'et' => 'et', 'fi' => 'fi', 'fil' => 'fil', 'fr' => 'fr', 'fr-ca' => 'fr-CA',
        'hr' => 'hr', 'hu' => 'hu', 'id' => 'id', 'it' => 'it', 'ja' => 'ja', 'ko' => 'ko', 'lt' => 'lt', 'lv' => 'lv',
        'ms' => 'ms', 'mt' => 'mt', 'nb' => 'nb', 'nl' => 'nl', 'no' => 'nb', 'pl' => 'pl', 'pt' => 'pt', 'pt-br' => 'pt-BR',
        'ro' => 'ro', 'ru' => 'ru', 'sk' => 'sk', 'sl' => 'sl', 'sv' => 'sv', 'th' => 'th', 'tr' => 'tr', 'vi' => 'vi',
        'zh' => 'zh', 'zh-hk' => 'zh-HK', 'zh-tw' => 'zh-TW',
    ];

    protected string $provider = 'stripe';


    /**
     * Schedules cancellation of a CMS-created Stripe subscription.
     */
    public function cancel( Authenticatable $user, string $subscription ) : void
    {
        $this->cancelSubscription( $user, $subscription, 'stripe_id' );
    }


    /**
     * Returns the local payer of a Stripe webhook from its customer.
     */
    public function payer( Request $request ) : ?Model
    {
        $data = $request->json( 'data.object' );
        $data = is_array( $data ) ? $data : [];
        $customer = ( $data['object'] ?? null ) === 'customer' ? ( $data['id'] ?? null ) : ( $data['customer'] ?? null );

        if( $customer === null && $request->json( 'type' ) === 'charge.dispute.created' )
        {
            // disputes carry no customer, so verify the signature before calling the API
            ( new VerifyWebhookSignature() )->handle( $request, fn() => null );
            $customer = data_get( $this->charge( $data['charge'] ?? null ), 'customer' );
        }

        return is_string( $customer ) && $customer !== ''
            ? Cashier::$customerModel::query()->withoutGlobalScopes()->where( 'stripe_id', $customer )->first()
            : null;
    }


    /**
     * Projects supported Stripe lifecycle events onto user access.
     *
     * @param array<string, mixed> $payload
     */
    public function webhook( array $payload ) : void
    {
        $type = $payload['type'] ?? null;
        $data = data_get( $payload, 'data.object' );
        $data = is_array( $data ) ? $data : [];
        $at = $payload['created'] ?? null;

        if( in_array( $type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true )
            && ( $data['mode'] ?? null ) === 'payment'
            // 100% promotion codes complete the checkout without payment
            && in_array( $data['payment_status'] ?? null, ['paid', 'no_payment_required'], true )
        ) {
            $this->grant( $data, (string) ( $data['payment_intent'] ?? $data['id'] ?? '' ), 'once', null, $at );
        }
        elseif( $type === 'customer.subscription.created' && ( $data['status'] ?? null ) === 'trialing' )
        {
            $this->grant( $data, (string) ( $data['id'] ?? '' ), 'subscription', self::period( $data ), $at );
        }
        elseif( $type === 'invoice.paid' )
        {
            $subscription = $this->paid( $data );

            if( in_array( data_get( $subscription, 'status' ), ['active', 'trialing'], true ) )
            {
                $this->grant( $subscription, (string) data_get( $subscription, 'id', '' ), 'subscription', self::period( $subscription ), $at );
            }
        }
        elseif( $type === 'customer.subscription.deleted' )
        {
            $this->remove( $data, (string) ( $data['id'] ?? '' ), $at );
        }
        elseif( $type === 'charge.refunded' && (int) ( $data['amount_refunded'] ?? 0 ) >= (int) ( $data['amount'] ?? 1 ) )
        {
            $this->remove( $data, $this->source( $data ), $at );
        }
        elseif( $type === 'charge.dispute.created' )
        {
            $charge = $this->charge( $data['charge'] ?? null );
            $this->remove( $charge, $this->source( $charge ), $at );
        }
    }


    /**
     * Resolves the charge behind a Stripe dispute.
     *
     * The charge is retrieved once per request because the tenant lookup and the webhook need it.
     *
     * @return array<string, mixed>|object
     */
    protected function charge( mixed $charge ) : array|object
    {
        if( is_string( $charge ) && $charge !== '' ) {
            return once( fn() => Cashier::stripe()->charges->retrieve( $charge, ['expand' => ['invoice']] ) );
        }

        return is_array( $charge ) || is_object( $charge ) ? $charge : [];
    }


    /**
     * Resolves the local billable owner of a Stripe source.
     *
     * @param array<string, mixed>|object $data
     */
    protected function owner( array|object $data, string $id ) : ?Authenticatable
    {
        $customer = data_get( $data, 'customer' );
        $user = is_string( $customer ) ? Cashier::findBillable( $customer ) : null;

        return $user instanceof Authenticatable ? $user : null;
    }


    /**
     * Resolves the subscription paid by an invoice.
     *
     * @param array<string, mixed>|object $invoice
     * @return array<string, mixed>|object
     */
    protected function paid( array|object $invoice ) : array|object
    {
        $subscription = data_get( $invoice, 'subscription' )
            ?? data_get( $invoice, 'parent.subscription_details.subscription' );

        if( is_string( $subscription ) && $subscription !== '' ) {
            return Cashier::stripe()->subscriptions->retrieve( $subscription, [] );
        }

        return is_array( $subscription ) || is_object( $subscription ) ? $subscription : [];
    }


    /**
     * Retrieves the provider source that owns otherwise missing CMS metadata.
     *
     * @param array<string, mixed>|object $data
     * @return array<string, mixed>|object
     */
    protected function proof( array|object $data, string $id ) : array|object
    {
        if( str_starts_with( $id, 'sub_' ) ) {
            return Cashier::stripe()->subscriptions->retrieve( $id, [] );
        }

        if( str_starts_with( $id, 'pi_' ) ) {
            return Cashier::stripe()->paymentIntents->retrieve( $id, [] );
        }

        return $data;
    }


    /**
     * Starts Stripe Checkout for a one-time price or subscription.
     *
     * @param ProductData $product
     * @param array<string, string> $metadata
     */
    protected function start( Authenticatable $user, array $product, array $metadata ) : Checkout
    {
        if( trim( (string) config( 'cashier.webhook.secret' ) ) === '' ) {
            abort( 503 );
        }

        // Laravel style codes like "pt_BR" too
        $lang = strtr( (string) ( $product['locale'] ?? '' ), '_', '-' );
        $lang = Utils::isValidLang( $lang ) ? $lang : '';
        $locale = $this->locale( $lang );

        $options = [
            'success_url' => $product['url'],
            'cancel_url' => $this->previous(),
            // only checkouts of the application enable them, pricing elements never do
            'allow_promotion_codes' => !empty( $product['promotions'] ),
            // unsupported languages let Stripe choose the language of the browser
            'locale' => $locale ?? 'auto',
        ] + $this->tax() + $this->terms( $lang, $locale );

        if( $product['kind'] === 'once' )
        {
            // existing customers don't need to be retrieved from Stripe again
            /** @phpstan-ignore method.notFound, method.notFound */
            $customer = $user->stripeId() ?: $user->createAsStripeCustomer()->id;

            return Checkout::guest()->create( [$product['reference'] => 1], $options + [
                'customer' => $customer,
                'metadata' => $metadata,
                'payment_intent_data' => ['metadata' => $metadata],
            ] + $this->invoice() );
        }

        $type = CashierAccess::subscription( Tenancy::value(), $product['access'] );

        /** @phpstan-ignore method.notFound */
        return $user->newSubscription( $type, $product['reference'] )
            ->checkout( $options + [
                'metadata' => $metadata,
                'subscription_data' => ['metadata' => $metadata],
            ] );
    }


    /**
     * Returns the checkout options for an invoice of one-time payments if invoices are enabled or taxes are calculated.
     *
     * Businesses need an invoice with both tax IDs for the reverse charge, while subscriptions get
     * invoices anyway. The invoices of one-time payments are ignored by the webhook because they
     * have no subscription and the payment is granted by the completed checkout.
     *
     * @return array<string, mixed>
     */
    protected function invoice() : array
    {
        // empty and unrecognized values like "CMS_CASHIER_INVOICES=" are unset too
        $flag = config( 'cms.cashier.invoices' );
        $enabled = $flag !== null && $flag !== '' ? filter_var( $flag, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE ) : null;

        return ( $enabled ?? Cashier::$calculatesTaxes ) ? ['invoice_creation' => ['enabled' => true]] : [];
    }


    /**
     * Returns the language of the Stripe checkout page for the language of the buyer.
     *
     * Regional languages without own checkout language use the base language, e.g. "de" for "de-CH".
     *
     * @param string $lang Language of the buyer, e.g. "pt-BR", or empty if unknown
     * @return string|null Stripe checkout language, e.g. "pt-BR", or NULL if unsupported
     */
    protected function locale( string $lang ) : ?string
    {
        $lang = strtolower( $lang );
        return static::LOCALES[$lang] ?? static::LOCALES[explode( '-', $lang )[0]] ?? null;
    }


    /**
     * Returns the checkout options for the required checkbox accepting the terms if a text is configured.
     *
     * The configured value is translated into the language of the buyer or of the checkout page, e.g. "no"
     * or "nb", each also with Laravel style codes and the base language, so translation keys and untranslated
     * texts both work. Stripe links the terms URL from the public details of the account and rejects the
     * checkout without it.
     *
     * @param string $lang Language of the buyer, e.g. "es-MX", or empty if unknown
     * @param string|null $locale Stripe checkout language, e.g. "es", or NULL for the application language
     * @return array<string, mixed>
     */
    protected function terms( string $lang, ?string $locale ) : array
    {
        if( ( $key = trim( (string) config( 'cms.cashier.terms' ) ) ) === '' ) {
            return [];
        }

        // regional translations like "fr-CA" or Laravel style "fr_CA" first, then the base language
        $codes = collect( [$lang, $locale] )->filter()
            ->flatMap( fn( $code ) => [$code, strtr( $code, '-', '_' ), explode( '-', $code )[0]] );
        $locale = $codes->first( fn( $code ) => Lang::hasForLocale( $key, $code ) ) ?? $locale;

        $text = Lang::get( $key, [], $locale );
        $text = is_string( $text ) ? trim( $text ) : '';

        return $text !== '' ? [
            'consent_collection' => ['terms_of_service' => 'required'],
            'custom_text' => ['terms_of_service_acceptance' => ['message' => $text]],
        ] : [];
    }


    /**
     * Returns the checkout options Laravel Cashier doesn't add itself if taxes are calculated.
     *
     * Cashier enables Stripe Tax, the tax ID collection and the required billing address. Stripe Tax also
     * requires the address of existing customers, so the address entered in the checkout is saved.
     *
     * @return array<string, mixed>
     */
    protected function tax() : array
    {
        return Cashier::$calculatesTaxes ? ['customer_update' => ['address' => 'auto']] : [];
    }


    /**
     * Verifies that a subscription still contains the signed Stripe price.
     *
     * @param array<string, mixed>|object $data
     * @param TokenData $meta
     */
    protected function verify( array|object $data, array $meta, Authenticatable $user ) : bool
    {
        if( $meta['kind'] !== 'subscription' ) {
            return true;
        }

        foreach( (array) data_get( $data, 'items.data', [] ) as $item )
        {
            $price = data_get( $item, 'price.id' ) ?? data_get( $item, 'price' );

            if( is_string( $price ) && hash_equals( $meta['reference'], $price ) ) {
                return true;
            }
        }

        return false;
    }


    /**
     * Verifies that a Stripe revocation belongs to the signed payment source.
     *
     * @param array<string, mixed>|object $data
     * @param TokenData $meta
     */
    protected function verifyRemove( array|object $data, array $meta, Authenticatable $user, string $id ) : bool
    {
        $source = $this->source( $data );
        return $source !== '' && hash_equals( $id, $source );
    }


    /**
     * Returns the current period end of a Stripe subscription.
     *
     * @param array<string, mixed>|object $data
     */
    private static function period( array|object $data ) : mixed
    {
        return data_get( $data, 'current_period_end' ) ?? data_get( $data, 'items.data.0.current_period_end' );
    }


    /**
     * Returns the access source represented by a Stripe object.
     *
     * @param array<string, mixed>|object $data
     */
    private function source( array|object $data ) : string
    {
        $kind = $this->meta( $data )['kind'] ?? null;
        $invoice = $kind !== 'once' ? data_get( $data, 'invoice' ) : null;

        if( is_string( $invoice ) && $invoice !== '' ) {
            $invoice = Cashier::stripe()->invoices->retrieve( $invoice, [] );
        }

        $subscription = $kind === 'subscription' || $invoice !== null
            ? data_get( $data, 'subscription' )
                ?? data_get( $invoice, 'subscription' )
                ?? data_get( $invoice, 'parent.subscription_details.subscription' )
                ?? ( str_starts_with( (string) data_get( $data, 'id' ), 'sub_' ) ? data_get( $data, 'id' ) : null )
            : null;

        return (string) (
            $subscription
            ?? data_get( $data, 'payment_intent' )
            ?? ( str_starts_with( (string) data_get( $data, 'id' ), 'pi_' ) ? data_get( $data, 'id' ) : '' )
        );
    }
}
