<?php

namespace Whilesmart\Paywall\Providers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\Contracts\SubscriptionProviderInterface;
use Whilesmart\Paywall\FeatureLimit;

class ExternalSubscriptionProvider implements SubscriptionProviderInterface
{
    protected array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function hasFeatureAccess(Authenticatable $user, string $feature): bool
    {
        return $this->checkAccess($user, $feature)->allowed;
    }

    public function checkAccess(Authenticatable $user, string $feature): AccessResult
    {
        $cacheKey = $this->getCacheKey($user->id, "access:{$feature}");

        if (config('paywall.cache.enabled', true)) {
            return Cache::store(config('paywall.cache.store'))
                ->remember($cacheKey, config('paywall.cache.ttl', 300), function () use ($user, $feature) {
                    return $this->fetchAccessValidation($user, $feature);
                });
        }

        return $this->fetchAccessValidation($user, $feature);
    }

    public function recordUsage(Authenticatable $user, string $feature, int $quantity = 1, array $metadata = []): void
    {
        $subscription = $this->getUserSubscription($user);

        if (! $subscription || ! isset($subscription['id'])) {
            Log::channel(config('paywall.logging.channel'))
                ->warning('Cannot record usage: no active subscription', [
                    'user_id' => $user->id,
                    'feature' => $feature,
                ]);

            return;
        }

        try {
            $response = $this->httpClient()
                ->post($this->baseUrl()."/api/v1/subscriptions/{$subscription['id']}/usage", [
                    'type' => 'consumption',
                    'featureSlug' => $feature,
                    'quantity' => $quantity,
                    'metadata' => array_merge($metadata, [
                        'userId' => (string) $user->id,
                    ]),
                ]);

            if (! $response->successful()) {
                Log::channel(config('paywall.logging.channel'))
                    ->warning('Failed to record usage', [
                        'user_id' => $user->id,
                        'feature' => $feature,
                        'status' => $response->status(),
                    ]);
            }

            $this->clearAccessCache($user, $feature);
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error recording usage', [
                    'user_id' => $user->id,
                    'feature' => $feature,
                    'error' => $e->getMessage(),
                ]);
        }
    }

    public function getUsage(Authenticatable $user, string $feature): ?FeatureLimit
    {
        $result = $this->checkAccess($user, $feature);

        return $result->limit;
    }

    public function getUserFeatures(Authenticatable $user): array
    {
        $cacheKey = $this->getCacheKey($user->id, 'features');

        if (config('paywall.cache.enabled', true)) {
            return Cache::store(config('paywall.cache.store'))
                ->remember($cacheKey, config('paywall.cache.ttl', 300), function () use ($user) {
                    return $this->fetchUserFeatures($user);
                });
        }

        return $this->fetchUserFeatures($user);
    }

    public function getUserSubscription(Authenticatable $user): ?array
    {
        $cacheKey = $this->getCacheKey($user->id, 'subscription');

        if (config('paywall.cache.enabled', true)) {
            return Cache::store(config('paywall.cache.store'))
                ->remember($cacheKey, config('paywall.cache.ttl', 300), function () use ($user) {
                    return $this->fetchUserSubscription($user);
                });
        }

        return $this->fetchUserSubscription($user);
    }

    public function getCheckoutUrl(Authenticatable $user, string $planSlug, string $successUrl, string $cancelUrl): ?string
    {
        try {
            $subscriberType = config('paywall.external.subscriber_type', 'user');

            $response = $this->httpClient()
                ->post($this->baseUrl().'/api/v1/checkout/sessions', [
                    'subscriberId' => (string) $user->id,
                    'subscriberType' => $subscriberType,
                    'planSlug' => $planSlug,
                    'successUrl' => $successUrl,
                    'cancelUrl' => $cancelUrl,
                ]);

            if ($response->successful()) {
                return $response->json('url');
            }

            Log::channel(config('paywall.logging.channel'))
                ->warning('Failed to create checkout session', [
                    'user_id' => $user->id,
                    'plan_slug' => $planSlug,
                    'status' => $response->status(),
                ]);

            return null;
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error creating checkout session', [
                    'user_id' => $user->id,
                    'plan_slug' => $planSlug,
                    'error' => $e->getMessage(),
                ]);

            return null;
        }
    }

    public function getPortalUrl(Authenticatable $user, string $returnUrl): ?string
    {
        try {
            $subscriberType = config('paywall.external.subscriber_type', 'user');

            $response = $this->httpClient()
                ->post($this->baseUrl().'/api/v1/checkout/portal', [
                    'subscriberId' => (string) $user->id,
                    'subscriberType' => $subscriberType,
                    'returnUrl' => $returnUrl,
                ]);

            if ($response->successful()) {
                return $response->json('url');
            }

            return null;
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error creating portal session', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return null;
        }
    }

    public function isAvailable(): bool
    {
        if (! ($this->config['enabled'] ?? true)) {
            return false;
        }

        try {
            $response = $this->httpClient()
                ->get($this->baseUrl().'/health');

            return $response->successful();
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->warning('External subscription service unavailable', [
                    'error' => $e->getMessage(),
                ]);

            return false;
        }
    }

    protected function fetchAccessValidation(Authenticatable $user, string $feature): AccessResult
    {
        try {
            $subscriberType = config('paywall.external.subscriber_type', 'user');

            $response = $this->httpClient()
                ->get($this->baseUrl().'/api/v1/subscriptions/validate', [
                    'subscriber_type' => $subscriberType,
                    'subscriber_id' => (string) $user->id,
                    'feature' => $feature,
                ]);

            if ($response->successful()) {
                return AccessResult::fromValidationResponse($response->json());
            }

            Log::channel(config('paywall.logging.channel'))
                ->warning('Failed to validate access via external service', [
                    'user_id' => $user->id,
                    'feature' => $feature,
                    'status' => $response->status(),
                ]);

            return $this->fallbackResult($feature);
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error validating access via external service', [
                    'user_id' => $user->id,
                    'feature' => $feature,
                    'error' => $e->getMessage(),
                ]);

            return $this->fallbackResult($feature);
        }
    }

    protected function fetchUserFeatures(Authenticatable $user): array
    {
        try {
            $subscriberType = config('paywall.external.subscriber_type', 'user');

            $response = $this->httpClient()
                ->get($this->baseUrl().'/api/v1/subscriptions/validate', [
                    'subscriber_type' => $subscriberType,
                    'subscriber_id' => (string) $user->id,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $limits = $data['limits'] ?? [];

                return array_map(fn ($limit) => $limit['feature'] ?? $limit['featureSlug'], $limits);
            }

            return [];
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching user features via external service', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return [];
        }
    }

    protected function fetchUserSubscription(Authenticatable $user): ?array
    {
        try {
            $subscriberType = config('paywall.external.subscriber_type', 'user');

            $response = $this->httpClient()
                ->get($this->baseUrl().'/api/v1/subscriptions', [
                    'subscriber_type' => $subscriberType,
                    'subscriber_id' => (string) $user->id,
                    'status' => 'active',
                ]);

            if ($response->successful()) {
                $subscriptions = $response->json();

                return ! empty($subscriptions) ? $subscriptions[0] : null;
            }

            return null;
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching user subscription via external service', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return null;
        }
    }

    protected function fallbackResult(string $feature): AccessResult
    {
        $fallback = config('paywall.access_control.fallback_on_error', true);

        if ($fallback) {
            return AccessResult::allowed();
        }

        return AccessResult::denied("Unable to verify access for '{$feature}'");
    }

    protected function clearAccessCache(Authenticatable $user, string $feature): void
    {
        $cacheKey = $this->getCacheKey($user->id, "access:{$feature}");
        Cache::store(config('paywall.cache.store'))->forget($cacheKey);
    }

    protected function httpClient(): PendingRequest
    {
        return Http::timeout($this->config['timeout'] ?? 30)
            ->withHeaders([
                'X-API-Key' => $this->config['api_key'] ?? '',
                'Accept' => 'application/json',
            ]);
    }

    protected function baseUrl(): string
    {
        return rtrim($this->config['base_url'] ?? 'http://localhost:3000', '/');
    }

    protected function getCacheKey(mixed $userId, string $type): string
    {
        return config('paywall.cache.prefix', 'paywall:')."user:{$userId}:{$type}";
    }
}
