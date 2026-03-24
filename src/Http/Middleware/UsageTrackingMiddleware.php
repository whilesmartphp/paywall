<?php

namespace Whilesmart\Paywall\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Whilesmart\Paywall\Models\UsageBuffer;

class UsageTrackingMiddleware
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! auth()->check()) {
            return;
        }

        $feature = $this->extractFeature($request);

        if (! $feature) {
            return;
        }

        if (config('paywall.usage_buffer.enabled', true)) {
            $this->bufferUsage($request, $feature);
        } else {
            $this->recordDirectly($request, $feature);
        }
    }

    protected function bufferUsage(Request $request, string $feature): void
    {
        UsageBuffer::create([
            'user_id' => auth()->id(),
            'feature' => $feature,
            'quantity' => 1,
            'metadata' => [
                'path' => $request->path(),
                'method' => $request->method(),
                'ip' => $request->ip(),
            ],
        ]);
    }

    protected function recordDirectly(Request $request, string $feature): void
    {
        $user = auth()->user();

        app('paywall')->recordUsage($user, $feature, 1, [
            'path' => $request->path(),
            'method' => $request->method(),
            'ip' => $request->ip(),
        ]);
    }

    protected function extractFeature(Request $request): ?string
    {
        $route = $request->route();

        if (! $route) {
            return null;
        }

        $middleware = $route->middleware();

        foreach ($middleware as $m) {
            if (str_starts_with($m, 'paywall.usage:')) {
                return substr($m, strlen('paywall.usage:'));
            }
        }

        return null;
    }
}
