<?php

namespace Whilesmart\Paywall\Providers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\Contracts\SubscriptionProviderInterface;
use Whilesmart\Paywall\FeatureLimit;
use Whilesmart\Paywall\SubscriptionInfo;

class LocalSubscriptionProvider implements SubscriptionProviderInterface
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
                    return $this->performAccessCheck($user, $feature);
                });
        }

        return $this->performAccessCheck($user, $feature);
    }

    public function recordUsage(Authenticatable $user, string $feature, int $quantity = 1, array $metadata = []): void
    {
        // Local provider does not track usage — override in a subclass if needed
    }

    public function getUsage(Authenticatable $user, string $feature): ?FeatureLimit
    {
        return null;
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
        try {
            $relationshipMethod = $this->config['user_relationship'];

            if (! method_exists($user, $relationshipMethod)) {
                Log::channel(config('paywall.logging.channel'))
                    ->warning('User model missing subscription relationship', [
                        'user_id' => $user->id,
                        'relationship' => $relationshipMethod,
                    ]);

                return null;
            }

            $subscription = $user->{$relationshipMethod};

            if (! $subscription) {
                return null;
            }

            return [
                'id' => $subscription->id,
                'status' => $subscription->status ?? 'active',
                'plan' => $subscription->plan ?? 'free',
                'expires_at' => $subscription->expires_at?->toISOString(),
                'created_at' => $subscription->created_at?->toISOString(),
                'updated_at' => $subscription->updated_at?->toISOString(),
            ];
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching user subscription from local provider', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return null;
        }
    }

    public function isAvailable(): bool
    {
        try {
            $subscriptionModel = $this->config['subscription_model'];

            if (! class_exists($subscriptionModel)) {
                return false;
            }

            $subscriptionModel::query()->limit(1)->count();

            return true;
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->warning('Local subscription provider unavailable', [
                    'error' => $e->getMessage(),
                ]);

            return false;
        }
    }

    protected function performAccessCheck(Authenticatable $user, string $feature): AccessResult
    {
        try {
            $relationshipMethod = $this->config['user_relationship'];

            if (! method_exists($user, $relationshipMethod)) {
                return $this->defaultAccessResult($feature);
            }

            $subscription = $user->{$relationshipMethod};

            if (! $subscription) {
                return AccessResult::denied('No active subscription');
            }

            if (method_exists($subscription, 'isActive') && ! $subscription->isActive()) {
                return AccessResult::denied('Subscription is not active');
            }

            if (isset($subscription->status) && ! in_array($subscription->status, ['active', 'trial'])) {
                return AccessResult::denied("Subscription status is '{$subscription->status}'");
            }

            $subscriptionInfo = SubscriptionInfo::fromArray([
                'id' => (string) $subscription->id,
                'status' => $subscription->status ?? 'active',
                'plan' => ['name' => $subscription->plan ?? 'unknown'],
            ]);

            $featureRelationship = $this->config['feature_relationship'];

            if (method_exists($subscription, $featureRelationship)) {
                $features = $subscription->{$featureRelationship};

                if ($features instanceof Collection) {
                    if ($features->contains('slug', $feature) || $features->contains('name', $feature)) {
                        return AccessResult::allowed($subscriptionInfo);
                    }

                    return AccessResult::denied("Feature '{$feature}' is not included in the current plan", $subscriptionInfo);
                }

                if (is_array($features) && in_array($feature, $features)) {
                    return AccessResult::allowed($subscriptionInfo);
                }
            }

            if (method_exists($subscription, 'hasFeature')) {
                if ($subscription->hasFeature($feature)) {
                    return AccessResult::allowed($subscriptionInfo);
                }

                return AccessResult::denied("Feature '{$feature}' is not included in the current plan", $subscriptionInfo);
            }

            return $this->defaultAccessResult($feature);
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error checking feature access in local provider', [
                    'user_id' => $user->id,
                    'feature' => $feature,
                    'error' => $e->getMessage(),
                ]);

            $fallback = config('paywall.access_control.fallback_on_error', true);

            return $fallback
                ? AccessResult::allowed()
                : AccessResult::denied('Error checking access');
        }
    }

    protected function defaultAccessResult(string $feature): AccessResult
    {
        $default = config('paywall.access_control.default_access', false);

        return $default
            ? AccessResult::allowed()
            : AccessResult::denied("No subscription found for feature '{$feature}'");
    }

    protected function fetchUserFeatures(Authenticatable $user): array
    {
        try {
            $relationshipMethod = $this->config['user_relationship'];

            if (! method_exists($user, $relationshipMethod)) {
                return [];
            }

            $subscription = $user->{$relationshipMethod};

            if (! $subscription) {
                return [];
            }

            $featureRelationship = $this->config['feature_relationship'];

            if (method_exists($subscription, $featureRelationship)) {
                $features = $subscription->{$featureRelationship};

                if ($features instanceof Collection) {
                    return $features->pluck('slug')->toArray();
                }

                if (is_array($features)) {
                    return $features;
                }
            }

            if (method_exists($subscription, 'getFeatures')) {
                return $subscription->getFeatures();
            }

            return [];
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching user features from local provider', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return [];
        }
    }

    protected function getCacheKey(mixed $userId, string $type): string
    {
        return config('paywall.cache.prefix', 'paywall:')."user:{$userId}:{$type}";
    }
}
