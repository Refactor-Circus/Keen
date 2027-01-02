<?php

declare(strict_types=1);

namespace RefactorCircus\Keen;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Keen\Domains\DomainServiceProvider;
use RefactorCircus\Keen\Mcp\KeenServer;
use RefactorCircus\Keen\Support\Authorization\KeenAbilities;
use RefactorCircus\Keen\Support\HistoryFeatures;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class KeenServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('keen', __NAMESPACE__)->label('Keen')->server(KeenServer::class);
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

        // So the flags of a package that serves its history are defined, and
        // listed, before anyone asks for it.
        $this->app->make(PackageRegistry::class)->each(function (Package $package): void {
            if ($this->app->make(Repository::class)->has($package->configKey('keen.history'))) {
                HistoryFeatures::declare($package);
            }
        });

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
