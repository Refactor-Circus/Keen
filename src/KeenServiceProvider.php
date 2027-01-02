<?php

declare(strict_types=1);

namespace RefactorCircus\Keen;

use RefactorCircus\Keen\Domains\DomainServiceProvider;
use RefactorCircus\Keen\Mcp\KeenServer;
use RefactorCircus\Keen\Support\Authorization\KeenAbilities;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class KeenServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('keen', __NAMESPACE__)
            ->label('Keen')
            ->server(KeenServer::class)
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true)
            ->feature('cortex', config: 'cortex.enabled', default: true, everyone: true)
            ->feature('spotlight', config: 'spotlight.enabled', default: true);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/keen.php', 'keen');

        $this->registerPackage();

        $this->app->singleton(Keen::class);

        $this->app->register(DomainServiceProvider::class);
    }

    public function boot(): void
    {
        KeenAbilities::define($this->app->make(Abilities::class));

        $this->registerPolicies();
        $this->registerNotFoundResponses();
        $this->registerMcpServer();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/keen.php' => config_path('keen.php'),
        ], ['keen', 'keen-config']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['keen', 'keen-migrations']);
    }
}
