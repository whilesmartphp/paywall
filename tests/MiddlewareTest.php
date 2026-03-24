<?php

namespace Whilesmart\Paywall\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;
use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\Contracts\SubscriptionProviderInterface;
use Whilesmart\Paywall\FeatureLimit;
use Whilesmart\Paywall\Http\Middleware\PaywallMiddleware;
use Whilesmart\Paywall\Http\Middleware\QuotaMiddleware;
use Whilesmart\Paywall\PaywallServiceProvider;

class MiddlewareTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [PaywallServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('paywall.provider', 'custom');
        $app['config']->set('paywall.cache.enabled', false);
        $app['config']->set('paywall.logging.log_access_attempts', false);
        $app['config']->set('paywall.middleware.json_response', true);
    }

    public function test_paywall_middleware_allows_access(): void
    {
        $this->actingAsUser();
        $this->setupProvider(allowed: true);

        $middleware = new PaywallMiddleware;
        $request = Request::create('/test', 'GET');
        $request->headers->set('Accept', 'application/json');

        $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]), 'projects');

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_paywall_middleware_denies_access_with_402(): void
    {
        $this->actingAsUser();
        $this->setupProvider(allowed: false);

        $middleware = new PaywallMiddleware;
        $request = Request::create('/test', 'GET');
        $request->headers->set('Accept', 'application/json');

        $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]), 'projects');

        $this->assertSame(402, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['success']);
        $this->assertSame('projects', $data['feature']);
    }

    public function test_paywall_middleware_returns_401_for_unauthenticated(): void
    {
        $middleware = new PaywallMiddleware;
        $request = Request::create('/test', 'GET');
        $request->headers->set('Accept', 'application/json');

        $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]), 'projects');

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_quota_middleware_allows_access(): void
    {
        $this->actingAsUser();
        $this->setupProvider(allowed: true, limit: new FeatureLimit(
            feature: 'projects',
            limit: 10,
            used: 3,
            remaining: 7,
        ));

        $middleware = new QuotaMiddleware;
        $request = Request::create('/test', 'GET');
        $request->headers->set('Accept', 'application/json');

        $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]), 'projects');

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_quota_middleware_returns_402_with_quota_details(): void
    {
        $this->actingAsUser();
        $this->setupProvider(allowed: false, reason: 'Quota exceeded', limit: new FeatureLimit(
            feature: 'projects',
            limit: 10,
            used: 10,
            remaining: 0,
        ));

        $middleware = new QuotaMiddleware;
        $request = Request::create('/test', 'GET');
        $request->headers->set('Accept', 'application/json');

        $response = $middleware->handle($request, fn () => new JsonResponse(['ok' => true]), 'projects');

        $this->assertSame(402, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertSame('QuotaExceeded', $data['error']);
        $this->assertSame(0, $data['quota']['remaining']);
        $this->assertSame(10, $data['quota']['limit']);
    }

    protected function actingAsUser(): void
    {
        $user = new class implements Authenticatable
        {
            public int $id = 1;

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

        $this->app['auth']->guard()->setUser($user);
    }

    protected function setupProvider(bool $allowed, ?string $reason = null, ?FeatureLimit $limit = null): void
    {
        $result = $allowed
            ? AccessResult::allowed(limit: $limit)
            : AccessResult::denied($reason ?? 'Access denied', limit: $limit);

        $provider = $this->createStub(SubscriptionProviderInterface::class);
        $provider->method('checkAccess')->willReturn($result);
        $provider->method('hasFeatureAccess')->willReturn($allowed);
        $provider->method('isAvailable')->willReturn(true);

        app('paywall')->extend('custom', $provider);
    }
}
