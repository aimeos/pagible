<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Tests;

use Aimeos\Cms\CashierAccess;
use Aimeos\Cms\CashierProvider;
use Aimeos\Cms\CashierStripe;
use Aimeos\Cms\CashierToken;
use Aimeos\Cms\Tenancy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Checkout;
use Laravel\Cashier\Events\WebhookReceived;
use Laravel\Cashier\SubscriptionBuilder;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Symfony\Component\HttpKernel\Exception\HttpException;


class CashierStripeTest extends CashierTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    private \App\Models\User $stored;


    protected function setUp(): void
    {
        parent::setUp();

        config()->set( 'cashier.webhook.secret', 'whsec_test' );
        Schema::table( 'users', function( Blueprint $table ) {
            $table->string( 'stripe_id' )->nullable();
        } );
        $this->stored = \App\Models\User::forceCreate( [
            'name' => 'Test',
            'email' => 'test@example.com',
            'password' => 'password',
            'stripe_id' => 'cus_1',
        ] );
    }


    protected function tearDown(): void
    {
        Cashier::$calculatesTaxes = false;
        config()->set( 'cms.cashier.tax', false );
        config()->set( 'cms.cashier.invoices', null );
        config()->set( 'cms.cashier.terms', '' );

        parent::tearDown();
    }


    #[DataProvider( 'checkoutCustomers' )]
    public function testCheckoutUsesStripeCustomer( ?string $stripeId, int $created ): void
    {
        $user = $this->checkoutUser();
        $user->setAttribute( 'stripe_id', $stripeId );
        $user->shouldReceive( 'createAsStripeCustomer' )->times( $created )->andReturn( (object) ['id' => 'cus_1'] );

        $this->checkoutWith( fn( $data ) => $data['customer'] === 'cus_1'
            && $data['line_items'] === [['price' => 'price_test', 'quantity' => 1]]
            && $data['allow_promotion_codes'] === false
            && !isset( $data['customer_update'] )
            && !isset( $data['invoice_creation'] )
            && !isset( $data['consent_collection'] )
            && $data['locale'] === 'auto', user: $user );
    }


    public static function checkoutCustomers(): iterable
    {
        yield 'existing customer' => ['cus_1', 0];
        yield 'new customer' => [null, 1];
    }


    protected function defineTax( $app ): void
    {
        $app['config']->set( 'cms.cashier.tax', true );
    }


    #[DefineEnvironment( 'defineTax' )]
    public function testServiceProviderCalculatesTaxes(): void
    {
        $this->assertTrue( Cashier::$calculatesTaxes );
    }


    public function testCheckoutCalculatesTaxes(): void
    {
        Cashier::calculateTaxes();

        $this->checkoutWith( fn( $data ) => $data['customer'] === 'cus_1'
            && $data['automatic_tax'] === ['enabled' => true]
            && $data['billing_address_collection'] === 'required'
            && $data['customer_update'] === ['address' => 'auto', 'name' => 'auto']
            && $data['tax_id_collection'] === ['enabled' => true]
            && $data['invoice_creation']['enabled'] === true );
    }


    public function testCheckoutRequiresTerms(): void
    {
        config()->set( 'cms.cashier.terms', ' I agree to the [terms](https://example.com/terms) ' );

        $this->checkoutWith( fn( $data ) => $data['consent_collection'] === ['terms_of_service' => 'required']
            && $data['custom_text'] === ['terms_of_service_acceptance' => ['message' => 'I agree to the [terms](https://example.com/terms)']] );
    }


    public function testCheckoutTranslatesTerms(): void
    {
        // key used by this test only because the translator lines aren't reset
        config()->set( 'cms.cashier.terms', 'cashier.terms_translated' );
        app( 'translator' )->addLines( ['cashier.terms_translated' => 'Ich stimme den AGB zu'], 'de' );

        // Laravel style codes are accepted and regional languages use the base language of the checkout
        $this->checkoutWith( fn( $data ) => $data['locale'] === 'de'
            && $data['custom_text'] === ['terms_of_service_acceptance' => ['message' => 'Ich stimme den AGB zu']], ['locale' => 'de_CH'] );
    }


    public function testCheckoutTranslatesTermsInBaseLanguage(): void
    {
        // key used by this test only because the translator lines aren't reset
        config()->set( 'cms.cashier.terms', 'cashier.terms_base' );
        app( 'translator' )->addLines( ['cashier.terms_base' => 'J\'accepte les conditions'], 'fr' );

        // Stripe supports "fr-CA" but the application only has a French translation
        $this->checkoutWith( fn( $data ) => $data['locale'] === 'fr-CA'
            && $data['custom_text'] === ['terms_of_service_acceptance' => ['message' => 'J\'accepte les conditions']], ['locale' => 'fr-CA'] );
    }


    public function testCheckoutTranslatesTermsInBuyerLanguage(): void
    {
        // key used by this test only because the translator lines aren't reset
        config()->set( 'cms.cashier.terms', 'cashier.terms_buyer' );
        app( 'translator' )->addLines( ['cashier.terms_buyer' => 'Jeg godtar vilkårene'], 'no' );

        // Stripe calls Norwegian "nb" but the application translation uses "no"
        $this->checkoutWith( fn( $data ) => $data['locale'] === 'nb'
            && $data['custom_text'] === ['terms_of_service_acceptance' => ['message' => 'Jeg godtar vilkårene']], ['locale' => 'no'] );
    }


    #[DataProvider( 'checkoutInvoices' )]
    public function testCheckoutInvoices( bool|string|null $invoices, bool $taxes, bool $created ): void
    {
        config()->set( 'cms.cashier.invoices', $invoices );
        Cashier::$calculatesTaxes = $taxes;

        $method = new \ReflectionMethod( CashierStripe::class, 'invoice' );
        $this->assertSame( $created ? ['invoice_creation' => ['enabled' => true]] : [], $method->invoke( app( CashierStripe::class ) ) );
    }


    public static function checkoutInvoices(): iterable
    {
        yield 'unset without taxes' => [null, false, false];
        yield 'unset with taxes' => [null, true, true];
        yield 'disabled with taxes' => [false, true, false];
        yield 'enabled without taxes' => [true, false, true];
        yield 'empty with taxes' => ['', true, true];
        yield 'off as text with taxes' => ['off', true, false];
        yield 'unrecognized with taxes' => ['enabled', true, true];
    }


    #[DataProvider( 'checkoutLocales' )]
    public function testCheckoutLocale( string $lang, ?string $locale ): void
    {
        $method = new \ReflectionMethod( CashierStripe::class, 'locale' );
        $this->assertSame( $locale, $method->invoke( app( CashierStripe::class ), $lang ) );
    }


    public static function checkoutLocales(): iterable
    {
        yield 'language' => ['de', 'de'];
        yield 'region' => ['pt-BR', 'pt-BR'];
        yield 'region lower case' => ['zh-tw', 'zh-TW'];
        yield 'base language' => ['de-CH', 'de'];
        yield 'norwegian' => ['no', 'nb'];
        yield 'unsupported' => ['af', null];
        yield 'unknown' => ['', null];
    }


    public function testCheckoutRequiresWebhookSecret(): void
    {
        config()->set( 'cashier.webhook.secret', '' );

        try {
            app( CashierStripe::class )->checkout( $this->stored, [
                'access' => 'frontend.course',
                'kind' => 'once',
                'reference' => 'price_test',
                'url' => '/account',
            ] );
            $this->fail( 'Checkout must be disabled without webhook verification.' );
        } catch( HttpException $e ) {
            $this->assertSame( 503, $e->getStatusCode() );
        }
    }


    public function testSubscriptionCheckoutPassesOptions(): void
    {
        Cashier::calculateTaxes();
        config()->set( 'cms.cashier.terms', 'I agree to the terms' );

        $checkout = new Checkout( null, Session::constructFrom( [
            'id' => 'cs_1',
            'url' => 'https://checkout.stripe.test/session',
        ] ) );
        $builder = \Mockery::mock( SubscriptionBuilder::class );
        $builder->shouldReceive( 'checkout' )
            ->once()
            ->withArgs( fn( $options ) => ( $options['allow_promotion_codes'] ?? null ) === true
                && ( $options['customer_update'] ?? null ) === ['address' => 'auto']
                && !isset( $options['invoice_creation'] )
                && ( $options['consent_collection'] ?? null ) === ['terms_of_service' => 'required'] )
            ->andReturn( $checkout );
        $user = $this->checkoutUser();
        $user->shouldReceive( 'newSubscription' )
            ->once()
            ->with(
                CashierAccess::subscription( 'test', 'frontend.pro' ),
                'price_test',
            )
            ->andReturn( $builder );

        $result = app( CashierStripe::class )->checkout( $user, [
            'access' => 'frontend.pro',
            'kind' => 'subscription',
            'promotions' => true,
            'reference' => 'price_test',
            'url' => '/account',
        ] );

        $this->assertSame( $checkout, $result );
    }


    public function testWebhookEndpointRequiresSecret(): void
    {
        config()->set( 'cashier.webhook.secret', '' );

        $this->postJson( route( 'cashier.webhook' ), [
            'type' => 'customer.subscription.created',
        ] )->assertStatus( 503 );
    }


    public function testWebhookRunsInCustomerTenant(): void
    {
        $tenants = [];
        Event::listen( WebhookReceived::class, function() use ( &$tenants ) {
            $tenants[] = Tenancy::value();
        } );
        $token = $this->token( 'once', 'frontend.course' );
        Tenancy::set( '' );

        $this->webhook( [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_1',
                'mode' => 'payment',
                'customer' => 'cus_1',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $token],
            ]],
        ] )->assertOk();

        $this->assertSame( ['test'], $tenants );
        $this->assertSame( '', Tenancy::value() );
        $this->assertSame( 'frontend.course', $this->storedAccess()['test|stripe|pi_1']['role'] ?? null );
    }


    public function testWebhookVerifiesSignatureBeforeDisputeLookup(): void
    {
        $this->webhook( [
            'type' => 'charge.dispute.created',
            'data' => ['object' => ['charge' => 'ch_1']],
        ], 't=' . time() . ',v1=invalid' )->assertForbidden();
    }


    public function testPayerOfCustomerWebhooks(): void
    {
        $driver = new class(
            app( CashierAccess::class ),
            app( CashierToken::class ),
        ) extends CashierStripe {
            public array $requested = [];


            protected function charge( mixed $charge ) : array|object
            {
                $this->requested[] = $charge;
                return ['id' => 'ch_1', 'customer' => 'cus_1'];
            }
        };

        $this->assertTrue( $this->stored->is( $driver->payer( $this->signed( [
            'type' => 'invoice.paid',
            'data' => ['object' => ['customer' => 'cus_1']],
        ] ) ) ) );
        $this->assertTrue( $this->stored->is( $driver->payer( $this->signed( [
            'type' => 'customer.updated',
            'data' => ['object' => ['object' => 'customer', 'id' => 'cus_1']],
        ] ) ) ) );
        $this->assertSame( [], $driver->requested );

        $this->assertTrue( $this->stored->is( $driver->payer( $this->signed( [
            'type' => 'charge.dispute.created',
            'data' => ['object' => ['charge' => 'ch_1']],
        ] ) ) ) );
        $this->assertSame( ['ch_1'], $driver->requested );

        $this->assertNull( $driver->payer( $this->signed( [
            'type' => 'invoice.paid',
            'data' => ['object' => ['customer' => 'cus_unknown']],
        ] ) ) );
    }


    public function testDelayedOneTimePaymentHasNoEndDate(): void
    {
        $token = $this->token( 'once', 'frontend.course' );
        config()->set( 'cashier.webhook.secret', 'whsec_test' );

        event( new WebhookReceived( [
            'type' => 'checkout.session.async_payment_succeeded',
            'data' => ['object' => [
                'id' => 'cs_1',
                'mode' => 'payment',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $token],
            ]],
        ] ) );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|pi_1']['end'] );
    }


    public function testFailureKeepsPaidThroughAccessAndDeletionRemovesIt(): void
    {
        $token = $this->token( 'subscription', 'frontend.pro' );
        $webhooks = app( CashierStripe::class );

        $webhooks->webhook( [
            'type' => 'invoice.paid',
            'data' => ['object' => [
                'subscription' => [
                    'id' => 'sub_1',
                    'status' => 'active',
                    'current_period_end' => now()->addMonth()->timestamp,
                    'items' => ['data' => [['price' => ['id' => 'price_test']]]],
                    'metadata' => ['cms' => $token],
                ],
            ]],
        ] );
        $webhooks->webhook( [
            'type' => 'invoice.payment_failed',
            'data' => ['object' => ['metadata' => ['cms' => $token]]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertSame( 'frontend.pro', $stored['test|stripe|sub_1']['role'] );

        $webhooks->webhook( [
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => [
                'id' => 'sub_1',
                'metadata' => ['cms' => $token],
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|sub_1']['role'] );
    }


    public function testServiceProviderBindsDriver(): void
    {
        $this->assertInstanceOf( CashierStripe::class, app( CashierProvider::class ) );
    }


    public function testOneTimePaymentHasNoEndDate(): void
    {
        $token = $this->token( 'once', 'frontend.course' );

        app( CashierStripe::class )->webhook( [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_1',
                'mode' => 'payment',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $token],
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertSame( [
            'test|stripe|pi_1' => [
                'role' => 'frontend.course',
                'end' => null,
                'at' => $stored['test|stripe|pi_1']['at'],
                'qty' => 1,
            ],
        ], $stored );
    }


    #[DataProvider( 'checkoutStatuses' )]
    public function testCheckoutGrantsByPaymentStatus( string $status, ?string $role ): void
    {
        app( CashierStripe::class )->webhook( [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_1',
                'mode' => 'payment',
                'payment_status' => $status,
                'payment_intent' => null,
                'metadata' => ['cms' => $this->token( 'once', 'frontend.course' )],
            ]],
        ] );

        $this->assertSame( $role, $this->storedAccess()['test|stripe|cs_1']['role'] ?? null );
    }


    public static function checkoutStatuses(): iterable
    {
        yield 'free by promotion code' => ['no_payment_required', 'frontend.course'];
        yield 'unpaid' => ['unpaid', null];
    }


    public function testOnlyPaidInvoiceRestoresRevokedSubscription(): void
    {
        $token = $this->token( 'subscription', 'frontend.pro' );
        $webhooks = app( CashierStripe::class );
        $subscription = [
            'id' => 'sub_1',
            'status' => 'active',
            'current_period_end' => now()->addMonth()->timestamp,
            'items' => ['data' => [['price' => ['id' => 'price_test']]]],
            'metadata' => ['cms' => $token],
        ];

        $webhooks->webhook( [
            'created' => 100,
            'type' => 'invoice.paid',
            'data' => ['object' => ['subscription' => $subscription]],
        ] );
        $webhooks->webhook( [
            'created' => 200,
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'subscription' => 'sub_1',
                'amount' => 1000,
                'amount_refunded' => 1000,
                'metadata' => ['cms' => $token],
            ]],
        ] );
        $webhooks->webhook( [
            'created' => 300,
            'type' => 'customer.subscription.updated',
            'data' => ['object' => $subscription],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|sub_1']['role'] );
        $this->assertSame( 200000, $stored['test|stripe|sub_1']['at'] );

        $webhooks->webhook( [
            'created' => 400,
            'type' => 'invoice.paid',
            'data' => ['object' => ['subscription' => $subscription]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertSame( 'frontend.pro', $stored['test|stripe|sub_1']['role'] );
        $this->assertSame( 400000, $stored['test|stripe|sub_1']['at'] );
    }


    public function testPaidInvoiceOfOneTimePaymentGrantsNothing(): void
    {
        app( CashierStripe::class )->webhook( [
            'type' => 'invoice.paid',
            'data' => ['object' => [
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $this->token( 'once', 'frontend.course' )],
            ]],
        ] );

        $this->assertEmpty( $this->storedAccess() );
    }


    public function testRefundFallsBackToVerifiedCustomerOwnership(): void
    {
        app( CashierAccess::class )->grant(
            $this->stored,
            'test',
            'frontend.course',
            'stripe',
            'pi_1',
            null,
        );

        app( CashierStripe::class )->webhook( [
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'amount' => 1000,
                'amount_refunded' => 1000,
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|pi_1']['role'] );
    }


    public function testRefundOfInvoicedOneTimePaymentRevokesAccess(): void
    {
        $token = $this->token( 'once', 'frontend.course' );
        $webhooks = app( CashierStripe::class );

        $webhooks->webhook( [
            'created' => 100,
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'mode' => 'payment',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $token],
            ]],
        ] );
        $webhooks->webhook( [
            'created' => 200,
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'invoice' => ['id' => 'in_1'],
                'payment_intent' => 'pi_1',
                'amount' => 1000,
                'amount_refunded' => 1000,
                'metadata' => ['cms' => $token],
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|pi_1']['role'] );
    }


    public function testDisputeResolvesChargeBeforeRevokingSubscription(): void
    {
        app( CashierAccess::class )->grant(
            $this->stored,
            'test',
            'frontend.pro',
            'stripe',
            'sub_1',
            now()->addMonth(),
        );

        $driver = new class(
            app( CashierAccess::class ),
            app( CashierToken::class ),
        ) extends CashierStripe {
            public mixed $requested = null;


            protected function charge( mixed $charge ) : array|object
            {
                $this->requested = $charge;

                return [
                    'customer' => 'cus_1',
                    'invoice' => ['subscription' => 'sub_1'],
                ];
            }
        };
        $driver->webhook( [
            'created' => now()->addSecond()->timestamp,
            'type' => 'charge.dispute.created',
            'data' => ['object' => ['charge' => 'ch_1']],
        ] );

        $stored = $this->storedAccess();
        $this->assertSame( 'ch_1', $driver->requested );
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|sub_1']['role'] );
    }


    public function testDifferentSubscriptionPriceDoesNotRenewAccess(): void
    {
        $token = $this->token( 'subscription', 'frontend.pro' );
        $webhooks = app( CashierStripe::class );
        $first = now()->addMonth()->startOfSecond();

        $webhooks->webhook( [
            'created' => 100,
            'type' => 'invoice.paid',
            'data' => ['object' => [
                'subscription' => [
                    'id' => 'sub_1',
                    'status' => 'active',
                    'current_period_end' => $first->timestamp,
                    'items' => ['data' => [['price' => ['id' => 'price_test']]]],
                    'metadata' => ['cms' => $token],
                ],
            ]],
        ] );
        $webhooks->webhook( [
            'created' => 200,
            'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_1',
                'status' => 'active',
                'current_period_end' => now()->addMonths( 2 )->timestamp,
                'items' => ['data' => [['price' => ['id' => 'price_basic']]]],
                'metadata' => ['cms' => $token],
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertSame(
            $first->timestamp * 1000,
            $stored['test|stripe|sub_1']['end'],
        );
        $this->assertSame( 100000, $stored['test|stripe|sub_1']['at'] );
    }


    public function testTamperedMetadataIsIgnored(): void
    {
        app( CashierStripe::class )->webhook( [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'mode' => 'payment',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $this->token( 'once', 'frontend.course' ) . 'x'],
            ]],
        ] );

        $this->assertNull( $this->storedAccess() );
    }


    public function testRequiredWebhookEventsAreConfigured(): void
    {
        $events = (array) config( 'cashier.webhook.events' );

        $this->assertContains( 'checkout.session.completed', $events );
        $this->assertContains( 'checkout.session.async_payment_succeeded', $events );
        $this->assertContains( 'customer.subscription.created', $events );
        $this->assertContains( 'customer.subscription.updated', $events );
        $this->assertContains( 'customer.subscription.deleted', $events );
        $this->assertContains( 'invoice.paid', $events );
        $this->assertContains( 'charge.refunded', $events );
        $this->assertContains( 'charge.dispute.created', $events );
    }


    public function testRevocationRejectsDelayedPaymentEvent(): void
    {
        $token = $this->token( 'once', 'frontend.course' );
        $webhooks = app( CashierStripe::class );

        $webhooks->webhook( [
            'id' => 'evt_refund',
            'created' => 200,
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'payment_intent' => 'pi_1',
                'amount' => 1000,
                'amount_refunded' => 1000,
                'metadata' => ['cms' => $token],
            ]],
        ] );
        $webhooks->webhook( [
            'id' => 'evt_payment',
            'created' => 100,
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_1',
                'mode' => 'payment',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'metadata' => ['cms' => $token],
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|pi_1']['role'] );
        $this->assertSame( 200000, $stored['test|stripe|pi_1']['at'] );
    }


    public function testRevocationLoadsMissingSourceMetadataBeforeDelayedGrant(): void
    {
        $token = $this->token( 'once', 'frontend.course' );
        $driver = new class(
            app( CashierAccess::class ),
            app( CashierToken::class ),
            $token,
        ) extends CashierStripe {
            public int $proofs = 0;


            public function __construct( CashierAccess $access, CashierToken $tokens,
                private string $token
            ) {
                parent::__construct( $access, $tokens );
            }


            protected function proof( array|object $data, string $id ) : array|object
            {
                $this->proofs++;
                return ['id' => $id, 'metadata' => ['cms' => $this->token]];
            }
        };

        $driver->webhook( [
            'created' => 200,
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'payment_intent' => 'pi_proof',
                'amount' => 1000,
                'amount_refunded' => 1000,
            ]],
        ] );
        $driver->webhook( [
            'created' => 100,
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'mode' => 'payment',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_proof',
                'metadata' => ['cms' => $token],
            ]],
        ] );

        $stored = $this->storedAccess();
        $this->assertSame( 1, $driver->proofs );
        $this->assertIsArray( $stored );
        $this->assertNull( $stored['test|stripe|pi_proof']['role'] );
        $this->assertSame( 200000, $stored['test|stripe|pi_proof']['at'] );
    }


    private function checkoutUser(): \App\Models\User
    {
        $user = \Mockery::mock( \App\Models\User::class )->makePartial();
        $user->setRawAttributes( $this->stored->getAttributes(), true );
        $user->setTable( $this->stored->getTable() );
        $user->exists = true;

        return $user;
    }


    private function checkoutWith( \Closure $args, array $product = [], ?\App\Models\User $user = null ): void
    {
        $sessions = \Mockery::mock();
        $sessions->shouldReceive( 'create' )->once()->withArgs( $args )
            ->andReturn( Session::constructFrom( ['id' => 'cs_1', 'url' => 'https://checkout.stripe.test/session'] ) );
        $this->app->bind( StripeClient::class, fn() => (object) ['checkout' => (object) ['sessions' => $sessions]] );

        $result = app( CashierStripe::class )->checkout( $user ?? $this->checkoutUser(), $product + [
            'access' => 'frontend.course',
            'kind' => 'once',
            'reference' => 'price_test',
            'url' => '/account',
        ] );

        $this->assertSame( 'cs_1', $result->id );
    }


    private function signature( string $body ): string
    {
        $time = time();
        return 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $body, 'whsec_test' );
    }


    private function signed( array $payload ): Request
    {
        $body = (string) json_encode( $payload );

        return Request::create( '/stripe/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->signature( $body ),
        ], $body );
    }


    private function storedAccess(): ?array
    {
        $access = $this->stored->refresh()->getAttribute( 'access' );
        return is_array( $access ) ? $access : null;
    }


    private function token( string $kind, string $access ): string
    {
        return app( CashierToken::class )->create( $this->stored, 'stripe', [
            'access' => $access,
            'kind' => $kind,
            'reference' => 'price_test',
        ] );
    }


    private function webhook( array $payload, ?string $signature = null ): TestResponse
    {
        $body = (string) json_encode( $payload );

        return $this->call( 'POST', route( 'cashier.webhook' ), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature ?? $this->signature( $body ),
        ], $body );
    }
}
