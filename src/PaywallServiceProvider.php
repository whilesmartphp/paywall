<?php

namespace Whilesmart\Paywall;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Whilesmart\Paywall\Console\FlushUsageBufferCommand;
use Whilesmart\Paywall\Http\Middleware\PaywallMiddleware;
use Whilesmart\Paywall\Http\Middleware\QuotaMiddleware;
use Whilesmart\Paywall\Http\Middleware\UsageTrackingMiddleware;

class PaywallServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/paywall.php', 'paywall');

        $this->app->singleton('paywall', function ($app) {
            return new PaywallManager;
        });
    }

    public function boot(): void
    {
        $this->publishConfig();
        $this->publishMigrations();
        $this->registerMiddleware();
        $this->registerCommands();
    }

    protected function publishConfig(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/paywall.php' => config_path('paywall.php'),
            ], 'paywall-config');
        }
    }

    protected function publishMigrations(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../database/migrations/' => database_path('migrations'),
            ], 'paywall-migrations');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function registerMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('paywall', PaywallMiddleware::class);
        $router->aliasMiddleware('paywall.quota', QuotaMiddleware::class);
        $router->aliasMiddleware('paywall.usage', UsageTrackingMiddleware::class);
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                FlushUsageBufferCommand::class,
            ]);
        }
    }
}
