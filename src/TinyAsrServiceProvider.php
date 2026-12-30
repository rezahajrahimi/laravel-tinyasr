<?php

declare(strict_types=1);

namespace TinyAsr;

use Illuminate\Support\ServiceProvider;
use TinyAsr\Console\CheckHealthCommand;

class TinyAsrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/tinyasr.php', 'tinyasr');

        $this->app->singleton(TinyAsrClient::class, static function ($app): TinyAsrClient {
            /** @var array<string, mixed> $config */
            $config = (array) $app['config']->get('tinyasr', []);
            return new TinyAsrClient($config);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/tinyasr.php' => config_path('tinyasr.php'),
            ], 'tinyasr-config');

            $this->commands([
                CheckHealthCommand::class,
            ]);
        }
    }
}
