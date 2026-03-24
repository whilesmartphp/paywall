<?php

namespace Whilesmart\Paywall\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Whilesmart\Paywall\Facades\Paywall;

class QuotaMiddleware
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! auth()->check()) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Authentication required.',
                'error' => 'Unauthorized',
            ], 401);
        }

        $user = auth()->user();
        $result = Paywall::checkAccess($user, $feature);

        if (! $result->allowed) {
            $response = [
                'success' => false,
                'message' => $result->reason ?? 'Quota exceeded.',
                'error' => 'QuotaExceeded',
                'feature' => $feature,
                'upgrade_url' => config('paywall.middleware.redirect_on_denied', '/upgrade'),
            ];

            if ($result->limit) {
                $response['quota'] = $result->limit->toArray();
            }

            return new JsonResponse($response, 402);
        }

        return $next($request);
    }
}
