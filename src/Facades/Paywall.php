<?php

namespace Whilesmart\Paywall\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool hasAccess(\Illuminate\Contracts\Auth\Authenticatable $user, string $feature)
 * @method static \Whilesmart\Paywall\AccessResult checkAccess(\Illuminate\Contracts\Auth\Authenticatable $user, string $feature)
 * @method static void recordUsage(\Illuminate\Contracts\Auth\Authenticatable $user, string $feature, int $quantity = 1, array $metadata = [])
 * @method static \Whilesmart\Paywall\FeatureLimit|null getUsage(\Illuminate\Contracts\Auth\Authenticatable $user, string $feature)
 * @method static array getUserFeatures(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static array|null getUserSubscription(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static string getCheckoutUrl(\Illuminate\Contracts\Auth\Authenticatable $user, string $planSlug, string $successUrl, string $cancelUrl)
 * @method static string getPortalUrl(\Illuminate\Contracts\Auth\Authenticatable $user, string $returnUrl)
 * @method static void extend(string $name, \Closure|\Whilesmart\Paywall\Contracts\SubscriptionProviderInterface $provider)
 * @method static \Whilesmart\Paywall\Contracts\SubscriptionProviderInterface|null getActiveProvider()
 * @method static bool isFeatureDefined(string $feature)
 * @method static array|null getFeatureConfig(string $feature)
 * @method static array getDefinedFeatures()
 */
class Paywall extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'paywall';
    }
}
