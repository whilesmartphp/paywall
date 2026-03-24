<?php

namespace Whilesmart\Paywall;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Whilesmart\Paywall\Contracts\SubscriptionProviderInterface;
use Whilesmart\Paywall\Providers\ExternalSubscriptionProvider;
use Whilesmart\Paywall\Providers\LocalSubscriptionProvider;

class PaywallManager
{
    protected array $providers = [];

    protected ?SubscriptionProviderInterface $activeProvider = null;

    public function __construct()
    {
        $this->registerDefaultProviders();
        $this->setActiveProvider();
    }

    public function hasAccess(Authenticatable $user, string $feature): bool
    {
        return $this->checkAccess($user, $feature)->allowed;
    }

    public function checkAccess(Authenticatable $user, string $feature): AccessResult
    {
        if ($this->checkRoleBypass($user, $feature)) {
            return AccessResult::allowed();
        }

        if (! $this->activeProvider) {
            $default = config('paywall.access_control.default_access', false);

            return $default
                ? AccessResult::allowed()
                : AccessResult::denied('No subscription provider configured');
        }

        try {
            $result = $this->activeProvider->checkAccess($user, $feature);

            if (! $result->allowed) {
                $result = $this->applyGracePeriod($result);
            }

            if (config('paywall.logging.log_access_attempts', true)) {
                Log::channel(config('paywall.logging.channel'))
                    ->info('Feature access check', [
                        'user_id' => $user->id,
                        'feature' => $feature,
                        'allowed' => $result->allowed,
                        'reason' => $result->reason,
                        'provider' => get_class($this->activeProvider),
                    ]);
            }

            return $result;
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error checking feature access', [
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

    public function recordUsage(Authenticatable $user, string $feature, int $quantity = 1, array $metadata = []): void
    {
        if (! $this->activeProvider) {
            return;
        }

        try {
            $this->activeProvider->recordUsage($user, $feature, $quantity, $metadata);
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
        if (! $this->activeProvider) {
            return null;
        }

        try {
            return $this->activeProvider->getUsage($user, $feature);
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching usage', [
                    'user_id' => $user->id,
                    'feature' => $feature,
                    'error' => $e->getMessage(),
                ]);

            return null;
        }
    }

    public function getUserFeatures(Authenticatable $user): array
    {
        if (! $this->activeProvider) {
            return [];
        }

        try {
            return $this->activeProvider->getUserFeatures($user);
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching user features', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return [];
        }
    }

    public function getUserSubscription(Authenticatable $user): ?array
    {
        if (! $this->activeProvider) {
            return null;
        }

        try {
            return $this->activeProvider->getUserSubscription($user);
        } catch (\Exception $e) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Error fetching user subscription', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

            return null;
        }
    }

    public function getCheckoutUrl(Authenticatable $user, string $planSlug, string $successUrl, string $cancelUrl): ?string
    {
        $provider = $this->activeProvider;

        if ($provider instanceof ExternalSubscriptionProvider) {
            return $provider->getCheckoutUrl($user, $planSlug, $successUrl, $cancelUrl);
        }

        Log::channel(config('paywall.logging.channel'))
            ->warning('getCheckoutUrl is only supported by the external provider');

        return null;
    }

    public function getPortalUrl(Authenticatable $user, string $returnUrl): ?string
    {
        $provider = $this->activeProvider;

        if ($provider instanceof ExternalSubscriptionProvider) {
            return $provider->getPortalUrl($user, $returnUrl);
        }

        Log::channel(config('paywall.logging.channel'))
            ->warning('getPortalUrl is only supported by the external provider');

        return null;
    }

    public function extend(string $name, \Closure|SubscriptionProviderInterface $provider): void
    {
        if ($provider instanceof \Closure) {
            $this->providers[$name] = $provider;
        } else {
            $this->providers[$name] = fn () => $provider;
        }

        if ($name === config('paywall.provider')) {
            $this->activeProvider = $this->providers[$name]();
        }
    }

    public function getActiveProvider(): ?SubscriptionProviderInterface
    {
        return $this->activeProvider;
    }

    public function isFeatureDefined(string $feature): bool
    {
        return array_key_exists($feature, config('paywall.features', []));
    }

    public function getFeatureConfig(string $feature): ?array
    {
        return config("paywall.features.{$feature}");
    }

    public function getDefinedFeatures(): array
    {
        return config('paywall.features', []);
    }

    protected function registerDefaultProviders(): void
    {
        $this->providers['external'] = fn () => new ExternalSubscriptionProvider(
            config('paywall.external', [])
        );

        $this->providers['local'] = fn () => new LocalSubscriptionProvider(
            config('paywall.local', [])
        );
    }

    protected function setActiveProvider(): void
    {
        $providerName = config('paywall.provider', 'external');

        if (! isset($this->providers[$providerName])) {
            Log::channel(config('paywall.logging.channel'))
                ->error('Paywall provider not found', ['provider' => $providerName]);

            return;
        }

        $this->activeProvider = $this->providers[$providerName]();
    }

    protected function applyGracePeriod(AccessResult $result): AccessResult
    {
        $graceDays = config('paywall.access_control.grace_period_days', 0);

        if ($graceDays <= 0 || ! $result->subscription) {
            return $result;
        }

        $cancelledAt = $result->subscription->cancelledAt;
        $expiresAt = $result->subscription->currentPeriodEnd;

        $referenceDate = $cancelledAt ?? $expiresAt;

        if (! $referenceDate) {
            return $result;
        }

        try {
            $endDate = new \DateTimeImmutable($referenceDate);
            $graceEnd = $endDate->modify("+{$graceDays} days");
            $now = new \DateTimeImmutable;

            if ($now <= $graceEnd) {
                return AccessResult::gracePeriod(
                    "Access granted during grace period (expires {$graceEnd->format('Y-m-d')})",
                    $result->subscription,
                );
            }
        } catch (\Exception $e) {
            // Invalid date format — skip grace period
        }

        return $result;
    }

    protected function checkRoleBypass(Authenticatable $user, string $feature): bool
    {
        $globalBypassRoles = config('paywall.access_control.bypass_for_roles', []);
        if ($this->userHasRoles($user, $globalBypassRoles)) {
            return true;
        }

        $featureConfig = $this->getFeatureConfig($feature);
        if ($featureConfig && isset($featureConfig['bypass_roles'])) {
            return $this->userHasRoles($user, $featureConfig['bypass_roles']);
        }

        return false;
    }

    protected function userHasRoles(Authenticatable $user, array $roles): bool
    {
        if (empty($roles)) {
            return false;
        }

        if (method_exists($user, 'hasRole')) {
            foreach ($roles as $role) {
                if ($user->hasRole($role)) {
                    return true;
                }
            }
        }

        return false;
    }
}
