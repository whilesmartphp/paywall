<?php

namespace Whilesmart\Paywall\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Whilesmart\Paywall\Jobs\ReportUsageToMicroservice;
use Whilesmart\Paywall\Models\UsageBuffer;
use Whilesmart\Paywall\PaywallServiceProvider;

class UsageBufferTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [PaywallServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('paywall.external', [
            'enabled' => true,
            'base_url' => 'http://subscriptions.test',
            'api_key' => 'sk_test_key',
            'timeout' => 5,
            'subscriber_type' => 'user',
        ]);
        $app['config']->set('paywall.logging.log_access_attempts', false);
    }

    public function test_usage_buffer_record_creation(): void
    {
        UsageBuffer::create([
            'user_id' => 1,
            'feature' => 'api_calls',
            'quantity' => 1,
            'metadata' => ['path' => '/api/users', 'method' => 'GET'],
        ]);

        $this->assertDatabaseHas('paywall_usage_buffer', [
            'user_id' => 1,
            'feature' => 'api_calls',
            'quantity' => 1,
        ]);
    }

    public function test_flush_job_sends_batched_usage(): void
    {
        UsageBuffer::create(['user_id' => 1, 'feature' => 'api_calls', 'quantity' => 1, 'metadata' => null]);
        UsageBuffer::create(['user_id' => 1, 'feature' => 'api_calls', 'quantity' => 1, 'metadata' => null]);
        UsageBuffer::create(['user_id' => 1, 'feature' => 'api_calls', 'quantity' => 1, 'metadata' => null]);

        Http::fake([
            'subscriptions.test/api/v1/subscriptions?*' => Http::response([
                ['id' => 'sub_123', 'status' => 'active'],
            ]),
            'subscriptions.test/api/v1/subscriptions/sub_123/usage' => Http::response([
                'message' => 'Usage recorded successfully',
            ], 201),
        ]);

        $job = new ReportUsageToMicroservice;
        $job->handle();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/usage')) {
                return false;
            }

            return $request['featureSlug'] === 'api_calls'
                && $request['quantity'] === 3;
        });

        $this->assertDatabaseCount('paywall_usage_buffer', 0);
    }

    public function test_flush_job_handles_no_subscription(): void
    {
        UsageBuffer::create(['user_id' => 99, 'feature' => 'api_calls', 'quantity' => 1, 'metadata' => null]);

        Http::fake([
            'subscriptions.test/api/v1/subscriptions?*' => Http::response([]),
        ]);

        $job = new ReportUsageToMicroservice;
        $job->handle();

        $this->assertDatabaseCount('paywall_usage_buffer', 0);
    }

    public function test_flush_job_retains_records_on_api_failure(): void
    {
        UsageBuffer::create(['user_id' => 1, 'feature' => 'api_calls', 'quantity' => 1, 'metadata' => null]);

        Http::fake([
            'subscriptions.test/api/v1/subscriptions?*' => Http::response([
                ['id' => 'sub_123', 'status' => 'active'],
            ]),
            'subscriptions.test/api/v1/subscriptions/sub_123/usage' => Http::response(null, 500),
        ]);

        $job = new ReportUsageToMicroservice;
        $job->handle();

        $this->assertDatabaseCount('paywall_usage_buffer', 1);
    }
}
