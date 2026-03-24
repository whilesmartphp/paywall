<?php

namespace Whilesmart\Paywall\Traits;

use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\Facades\Paywall;
use Whilesmart\Paywall\FeatureLimit;

trait HasSubscription
{
    public function subscription(): ?array
    {
        return Paywall::getUserSubscription($this);
    }

    public function subscribed(): bool
    {
        $subscription = $this->subscription();

        if (! $subscription) {
            return false;
        }

        $status = $subscription['status'] ?? null;

        return in_array($status, ['active', 'trial']);
    }

    public function onTrial(): bool
    {
        $subscription = $this->subscription();

        return ($subscription['status'] ?? null) === 'trial';
    }

    public function canAccess(string $feature): bool
    {
        return Paywall::hasAccess($this, $feature);
    }

    public function checkAccess(string $feature): AccessResult
    {
        return Paywall::checkAccess($this, $feature);
    }

    public function featureUsage(string $feature): ?FeatureLimit
    {
        return Paywall::getUsage($this, $feature);
    }
}
