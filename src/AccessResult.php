<?php

namespace Whilesmart\Paywall;

class AccessResult
{
    public function __construct(
        public bool $allowed,
        public ?string $reason = null,
        public ?FeatureLimit $limit = null,
        public ?SubscriptionInfo $subscription = null,
        public bool $inGracePeriod = false,
    ) {}

    public static function allowed(?SubscriptionInfo $subscription = null, ?FeatureLimit $limit = null): static
    {
        return new static(
            allowed: true,
            subscription: $subscription,
            limit: $limit,
        );
    }

    public static function denied(string $reason, ?SubscriptionInfo $subscription = null, ?FeatureLimit $limit = null): static
    {
        return new static(
            allowed: false,
            reason: $reason,
            subscription: $subscription,
            limit: $limit,
        );
    }

    public static function gracePeriod(string $reason, ?SubscriptionInfo $subscription = null): static
    {
        return new static(
            allowed: true,
            reason: $reason,
            subscription: $subscription,
            inGracePeriod: true,
        );
    }

    public static function fromValidationResponse(array $data): static
    {
        $subscription = isset($data['subscription'])
            ? SubscriptionInfo::fromArray($data['subscription'])
            : null;

        $limits = $data['limits'] ?? [];
        $limit = ! empty($limits) ? FeatureLimit::fromArray($limits[0]) : null;

        return new static(
            allowed: $data['allowed'] ?? false,
            reason: $data['reason'] ?? null,
            subscription: $subscription,
            limit: $limit,
        );
    }

    public function toArray(): array
    {
        return [
            'allowed' => $this->allowed,
            'reason' => $this->reason,
            'in_grace_period' => $this->inGracePeriod,
            'limit' => $this->limit?->toArray(),
            'subscription' => $this->subscription?->toArray(),
        ];
    }
}
