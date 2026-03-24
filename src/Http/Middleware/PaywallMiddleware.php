<?php

namespace Whilesmart\Paywall\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Whilesmart\Paywall\Facades\Paywall;

class PaywallMiddleware
{
    public function handle(Request $request, Closure $next, string $feature, ?string $redirectTo = null): Response
    {
        if (! auth()->check()) {
            return $this->unauthorizedResponse($request);
        }

        $user = auth()->user();

        if (! Paywall::hasAccess($user, $feature)) {
            return $this->deniedResponse($request, $feature, $redirectTo);
        }

        return $next($request);
    }

    protected function unauthorizedResponse(Request $request): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Authentication required.',
                'error' => 'Unauthorized',
            ], 401);
        }

        return redirect()->guest(route('login'));
    }

    protected function deniedResponse(Request $request, string $feature, ?string $redirectTo = null): Response
    {
        if ($request->expectsJson() || config('paywall.middleware.json_response', true)) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Access denied. Feature requires subscription.',
                'error' => 'PaymentRequired',
                'feature' => $feature,
                'upgrade_url' => $redirectTo ?: config('paywall.middleware.redirect_on_denied', '/upgrade'),
            ], config('paywall.middleware.status_code', 402));
        }

        $redirectUrl = $redirectTo ?: config('paywall.middleware.redirect_on_denied', '/upgrade');

        return redirect($redirectUrl)
            ->with('error', "Access to '{$feature}' requires a subscription.")
            ->with('required_feature', $feature);
    }
}
