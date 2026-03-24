<?php

namespace Whilesmart\Paywall\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\FeatureLimit;

interface SubscriptionProviderInterface
{
    /**
     * Check if a user has access to a specific feature.
     */
    public function hasFeatureAccess(Authenticatable $user, string $feature): bool;

    /**
     * Check access with full details — limits, subscription info, denial reason.
     */
    public function checkAccess(Authenticatable $user, string $feature): AccessResult;

    /**
     * Record usage of a feature.
     */
    public function recordUsage(Authenticatable $user, string $feature, int $quantity = 1, array $metadata = []): void;

    /**
     * Get current usage for a feature.
     */
    public function getUsage(Authenticatable $user, string $feature): ?FeatureLimit;

    /**
     * Get all features that a user has access to.
     */
    public function getUserFeatures(Authenticatable $user): array;

    /**
     * Get user's subscription details.
     */
    public function getUserSubscription(Authenticatable $user): ?array;

    /**
     * Check if the provider is available/healthy.
     */
    public function isAvailable(): bool;
}
