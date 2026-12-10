<?php

declare(strict_types=1);

namespace RefactorCircus\Keen;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\HistoryRules;
use RefactorCircus\Keen\Domains\Audit\Data\PendingAuditEntry;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Keen's entry point for application code and the suite's packages.
 *
 * It holds no state of its own: a package is looked up by key on every call,
 * the history rules live in `HistoryRules` and the bound `AuditTrail` is
 * resolved each time, so one swapped in later still answers.
 */
class Keen
{
    public function __construct(
        private readonly Container $container,
        private readonly PackageRegistry $packages,
        private readonly HistoryRules $rules,
    ) {}

    /**
     * Start one of the application's own audit entries:
     *
     *     Keen::record('invoice.paid')->on($invoice)->with(['amount' => 100])->save();
     */
    public function record(string $action): PendingAuditEntry
    {
        return new PendingAuditEntry($action);
    }

    /**
     * Whether the package's actions are recorded and its history served: its
     * `audit.enabled` config key (on unless set off) and the bound trail's
     * `available()`. Neither touches the database.
     */
    public function audits(Package|string $package): bool
    {
        return $this->package($package)->flag('audit.enabled', true)
            && $this->container->make(AuditTrail::class)->available();
    }

    /**
     * Decide who may read the package's history with its own rule, such as
     * the permission that guards the rest of its API. The rule gets the user
     * and the subject asked about: a model, its class once the model is
     * gone, or null for the whole history; only `true` allows. Call it from
     * the package provider's `boot()`; a later call replaces the rule, and
     * the package need not be registered yet.
     *
     *     Keen::authorizeHistory('showroom', fn (?Authenticatable $user) => $user?->can('showroom.view') === true);
     *
     * @param  Closure(?Authenticatable, Model|class-string<Model>|null): bool  $rule
     */
    public function authorizeHistory(Package|string $package, Closure $rule): self
    {
        $this->rules->authorize($package instanceof Package ? $package->key : $package, $rule);

        return $this;
    }

    /**
     * Whether the package's history is decided by a rule of its own.
     */
    public function decidesHistory(Package|string $package): bool
    {
        return $this->rules->decides($this->package($package)->key);
    }

    /**
     * Whether the package's own rule lets the user read about the subject.
     * Without a rule, it does.
     *
     * @param  Model|class-string<Model>|null  $subject
     */
    public function allowsHistory(Package|string $package, ?Authenticatable $user, Model|string|null $subject = null): bool
    {
        return $this->rules->allows($this->package($package)->key, $user, $subject);
    }

    private function package(Package|string $package): Package
    {
        return $package instanceof Package ? $package : $this->packages->get($package);
    }
}
