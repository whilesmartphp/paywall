<?php

namespace Whilesmart\Paywall\Tests;

use Orchestra\Testbench\TestCase;
use Whilesmart\Paywall\FeatureLimit;

class FeatureLimitTest extends TestCase
{
    public function test_is_unlimited_with_null_limit(): void
    {
        $limit = new FeatureLimit(feature: 'api_calls', limit: null, used: 100, remaining: null);

        $this->assertTrue($limit->isUnlimited());
    }

    public function test_is_unlimited_with_negative_one(): void
    {
        $limit = new FeatureLimit(feature: 'api_calls', limit: -1, used: 100, remaining: null);

        $this->assertTrue($limit->isUnlimited());
    }

    public function test_is_not_unlimited(): void
    {
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 3, remaining: 7);

        $this->assertFalse($limit->isUnlimited());
    }

    public function test_is_exhausted(): void
    {
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 10, remaining: 0);

        $this->assertTrue($limit->isExhausted());
    }

    public function test_is_not_exhausted(): void
    {
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 5, remaining: 5);

        $this->assertFalse($limit->isExhausted());
    }

    public function test_unlimited_is_never_exhausted(): void
    {
        $limit = new FeatureLimit(feature: 'api_calls', limit: null, used: 99999, remaining: null);

        $this->assertFalse($limit->isExhausted());
    }

    public function test_usage_percentage(): void
    {
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 8, remaining: 2);

        $this->assertSame(80.0, $limit->usagePercentage());
    }

    public function test_usage_percentage_returns_null_for_unlimited(): void
    {
        $limit = new FeatureLimit(feature: 'api_calls', limit: null, used: 100, remaining: null);

        $this->assertNull($limit->usagePercentage());
    }

    public function test_from_array(): void
    {
        $limit = FeatureLimit::fromArray([
            'feature' => 'projects',
            'limit' => 10,
            'used' => 3,
            'remaining' => 7,
        ]);

        $this->assertSame('projects', $limit->feature);
        $this->assertSame(10, $limit->limit);
        $this->assertSame(3, $limit->used);
        $this->assertSame(7, $limit->remaining);
    }

    public function test_from_array_with_feature_slug_key(): void
    {
        $limit = FeatureLimit::fromArray([
            'featureSlug' => 'api_calls',
            'limit' => 1000,
            'used' => 500,
            'remaining' => 500,
        ]);

        $this->assertSame('api_calls', $limit->feature);
    }

    public function test_to_array(): void
    {
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 3, remaining: 7);
        $array = $limit->toArray();

        $this->assertSame([
            'feature' => 'projects',
            'limit' => 10,
            'used' => 3,
            'remaining' => 7,
        ], $array);
    }
}
