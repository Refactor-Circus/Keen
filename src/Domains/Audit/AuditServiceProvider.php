<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\HistoryRules;
use RefactorCircus\Keen\Domains\Audit\Console\Commands\ImportRosterAuditCommand;
use RefactorCircus\Keen\Domains\Audit\Console\Commands\PruneAuditCommand;
use RefactorCircus\Keen\Domains\Audit\Console\Commands\VerifyAuditCommand;
use RefactorCircus\Keen\Domains\Audit\Http\Controllers\HistoryController;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keen\Domains\Audit\Services\AuditLog;
use RefactorCircus\Keen\Domains\Audit\Services\AuditRecorder;
use RefactorCircus\Keen\Domains\Audit\Services\KeenAuditTrail;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The hash-chained audit log, recorded from every package's action events
 * and read through the shared `AuditTrail`, including the history Keen
 * serves for every other package.
 */
class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AuditRecorder::class);
        $this->app->singleton(AuditLog::class);

        // Every package's history endpoint, tool and screen reads through it.
        // Bind `NullAuditTrail` in its place to switch reading off.
        $this->app->singleton(AuditTrail::class, KeenAuditTrail::class);

        // Packages register their hooks and history rules from boot(), on
        // the one shared instance the recorder and `History` read.
        $this->app->singletonIf(AuditHooks::class);
        $this->app->singleton(HistoryRules::class);
    }

    public function boot(): void
    {
        $this->registerRecorder();

        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
        $this->registerHistory();

        if ($this->app->runningInConsole()) {
            $this->commands([PruneAuditCommand::class, VerifyAuditCommand::class, ImportRosterAuditCommand::class]);
        }
    }

    /**
     * Record every package's changes from the shared action events, unless
     * `keen.enabled` turns recording off.
     */
    private function registerRecorder(): void
    {
        if ($this->app->make(Repository::class)->get('keen.enabled') !== true) {
            return;
        }

        $events = $this->app->make(Dispatcher::class);

        $events->listen(ActionStartingEvent::class, fn (ActionStartingEvent $event) => $this->app->make(AuditRecorder::class)->starting($event));
        $events->listen(ActionFinishedEvent::class, fn (ActionFinishedEvent $event) => $this->app->make(AuditRecorder::class)->finished($event));
    }

    /**
     * Serve every other package's history at `GET {prefix}/history`
     * (`{key}.history.index`), in that package's own route group: the
     * packages registered so far and each one registered later. The
     * switches are read here, once, so a route cache freezes them.
     *
     * Add `list-{key}-history-tool` to every other package's MCP server.
     * Its switches and `Keen::audits()` are read on every `createContext()`
     * and the tool is built anew each time, so nothing outlives a request.
     */
    private function registerHistory(): void
    {
        $this->app->make(PackageRegistry::class)->each(function (Package $package): void {
            if (! $this->servesHistory($package, 'routes')) {
                return;
            }

            $key = $package->key;

            $this->loadApiRoutesFrom(function () use ($key): void {
                Route::get('history', HistoryController::class)->name('history.index')->defaults('package', $key);
            }, $package);
        });

        $this->app->make(McpHooks::class)->tools(
            fn (Package $package): array => $this->servesHistory($package, 'mcp') && $this->app->make(Keen::class)->audits($package)
                ? [new ListHistoryTool($package)]
                : [],
        );
    }

    /**
     * Whether Keen serves the package's history on the surface (`routes` or
     * `mcp`): never its own, and only while `keen.history.enabled` and
     * `keen.history.{surface}` are on and `keen.history.except` does not
     * list the package. An `except` that is not a list excepts none.
     */
    private function servesHistory(Package $package, string $surface): bool
    {
        $keen = $this->package();

        if ($package->key === $keen->key || ! $keen->flag('history.enabled', true) || ! $keen->flag('history.'.$surface, true)) {
            return false;
        }

        $except = $this->app->make(Repository::class)->get($keen->configKey('history.except'));

        return ! is_array($except) || ! in_array($package->key, $except, true);
    }
}
