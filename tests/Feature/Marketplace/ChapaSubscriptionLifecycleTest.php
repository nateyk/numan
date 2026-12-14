<?php

use App\Models\AdminNotification;
use App\Models\MarketplacePaymentReceipt;
use App\Models\MarketplacePaymentTransaction;
use App\Models\MarketplacePlan;
use App\Models\MarketplaceSubscription;
use App\Models\User;
use App\Services\ChapaService;
use App\Services\ChapaSubscriptionVerifier;
use App\Services\MarketplaceFulfillmentService;
use Database\Seeders\MarketplacePlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(MarketplacePlanSeeder::class);
});

function subscriptionChapaAttempt(string $reference = 'NF-subscription-callback-test'): array
{
    [$user, $workspace] = marketplaceTestUserWithWorkspace();
    $plan = MarketplacePlan::where('slug', 'standard')->firstOrFail();

    $transaction = MarketplacePaymentTransaction::create([
        'workspace_id' => $workspace->id,
        'plan_id' => $plan->id,
        'user_id' => $user->id,
        'tx_ref' => $reference,
        'amount_etb' => 449,
        'currency' => 'ETB',
        'billing_interval' => 'monthly',
        'status' => 'initialized',
        'mode' => 'test',
        'provider' => MarketplacePaymentTransaction::PROVIDER_CHAPA,
    ]);

    return [$user, $workspace, $transaction];
}

function fakeSuccessfulChapaSubscription(string $reference, string $mode = 'test'): void
{
    Http::fake([
        'api.chapa.co/v1/transaction/verify/*' => Http::response([
            'status' => 'success',
            'data' => [
                'status' => 'paid',
                'tx_ref' => $reference,
                'reference' => 'chapa-'.$reference,
                'currency' => 'ETB',
                'amount' => '449.00',
                'mode' => $mode,
            ],
        ], 200),
    ]);
}

it('provides separate public provider and private browser return URLs', function () {
    [$user] = marketplaceTestUserWithWorkspace();

    Http::fake([
        'api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-subscription'],
        ], 200),
    ]);

    $this->actingAs($user)->postJson('/marketplace/checkout', [
        'plan' => 'standard',
        'billing_interval' => 'monthly',
    ])->assertSuccessful();

    $transaction = MarketplacePaymentTransaction::firstOrFail();

    Http::assertSent(function ($request) use ($transaction) {
        $body = $request->data();

        return $body['tx_ref'] === $transaction->tx_ref
            && $body['callback_url'] === route('chapa.server-callback', ['tx_ref' => $transaction->tx_ref])
            && $body['return_url'] === route('chapa.callback', ['tx_ref' => $transaction->tx_ref])
            && $body['callback_url'] !== $body['return_url'];
    });
});

it('fulfills once from the provider callback with no authenticated browser session', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt();
    fakeSuccessfulChapaSubscription($transaction->tx_ref);

    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();
    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();

    expect($transaction->fresh()->status)->toBe('verified')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->count())->toBe(1)
        ->and(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->count())->toBe(1)
        ->and($transaction->fresh()->receipt)->not->toBeNull();
});

it('loads billing and its deferred data after a verified Chapa browser return', function () {
    $this->withoutExceptionHandling();

    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-billing-browser-return');
    fakeSuccessfulChapaSubscription($transaction->tx_ref);

    $this->actingAs($user)->get(route('chapa.callback', ['tx_ref' => $transaction->tx_ref]))
        ->assertRedirect(route('billing.index'))
        ->assertSessionHas('success', 'Payment verified — your subscription is active.');

    $receipt = MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->sole();

    $this->actingAs($user->fresh())->get(route('billing.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Billing/index')
            ->where('workspace.plan', 'Standard')
            ->where('marketplaceAccess.status', 'active')
            ->where('marketplacePlan.slug', 'standard')
            ->where('marketplaceInvoices.0.id', $receipt->invoice_number)
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('marketplaceUsage.active_freight_posts')
                ->has('invoices')
                ->missing('usage')
                ->etc())
            ->etc());

    expect($transaction->fresh()->status)->toBe('verified')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->count())->toBe(1)
        ->and(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->count())->toBe(1);
});

it('does not activate an unpaid subscription just because a public callback arrived', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-callback-unpaid');

    Http::fake([
        'api.chapa.co/v1/transaction/verify/*' => Http::response([
            'status' => 'failed',
            'data' => ['status' => 'pending'],
        ], 200),
    ]);

    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();

    expect($transaction->fresh()->status)->toBe('initialized')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('rejects a test-live mode mismatch across the provider callback', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-callback-live-mismatch');
    fakeSuccessfulChapaSubscription($transaction->tx_ref, 'live');

    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertStatus(422);

    expect($transaction->fresh()->verified_at)->toBeNull()
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('does not verify or reactivate a canceled checkout through the provider callback', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-callback-canceled');
    $transaction->update(['status' => 'canceled']);
    Http::fake();

    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();

    Http::assertNothingSent();
    expect($transaction->fresh()->status)->toBe('canceled')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('lets only the original payer check and settle their existing checkout', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-payer-status-check');
    $otherUser = User::factory()->create();
    fakeSuccessfulChapaSubscription($transaction->tx_ref);

    $url = '/marketplace/payments/'.$transaction->tx_ref.'/verify';

    $this->postJson($url)->assertUnauthorized();
    $this->actingAs($otherUser)->postJson($url)->assertNotFound();
    $this->actingAs($user)->postJson($url)
        ->assertSuccessful()
        ->assertJsonPath('status', 'verified');

    expect(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->count())->toBe(1);
});

it('never tells a payer that a canceled subscription was activated', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-canceled-browser-return');
    $transaction->update(['status' => 'canceled']);
    Http::fake();

    $this->actingAs($user)
        ->get('/chapa/callback/'.$transaction->tx_ref)
        ->assertRedirect(route('billing.index'))
        ->assertSessionHasErrors('payment');

    Http::assertNothingSent();
    expect($transaction->fresh()->status)->toBe('canceled')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('requires a receipt before reporting a previously verified payment as complete', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-verified-without-receipt');
    $transaction->update(['status' => 'verified', 'verified_at' => now()]);
    Http::fake();

    $this->actingAs($user)
        ->postJson('/marketplace/payments/'.$transaction->tx_ref.'/verify')
        ->assertStatus(409)
        ->assertJsonPath('status', 'mismatch');

    Http::assertNothingSent();
    expect(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->exists())->toBeFalse();
});

it('keeps a subscription pending when the payer status recheck cannot reach Chapa', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-recheck-provider-outage');

    $this->app->instance(ChapaService::class, new class extends ChapaService
    {
        public function verifyTransaction(string $txRef): array
        {
            throw new ConnectionException('Connection timed out');
        }
    });

    $this->actingAs($user)
        ->postJson('/marketplace/payments/'.$transaction->tx_ref.'/verify')
        ->assertStatus(503)
        ->assertJsonPath('retryable', true);

    expect($transaction->fresh()->status)->toBe('initialized')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('returns the saved transaction reference after a checkout initialization timeout', function () {
    [$user, $workspace] = marketplaceTestUserWithWorkspace();

    $this->mock(ChapaService::class, function ($mock): void {
        $mock->shouldReceive('generateReference')->once()->andReturn('NF-checkout-recoverable');
        $mock->shouldReceive('initializePayment')->once()->andThrow(
            new ConnectionException('Gateway unavailable'),
        );
    });

    $this->actingAs($user)->postJson('/marketplace/checkout', [
        'plan' => 'standard',
        'billing_interval' => 'monthly',
    ])
        ->assertStatus(503)
        ->assertJsonPath('retryable', true)
        ->assertJsonPath('tx_ref', 'NF-checkout-recoverable');

    expect(MarketplacePaymentTransaction::where('tx_ref', 'NF-checkout-recoverable')
        ->value('status'))->toBe('pending');
});

it('restores uninterrupted freight access after a verified Chapa grace-period renewal', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-chapa-grace-renewal');
    $paidUntil = now()->addDays(5);
    $previous = MarketplaceSubscription::create([
        'workspace_id' => $workspace->id,
        'plan_id' => $transaction->plan_id,
        'user_id' => $user->id,
        'status' => 'canceled',
        'billing_interval' => 'monthly',
        'current_period_start' => now()->subDays(25),
        'current_period_ends_at' => $paidUntil,
        'ends_at' => $paidUntil,
        'provider' => 'chapa',
    ]);

    // One ordered mock sequence: a second Http::fake() would leave the first
    // callback registered and make every provider check appear pending.
    Http::fake([
        'api.chapa.co/v1/transaction/verify/*' => Http::sequence()
            ->push([
                'status' => 'success',
                'data' => ['status' => 'pending', 'tx_ref' => $transaction->tx_ref],
            ], 200)
            ->push([
                'status' => 'success',
                'data' => [
                    'status' => 'paid',
                    'tx_ref' => $transaction->tx_ref,
                    'reference' => 'chapa-'.$transaction->tx_ref,
                    'currency' => 'ETB',
                    'amount' => '449.00',
                    'mode' => 'test',
                ],
            ], 200),
    ]);

    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();
    expect($transaction->fresh()->verified_at)->toBeNull()
        ->and($previous->fresh()->status)->toBe('canceled')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->count())->toBe(1);
    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();
    $this->get('/chapa/notify/'.$transaction->tx_ref)->assertSuccessful();

    $renewed = MarketplaceSubscription::where('chapa_tx_ref', $transaction->tx_ref)->firstOrFail();

    expect($transaction->fresh()->status)->toBe('verified')
        ->and($previous->fresh()->status)->toBe('superseded')
        ->and($renewed->current_period_start->toDateTimeString())->toBe($paidUntil->toDateTimeString())
        ->and($renewed->current_period_ends_at->toDateTimeString())->toBe($paidUntil->copy()->addDays(30)->toDateTimeString())
        ->and(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->count())->toBe(1);

    $this->actingAs($user)->get('/freight')
        ->assertOk()->assertInertia(fn ($page) => $page->component('discover/index'));
});

it('allows a new checkout only after Chapa confirms a terminal failed payment', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-provider-confirmed-failure');

    $this->app->instance(ChapaService::class, new class extends ChapaService
    {
        public function verifyTransaction(string $txRef): array
        {
            return [
                'status' => 'success',
                'data' => [
                    'status' => 'failed',
                    'tx_ref' => $txRef,
                    'mode' => 'test',
                ],
            ];
        }

        public function generateReference(?string $prefix = null): string
        {
            return 'NF-retry-after-confirmed-failure';
        }

        public function initializePayment(array $data): array
        {
            return [
                'status' => 'success',
                'data' => ['checkout_url' => 'https://checkout.chapa.co/test-retry'],
            ];
        }
    });

    $this->actingAs($user)->postJson('/marketplace/payments/'.$transaction->tx_ref.'/verify')
        ->assertStatus(409)
        ->assertJsonPath('status', 'failed');

    expect($transaction->fresh()->status)->toBe('failed')
        ->and($transaction->fresh()->verified_at)->toBeNull()
        ->and(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->exists())->toBeFalse()
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();

    $this->actingAs($user)->get('/billing/plans')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('pendingChapaReference', null)->etc());

    $this->actingAs($user)->postJson('/marketplace/checkout', [
        'plan' => 'standard',
        'billing_interval' => 'monthly',
    ])
        ->assertOk()
        ->assertJsonPath('checkout_url', 'https://checkout.chapa.co/test-retry');

    expect(MarketplacePaymentTransaction::where('workspace_id', $workspace->id)->count())->toBe(2);
});

it('creates one safe alert for repeated provider-confirmed payment failures', function (string $mode, string $severity) {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-admin-payment-alert');
    $transaction->update(['mode' => $mode]);

    Http::fake([
        'api.chapa.co/v1/transaction/verify/*' => Http::response([
            'status' => 'success',
            'data' => [
                'status' => 'failed',
                'tx_ref' => $transaction->tx_ref,
                'mode' => $mode,
                'email' => 'private@example.test',
            ],
        ], 200),
    ]);

    $verifier = app(ChapaSubscriptionVerifier::class);
    expect($verifier->verify($transaction))->toBe('failed')
        ->and($verifier->verify($transaction->fresh()))->toBe('failed');

    $alert = AdminNotification::where('type', AdminNotification::TYPE_CHAPA_PAYMENT_FAILED)->sole();
    expect($alert->severity)->toBe($severity)
        ->and($alert->metadata)->toBe(['transaction_id' => $transaction->id, 'mode' => $mode])
        ->and(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->exists())->toBeFalse()
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
})->with([
    'test mode' => ['test', AdminNotification::SEVERITY_INFO],
    'live mode' => ['live', AdminNotification::SEVERITY_WARNING],
]);

it('does not release a checkout when the verify API itself fails without transaction status', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-provider-api-failure');

    $this->app->instance(ChapaService::class, new class extends ChapaService
    {
        public function verifyTransaction(string $txRef): array
        {
            return ['status' => 'failed', 'data' => null];
        }
    });

    $this->actingAs($user)->postJson('/marketplace/payments/'.$transaction->tx_ref.'/verify')
        ->assertOk()
        ->assertJsonPath('status', 'pending');

    $this->actingAs($user)->postJson('/marketplace/checkout', [
        'plan' => 'standard',
        'billing_interval' => 'weekly',
    ])
        ->assertStatus(409)
        ->assertJsonPath('tx_ref', $transaction->tx_ref);

    expect($transaction->fresh()->status)->toBe('initialized')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse()
        ->and(AdminNotification::where('type', AdminNotification::TYPE_CHAPA_PAYMENT_FAILED)->exists())->toBeFalse();
});

it('does not accept a terminal failure claimed for a different Chapa environment', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-failure-mode-mismatch');

    $this->app->instance(ChapaService::class, new class extends ChapaService
    {
        public function verifyTransaction(string $txRef): array
        {
            return [
                'status' => 'success',
                'data' => [
                    'status' => 'failed',
                    'tx_ref' => $txRef,
                    'mode' => 'live',
                ],
            ];
        }
    });

    $this->actingAs($user)->postJson('/marketplace/payments/'.$transaction->tx_ref.'/verify')
        ->assertStatus(409)
        ->assertJsonPath('status', 'mismatch');

    expect($transaction->fresh()->status)->toBe('initialized')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('never overwrites an already verified and receipted payment with a stale failure response', function () {
    [$user, $workspace, $transaction] = subscriptionChapaAttempt('NF-stale-failure-after-settlement');

    app(MarketplaceFulfillmentService::class)->fulfill($transaction, [
        'status' => 'success',
        'data' => [
            'status' => 'paid',
            'currency' => 'ETB',
            'amount' => '449.00',
            'mode' => 'test',
            'tx_ref' => $transaction->tx_ref,
        ],
    ]);

    // The original Eloquent object still has the initialized state that an
    // overlapping request could have loaded before the successful callback.
    expect($transaction->status)->toBe('initialized');

    $this->app->instance(ChapaService::class, new class extends ChapaService
    {
        public function verifyTransaction(string $txRef): array
        {
            return [
                'status' => 'success',
                'data' => [
                    'status' => 'failed',
                    'tx_ref' => $txRef,
                    'mode' => 'test',
                ],
            ];
        }
    });

    expect(app(ChapaSubscriptionVerifier::class)->verify($transaction))->toBe('verified')
        ->and($transaction->fresh()->status)->toBe('verified')
        ->and(MarketplaceSubscription::where('workspace_id', $workspace->id)->count())->toBe(1)
        ->and(MarketplacePaymentReceipt::where('transaction_id', $transaction->id)->count())->toBe(1);
});
