<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\HistoryRules;
use RefactorCircus\Keen\Domains\Audit\Console\Commands\ImportRosterAuditCommand;
use RefactorCircus\Keen\Domains\Audit\Console\Commands\PruneAuditCommand;
use RefactorCircus\Keen\Domains\Audit\Console\Commands\VerifyAuditCommand;
use RefactorCircus\Keen\Domains\Audit\Services\AuditLog;
use RefactorCircus\Keen\Domains\Audit\Services\AuditRecorder;
use RefactorCircus\Keen\Domains\Audit\Services\KeenAuditTrail;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The hash-chained audit log, recorded from every package's action events
 * and read through the shared `AuditTrail`. Keen serves no other package's
 * history by itself: packages opt in with `Keen::historyRoutes()` and
 * `Keen::historyTools()`.
 */
class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AuditRecorder::class);
        $this->app->singleton(AuditLog::class);

        // Every history route, tool and screen reads through it.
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
        $events->listen(ActionFailedEvent::class, fn (ActionFailedEvent $event) => $this->app->make(AuditRecorder::class)->failed($event));
    }
}
