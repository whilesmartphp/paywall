<?php

namespace Whilesmart\Paywall;

class FeatureLimit
{
    public function __construct(
        public string $feature,
        public ?int $limit,
        public int $used,
        public ?int $remaining,
    ) {}

    public function isUnlimited(): bool
    {
        return $this->limit === null || $this->limit === -1;
    }

    public function isExhausted(): bool
    {
        if ($this->isUnlimited()) {
            return false;
        }

        return $this->remaining !== null && $this->remaining <= 0;
    }

    public function usagePercentage(): ?float
    {
        if ($this->isUnlimited() || $this->limit === 0) {
            return null;
        }

        return round(($this->used / $this->limit) * 100, 2);
    }

    public static function fromArray(array $data): static
    {
        return new static(
            feature: $data['feature'] ?? $data['featureSlug'] ?? '',
            limit: $data['limit'] ?? null,
            used: $data['used'] ?? 0,
            remaining: $data['remaining'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'feature' => $this->feature,
            'limit' => $this->limit,
            'used' => $this->used,
            'remaining' => $this->remaining,
        ];
    }
}
