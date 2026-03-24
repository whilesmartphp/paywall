<?php

namespace Whilesmart\Paywall\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Orchestra\Testbench\TestCase;
use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\Contracts\SubscriptionProviderInterface;
use Whilesmart\Paywall\FeatureLimit;
use Whilesmart\Paywall\PaywallManager;
use Whilesmart\Paywall\PaywallServiceProvider;
use Whilesmart\Paywall\SubscriptionInfo;

class PaywallManagerTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [PaywallServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('paywall.provider', 'custom');
        $app['config']->set('paywall.access_control.default_access', false);
        $app['config']->set('paywall.access_control.fallback_on_error', false);
        $app['config']->set('paywall.access_control.bypass_for_roles', ['admin']);
        $app['config']->set('paywall.logging.log_access_attempts', false);
        $app['config']->set('paywall.cache.enabled', false);
        $app['config']->set('paywall.features', [
            'projects' => [
                'name' => 'Projects',
                'default_access' => false,
                'bypass_roles' => ['admin'],
            ],
        ]);
    }

    public function test_has_access_returns_true_when_provider_allows(): void
    {
        $user = $this->createMockUser();
        $provider = $this->createMockProvider(allowed: true);

        $manager = app('paywall');
        $manager->extend('custom', $provider);

        $this->assertTrue($manager->hasAccess($user, 'projects'));
    }

    public function test_has_access_returns_false_when_provider_denies(): void
    {
        $user = $this->createMockUser();
        $provider = $this->createMockProvider(allowed: false, reason: 'Not subscribed');

        $manager = app('paywall');
        $manager->extend('custom', $provider);

        $this->assertFalse($manager->hasAccess($user, 'projects'));
    }

    public function test_check_access_returns_access_result(): void
    {
        $user = $this->createMockUser();
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 8, remaining: 2);
        $provider = $this->createMockProvider(allowed: true, limit: $limit);

        $manager = app('paywall');
        $manager->extend('custom', $provider);

        $result = $manager->checkAccess($user, 'projects');

        $this->assertTrue($result->allowed);
        $this->assertSame(2, $result->limit->remaining);
    }

    public function test_role_bypass_grants_access(): void
    {
        $user = $this->createMockUser(hasRole: true);
        $provider = $this->createMockProvider(allowed: false);

        $manager = new PaywallManager;
        $manager->extend('custom', $provider);

        app('config')->set('paywall.provider', 'custom');

        $freshManager = new PaywallManager;

        $this->assertTrue($freshManager->hasAccess($user, 'projects'));
    }

    public function test_returns_default_access_when_no_provider(): void
    {
        $user = $this->createMockUser();

        app('config')->set('paywall.provider', 'nonexistent');

        $manager = new PaywallManager;

        $result = $manager->checkAccess($user, 'projects');

        $this->assertFalse($result->allowed);
    }

    public function test_is_feature_defined(): void
    {
        $manager = new PaywallManager;

        $this->assertTrue($manager->isFeatureDefined('projects'));
        $this->assertFalse($manager->isFeatureDefined('nonexistent'));
    }

    public function test_get_defined_features(): void
    {
        $manager = new PaywallManager;

        $features = $manager->getDefinedFeatures();

        $this->assertArrayHasKey('projects', $features);
        $this->assertSame('Projects', $features['projects']['name']);
    }

    public function test_extend_with_closure(): void
    {
        $provider = $this->createMockProvider(allowed: true);

        $manager = new PaywallManager;
        $manager->extend('test', fn () => $provider);

        $this->assertInstanceOf(PaywallManager::class, $manager);
    }

    public function test_grace_period_applied_for_recently_expired(): void
    {
        $user = $this->createMockUser();

        $yesterday = (new \DateTimeImmutable)->modify('-1 day')->format('c');
        $result = AccessResult::denied('Expired', subscription: new SubscriptionInfo(
            id: 'sub_1',
            status: 'expired',
            currentPeriodEnd: $yesterday,
        ));

        $provider = $this->createStub(SubscriptionProviderInterface::class);
        $provider->method('checkAccess')->willReturn($result);

        app('config')->set('paywall.access_control.grace_period_days', 7);

        $manager = app('paywall');
        $manager->extend('custom', $provider);

        $accessResult = $manager->checkAccess($user, 'projects');

        $this->assertTrue($accessResult->allowed);
        $this->assertTrue($accessResult->inGracePeriod);
    }

    protected function createMockUser(bool $hasRole = false): Authenticatable
    {
        $user = $this->createStub(Authenticatable::class);
        $user->id = 1;

        if ($hasRole) {
            $user = new class implements Authenticatable
            {
                public int $id = 1;

                public function hasRole(string $role): bool
                {
                    return $role === 'admin';
                }

                public function getAuthIdentifierName(): string
                {
                    return 'id';
                }

                public function getAuthIdentifier(): mixed
                {
                    return $this->id;
                }

                public function getAuthPassword(): string
                {
                    return '';
                }

                public function getAuthPasswordName(): string
                {
                    return 'password';
                }

                public function getRememberToken(): ?string
                {
                    return null;
                }

                public function setRememberToken($value): void {}

                public function getRememberTokenName(): string
                {
                    return '';
                }
            };
        }

        return $user;
    }

    protected function createMockProvider(bool $allowed, ?string $reason = null, ?FeatureLimit $limit = null): SubscriptionProviderInterface
    {
        $result = $allowed
            ? AccessResult::allowed(limit: $limit)
            : AccessResult::denied($reason ?? 'Access denied', limit: $limit);

        $provider = $this->createStub(SubscriptionProviderInterface::class);
        $provider->method('checkAccess')->willReturn($result);
        $provider->method('hasFeatureAccess')->willReturn($allowed);
        $provider->method('isAvailable')->willReturn(true);
        $provider->method('getUserFeatures')->willReturn([]);
        $provider->method('getUserSubscription')->willReturn(null);

        return $provider;
    }
}
