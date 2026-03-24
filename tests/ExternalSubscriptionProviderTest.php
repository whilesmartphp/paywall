<?php

namespace Whilesmart\Paywall\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Whilesmart\Paywall\PaywallServiceProvider;
use Whilesmart\Paywall\Providers\ExternalSubscriptionProvider;

class ExternalSubscriptionProviderTest extends TestCase
{
    protected ExternalSubscriptionProvider $provider;

    protected function getPackageProviders($app): array
    {
        return [PaywallServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('paywall.cache.enabled', false);
        $app['config']->set('paywall.logging.log_access_attempts', false);
        $app['config']->set('paywall.external', [
            'enabled' => true,
            'base_url' => 'http://subscriptions.test',
            'api_key' => 'sk_test_key',
            'timeout' => 5,
            'subscriber_type' => 'user',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = new ExternalSubscriptionProvider(config('paywall.external'));
    }

    public function test_check_access_returns_allowed(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/subscriptions/validate*' => Http::response([
                'allowed' => true,
                'subscription' => [
                    'id' => 'sub_123',
                    'status' => 'active',
                    'plan' => [
                        'id' => 'plan_1',
                        'name' => 'Pro',
                        'slug' => 'pro-abc',
                    ],
                ],
                'limits' => [
                    [
                        'feature' => 'projects',
                        'limit' => 10,
                        'used' => 3,
                        'remaining' => 7,
                    ],
                ],
            ]),
        ]);

        $user = $this->createMockUser();
        $result = $this->provider->checkAccess($user, 'projects');

        $this->assertTrue($result->allowed);
        $this->assertSame('sub_123', $result->subscription->id);
        $this->assertSame(7, $result->limit->remaining);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/v1/subscriptions/validate')
                && $request->data()['subscriber_type'] === 'user'
                && $request->data()['feature'] === 'projects';
        });
    }

    public function test_check_access_returns_denied(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/subscriptions/validate*' => Http::response([
                'allowed' => false,
                'reason' => "Feature 'projects' is not included in the current plan",
                'subscription' => [
                    'id' => 'sub_123',
                    'status' => 'active',
                ],
                'limits' => [],
            ]),
        ]);

        $user = $this->createMockUser();
        $result = $this->provider->checkAccess($user, 'projects');

        $this->assertFalse($result->allowed);
        $this->assertStringContainsString('not included', $result->reason);
    }

    public function test_has_feature_access_delegates_to_check_access(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/subscriptions/validate*' => Http::response([
                'allowed' => true,
                'subscription' => ['id' => 'sub_1', 'status' => 'active'],
                'limits' => [],
            ]),
        ]);

        $user = $this->createMockUser();

        $this->assertTrue($this->provider->hasFeatureAccess($user, 'projects'));
    }

    public function test_record_usage_posts_to_microservice(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/subscriptions*' => Http::sequence()
                ->push([['id' => 'sub_123', 'status' => 'active']])
                ->push(['message' => 'Usage recorded successfully']),
        ]);

        $user = $this->createMockUser();
        $this->provider->recordUsage($user, 'api_calls', 5, ['endpoint' => '/api/users']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/usage')
                && $request['featureSlug'] === 'api_calls'
                && $request['quantity'] === 5;
        });
    }

    public function test_get_user_subscription_returns_first_active(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/subscriptions?*' => Http::response([
                [
                    'id' => 'sub_123',
                    'status' => 'active',
                    'planId' => 'plan_1',
                ],
            ]),
        ]);

        $user = $this->createMockUser();
        $subscription = $this->provider->getUserSubscription($user);

        $this->assertSame('sub_123', $subscription['id']);
        $this->assertSame('active', $subscription['status']);
    }

    public function test_get_user_subscription_returns_null_when_none(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/subscriptions?*' => Http::response([]),
        ]);

        $user = $this->createMockUser();
        $subscription = $this->provider->getUserSubscription($user);

        $this->assertNull($subscription);
    }

    public function test_fallback_on_service_error(): void
    {
        Http::fake([
            'subscriptions.test/*' => Http::response(null, 500),
        ]);

        $this->app['config']->set('paywall.access_control.fallback_on_error', true);

        $user = $this->createMockUser();
        $result = $this->provider->checkAccess($user, 'projects');

        $this->assertTrue($result->allowed);
    }

    public function test_fallback_denies_when_configured(): void
    {
        Http::fake([
            'subscriptions.test/*' => Http::response(null, 500),
        ]);

        $this->app['config']->set('paywall.access_control.fallback_on_error', false);

        $user = $this->createMockUser();
        $result = $this->provider->checkAccess($user, 'projects');

        $this->assertFalse($result->allowed);
    }

    public function test_is_available_checks_health(): void
    {
        Http::fake([
            'subscriptions.test/health' => Http::response(['status' => 'ok']),
        ]);

        $this->assertTrue($this->provider->isAvailable());
    }

    public function test_is_available_returns_false_on_error(): void
    {
        Http::fake([
            'subscriptions.test/health' => Http::response(null, 503),
        ]);

        $this->assertFalse($this->provider->isAvailable());
    }

    public function test_get_checkout_url(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/checkout/sessions' => Http::response([
                'url' => 'https://checkout.stripe.com/session_123',
            ]),
        ]);

        $user = $this->createMockUser();
        $url = $this->provider->getCheckoutUrl($user, 'pro', 'https://app.test/success', 'https://app.test/cancel');

        $this->assertSame('https://checkout.stripe.com/session_123', $url);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/checkout/sessions')
                && $request['planSlug'] === 'pro'
                && $request['subscriberId'] === '1';
        });
    }

    public function test_get_portal_url(): void
    {
        Http::fake([
            'subscriptions.test/api/v1/checkout/portal' => Http::response([
                'url' => 'https://billing.stripe.com/portal_123',
            ]),
        ]);

        $user = $this->createMockUser();
        $url = $this->provider->getPortalUrl($user, 'https://app.test/settings');

        $this->assertSame('https://billing.stripe.com/portal_123', $url);
    }

    protected function createMockUser(): Authenticatable
    {
        $user = $this->createStub(Authenticatable::class);
        $user->id = 1;

        return $user;
    }
}
