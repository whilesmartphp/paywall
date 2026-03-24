<?php

namespace Whilesmart\Paywall\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Whilesmart\Paywall\Models\UsageBuffer;

class ReportUsageToMicroservice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $batchSize = config('paywall.usage_buffer.batch_size', 100);

        $records = UsageBuffer::query()
            ->orderBy('created_at')
            ->limit($batchSize)
            ->get();

        if ($records->isEmpty()) {
            return;
        }

        $grouped = $records->groupBy(function (UsageBuffer $record) {
            return $record->user_id.'|'.$record->feature;
        });

        $baseUrl = rtrim(config('paywall.external.base_url', 'http://localhost:3000'), '/');
        $apiKey = config('paywall.external.api_key');
        $subscriberType = config('paywall.external.subscriber_type', 'user');
        $timeout = config('paywall.external.timeout', 30);

        $processedIds = [];

        foreach ($grouped as $group) {
            $first = $group->first();
            $userId = $first->user_id;
            $feature = $first->feature;
            $totalQuantity = $group->sum('quantity');

            $subscriptionId = $this->resolveSubscriptionId($userId, $subscriberType, $baseUrl, $apiKey, $timeout);

            if (! $subscriptionId) {
                Log::channel(config('paywall.logging.channel'))
                    ->warning('Cannot report usage: no subscription found', [
                        'user_id' => $userId,
                        'feature' => $feature,
                    ]);

                $processedIds = array_merge($processedIds, $group->pluck('id')->toArray());

                continue;
            }

            try {
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'X-API-Key' => $apiKey,
                        'Accept' => 'application/json',
                    ])
                    ->post("{$baseUrl}/api/v1/subscriptions/{$subscriptionId}/usage", [
                        'type' => 'consumption',
                        'featureSlug' => $feature,
                        'quantity' => $totalQuantity,
                        'metadata' => [
                            'userId' => (string) $userId,
                            'source' => 'usage_buffer',
                            'buffered_records' => $group->count(),
                        ],
                    ]);

                if ($response->successful()) {
                    $processedIds = array_merge($processedIds, $group->pluck('id')->toArray());
                } else {
                    Log::channel(config('paywall.logging.channel'))
                        ->warning('Failed to report usage to microservice', [
                            'user_id' => $userId,
                            'feature' => $feature,
                            'status' => $response->status(),
                        ]);
                }
            } catch (\Exception $e) {
                Log::channel(config('paywall.logging.channel'))
                    ->error('Error reporting usage to microservice', [
                        'user_id' => $userId,
                        'feature' => $feature,
                        'error' => $e->getMessage(),
                    ]);
            }
        }

        if (! empty($processedIds)) {
            UsageBuffer::whereIn('id', $processedIds)->delete();
        }
    }

    protected function resolveSubscriptionId(
        mixed $userId,
        string $subscriberType,
        string $baseUrl,
        string $apiKey,
        int $timeout
    ): ?string {
        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'X-API-Key' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->get("{$baseUrl}/api/v1/subscriptions", [
                    'subscriber_type' => $subscriberType,
                    'subscriber_id' => (string) $userId,
                    'status' => 'active',
                ]);

            if ($response->successful()) {
                $subscriptions = $response->json();

                return ! empty($subscriptions) ? $subscriptions[0]['id'] : null;
            }

            return null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
