<?php

declare(strict_types=1);

namespace RefactorCircus\Keen;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use InvalidArgumentException;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\HistoryRules;
use RefactorCircus\Keen\Domains\Audit\Data\PendingAuditEntry;
use RefactorCircus\Keen\Domains\Audit\Http\Controllers\HistoryController;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Keen's entry point for application code and the suite's packages.
 *
 * Keen serves no other package's history by itself: a package opts in with
 * `historyRoutes()` in its route group and `historyTools()` in its MCP
 * server, behind its `{key}.keen.history.{routes,mcp}` flags.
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
     * `keen` feature, which the package declares itself, and the bound
     * trail's `available()`. The feature's Pennant flag decides; without
     * Pennant, or for a package that declares no such feature, its
     * `audit.enabled` config key does (on unless set off).
     *
     * Ask it while handling a request or an event, not while booting: a flag
     * can change later and may be read from the database. Use `mayAudit()`
     * there.
     */
    public function audits(Package|string $package): bool
    {
        $package = $this->package($package);

        return ($package->declares('keen') ? $package->active('keen') : $package->flag('audit.enabled', true))
            && $this->container->make(AuditTrail::class)->available();
    }

    /**
     * Whether to wire up what the package's audit needs once, such as the
     * labels and redactions it gives `AuditHooks`: always while a Pennant
     * flag decides, since it can turn the audit on at any time, otherwise as
     * `audits()` answers. Never touches the database, so it is safe while
     * the application boots.
     */
    public function mayAudit(Package|string $package): bool
    {
        $package = $this->package($package);

        return ($package->declares('keen')
            ? $this->container->make(Features::class)->registers($package->key.'.keen')
            : $package->flag('audit.enabled', true))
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

    /**
     * Whether the package serves its history on the surface, `routes` or
     * `mcp`, to the signed-in user: only while the host's
     * `keen.history.enabled` is on and so is the package's `history.api` or
     * `history.mcp` feature, which the package declares itself. Its Pennant
     * flag decides; without Pennant, or for a package that declares no such
     * feature, its `{key}.keen.history.{surface}` config key does, which must
     * be exactly `true`: absent, or any other value, is off.
     * `historyRoutes()` and `historyTools()` ask it; packages rarely need to.
     * Any surface but `routes` or `mcp` throws.
     */
    public function servesHistory(Package|string $package, string $surface): bool
    {
        if ($surface !== 'routes' && $surface !== 'mcp') {
            throw new InvalidArgumentException("History is served on the routes or mcp surface, not [{$surface}].");
        }

        $package = $this->package($package);

        $feature = $surface === 'routes' ? 'history.api' : 'history.mcp';

        return $this->historyAllowed()
            && ($package->declares($feature) ? $package->active($feature) : $this->historyConfigured($package, $surface));
    }

    /**
     * Register the package's history route, `GET history` named
     * `history.index`, in the route group it is called from: call it inside
     * the package's own API group (its routes file, loaded with
     * `loadApiRoutesFrom()`), so the route is `{key}.history.index` under the
     * package's prefix and behind its middleware. With Pennant, and a
     * package that declares `history.api`, the route answers 404 while that
     * flag is off; otherwise nothing is registered unless
     * `servesHistory($package, 'routes')`, read when the routes load, so
     * `route:cache` freezes it.
     *
     *     Keen::historyRoutes('billing');
     */
    public function historyRoutes(Package|string $package): void
    {
        $package = $this->package($package);

        $features = $this->container->make(Features::class);
        $names = $package->declares('history.api') ? [$package->key.'.history.api'] : [];
        $registers = $names === [] ? $this->historyConfigured($package, 'routes') : $features->registers($names[0]);

        if (! $this->historyAllowed() || ! $registers) {
            return;
        }

        $this->container->make(Router::class)
            ->get('history', HistoryController::class)
            ->name('history.index')
            ->middleware($features->guard([], $names))
            ->defaults('package', $package->key);
    }

    /**
     * The package's history tool, `list-{key}-history-tool`, for its own MCP
     * server: one new tool while `servesHistory($package, 'mcp')` and
     * `audits($package)`, else none. Spread it into the server's tools in
     * its `createContext()`, so it is decided again for every context:
     *
     *     public function createContext(): ServerContext
     *     {
     *         $this->tools = [...self::TOOLS, ...Keen::historyTools('billing')];
     *
     *         return parent::createContext();
     *     }
     *
     * @return list<Tool>
     */
    public function historyTools(Package|string $package): array
    {
        $package = $this->package($package);

        return $this->servesHistory($package, 'mcp') && $this->audits($package) ? [new ListHistoryTool($package)] : [];
    }

    /**
     * The host's kill switch, a config switch whatever the flags say.
     */
    private function historyAllowed(): bool
    {
        return $this->packages->get('keen')->flag('history.enabled', true);
    }

    /**
     * The switch of a package that declares no history feature.
     */
    private function historyConfigured(Package $package, string $surface): bool
    {
        return $this->container->make(Repository::class)->get($package->configKey('keen.history.'.$surface)) === true;
    }

    private function package(Package|string $package): Package
    {
        return $package instanceof Package ? $package : $this->packages->get($package);
    }
}
