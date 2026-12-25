<?php

declare(strict_types=1);

namespace Esanweb\Sentinel\Laravel;

use Esanweb\Sentinel\Client;
use Esanweb\Sentinel\TestCommand;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\ServiceProvider;
use Throwable;

final class SentinelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/sentinel.php', 'sentinel');
        $this->app->scoped(Client::class, fn ($app) => new Client(
            (string) $app['config']->get('sentinel.url'),
            (string) $app['config']->get('sentinel.key'),
            (string) $app['config']->get('sentinel.environment'),
            $app['config']->get('sentinel.release'),
        ));
    }

    public function boot(ExceptionHandler $handler): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([TestCommand::class]);
        }

        if (! method_exists($handler, 'reportable')) {
            return;
        }
        $handler->reportable(function (Throwable $error): void {
            try {
                $metadata = [];
                if ($this->app->bound('request') && ! $this->app->runningInConsole()) {
                    $request = $this->app['request'];
                    $metadata = ['method' => $request->method(), 'url' => $request->url(), 'tags' => ['route' => $request->route()?->getName()]];
                }
                $this->app->make(Client::class)->captureException($error, $metadata);
            } catch (Throwable) {
                // Never interfere with the host's reporting pipeline.
            }
        });
    }
}
