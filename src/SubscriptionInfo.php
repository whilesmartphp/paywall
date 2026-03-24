<?php

namespace Whilesmart\Paywall;

class SubscriptionInfo
{
    public function __construct(
        public string $id,
        public string $status,
        public ?string $planId = null,
        public ?string $planName = null,
        public ?string $planSlug = null,
        public ?string $subscriberType = null,
        public ?string $subscriberId = null,
        public ?string $currentPeriodStart = null,
        public ?string $currentPeriodEnd = null,
        public ?string $trialEnd = null,
        public ?string $cancelledAt = null,
        public ?array $metadata = null,
    ) {}

    public function isActive(): bool
    {
        return in_array($this->status, ['active', 'trial']);
    }

    public function isOnTrial(): bool
    {
        return $this->status === 'trial';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public static function fromArray(array $data): static
    {
        $plan = $data['plan'] ?? [];

        return new static(
            id: $data['id'] ?? '',
            status: $data['status'] ?? 'inactive',
            planId: $data['planId'] ?? $plan['id'] ?? null,
            planName: $plan['name'] ?? null,
            planSlug: $plan['slug'] ?? null,
            subscriberType: $data['subscriberType'] ?? null,
            subscriberId: $data['subscriberId'] ?? null,
            currentPeriodStart: $data['currentPeriodStart'] ?? $data['startsAt'] ?? null,
            currentPeriodEnd: $data['currentPeriodEnd'] ?? $data['expiresAt'] ?? null,
            trialEnd: $data['trialEnd'] ?? $data['trialEndsAt'] ?? null,
            cancelledAt: $data['cancelledAt'] ?? null,
            metadata: $data['metadata'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'plan_id' => $this->planId,
            'plan_name' => $this->planName,
            'plan_slug' => $this->planSlug,
            'subscriber_type' => $this->subscriberType,
            'subscriber_id' => $this->subscriberId,
            'current_period_start' => $this->currentPeriodStart,
            'current_period_end' => $this->currentPeriodEnd,
            'trial_end' => $this->trialEnd,
            'cancelled_at' => $this->cancelledAt,
            'metadata' => $this->metadata,
        ];
    }
}
