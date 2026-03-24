<?php

namespace Whilesmart\Paywall\Tests;

use Orchestra\Testbench\TestCase;
use Whilesmart\Paywall\AccessResult;
use Whilesmart\Paywall\FeatureLimit;
use Whilesmart\Paywall\SubscriptionInfo;

class AccessResultTest extends TestCase
{
    public function test_allowed_creates_allowed_result(): void
    {
        $result = AccessResult::allowed();

        $this->assertTrue($result->allowed);
        $this->assertNull($result->reason);
        $this->assertNull($result->limit);
        $this->assertNull($result->subscription);
        $this->assertFalse($result->inGracePeriod);
    }

    public function test_allowed_with_subscription_and_limit(): void
    {
        $subscription = new SubscriptionInfo(id: 'sub_1', status: 'active');
        $limit = new FeatureLimit(feature: 'projects', limit: 10, used: 3, remaining: 7);

        $result = AccessResult::allowed($subscription, $limit);

        $this->assertTrue($result->allowed);
        $this->assertSame('sub_1', $result->subscription->id);
        $this->assertSame(7, $result->limit->remaining);
    }

    public function test_denied_creates_denied_result(): void
    {
        $result = AccessResult::denied('Quota exceeded');

        $this->assertFalse($result->allowed);
        $this->assertSame('Quota exceeded', $result->reason);
    }

    public function test_grace_period_creates_allowed_result_with_flag(): void
    {
        $subscription = new SubscriptionInfo(id: 'sub_1', status: 'cancelled');

        $result = AccessResult::gracePeriod('Grace period active', $subscription);

        $this->assertTrue($result->allowed);
        $this->assertTrue($result->inGracePeriod);
        $this->assertSame('Grace period active', $result->reason);
    }

    public function test_from_validation_response_with_allowed(): void
    {
        $data = [
            'allowed' => true,
            'subscription' => [
                'id' => 'sub_123',
                'status' => 'active',
                'plan' => [
                    'id' => 'plan_1',
                    'name' => 'Pro',
                    'slug' => 'pro-abc123',
                ],
            ],
            'limits' => [
                [
                    'feature' => 'projects',
                    'limit' => 10,
                    'used' => 3,
                    'remaining' => 7,
                ],
            ],
        ];

        $result = AccessResult::fromValidationResponse($data);

        $this->assertTrue($result->allowed);
        $this->assertNull($result->reason);
        $this->assertSame('sub_123', $result->subscription->id);
        $this->assertSame('active', $result->subscription->status);
        $this->assertSame('Pro', $result->subscription->planName);
        $this->assertSame(10, $result->limit->limit);
        $this->assertSame(3, $result->limit->used);
        $this->assertSame(7, $result->limit->remaining);
    }

    public function test_from_validation_response_with_denied(): void
    {
        $data = [
            'allowed' => false,
            'reason' => "Feature 'projects' is not included in the current plan",
            'subscription' => [
                'id' => 'sub_123',
                'status' => 'active',
            ],
            'limits' => [],
        ];

        $result = AccessResult::fromValidationResponse($data);

        $this->assertFalse($result->allowed);
        $this->assertStringContainsString('not included', $result->reason);
        $this->assertNull($result->limit);
    }

    public function test_to_array(): void
    {
        $result = AccessResult::denied('No subscription', limit: new FeatureLimit(
            feature: 'api_calls',
            limit: 1000,
            used: 1000,
            remaining: 0,
        ));

        $array = $result->toArray();

        $this->assertFalse($array['allowed']);
        $this->assertSame('No subscription', $array['reason']);
        $this->assertSame(0, $array['limit']['remaining']);
        $this->assertFalse($array['in_grace_period']);
    }
}
