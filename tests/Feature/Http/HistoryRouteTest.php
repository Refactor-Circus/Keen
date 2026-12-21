<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Domains\Audit\Http\Controllers\HistoryController;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Actions\UpdateProductAction;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductCreatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * A package serves `GET {routePrefix}/history` (`{key}.history.index`) by
 * calling `Keen::historyRoutes()` in its own route group, behind its
 * `{key}.keen.history.routes` flag. The Shop fixture (prefix `shop`,
 * middleware `api` only, authorization off) and the Billing fixture (prefix
 * `billing`, middleware `api`, `auth:api`) both opt in.
 */

uses(RebootsWithConfig::class);

/**
 * The registered route by that name, or null, with the name lookups rebuilt
 * so a route added after boot is found too.
 */
function namedRoute(string $name): ?Route
{
    $routes = Router::getRoutes();
    $routes->refreshNameLookups();

    return $routes->getByName($name);
}

/**
 * The URL of the Shop history with the given filters.
 *
 * @param  array<string, mixed>  $query
 */
function shopHistory(array $query = []): string
{
    return route('shop.history.index', $query);
}

/**
 * The Shop entries as the history route answers each, newest first.
 *
 * @param  list<AuditEntryModel>  $entries
 * @return list<array<string, mixed>>
 */
function historyPayload(array $entries): array
{
    return array_map(fn (AuditEntryModel $entry): array => $entry->toAuditEntry()->toArray(), $entries);
}

describe('the route (criterion 10, 26)', function (): void {
    it('serves the shop history at /shop/history, its package default the key', function (): void {
        $route = namedRoute('shop.history.index');

        expect($route)->not->toBeNull()
            ->and($route?->uri())->toBe('shop/history')
            ->and($route?->methods())->toContain('GET')
            ->and($route?->defaults)->toBe(['package' => 'shop'])
            ->and(shopHistory())->toEndWith('/shop/history');
    });

    it('serves each package behind its own route middleware', function (): void {
        $registry = app(PackageRegistry::class);
        $shop = namedRoute('shop.history.index');
        $billing = namedRoute('billing.history.index');

        expect($registry->get('shop')->routeMiddleware())->not->toBe($registry->get('billing')->routeMiddleware())
            ->and($shop?->gatherMiddleware())->toBe($registry->get('shop')->routeMiddleware())
            ->and($billing?->gatherMiddleware())->toBe($registry->get('billing')->routeMiddleware())
            ->and($billing?->uri())->toBe('billing/history')
            ->and($billing?->defaults)->toBe(['package' => 'billing']);
    });

    it('serves no route for a registered package that does not opt in', function (): void {
        app(PackageRegistry::class)->register(Package::make('ledger', 'RefactorCircus\\Keen\\Tests\\Fixtures\\Ledger'));

        expect(namedRoute('ledger.history.index'))->toBeNull()
            ->and(array_filter(
                Router::getRoutes()->getRoutes(),
                fn (Route $route): bool => $route->uri() === 'ledger/history',
            ))->toBe([]);
    });

    it('registers the route in the group Keen::historyRoutes() is called from', function (): void {
        config()->set('ledger.keen.history.routes', true);
        app(PackageRegistry::class)->register(Package::make('ledger', 'RefactorCircus\\Keen\\Tests\\Fixtures\\Ledger'));

        Router::prefix('books')->middleware(['api', 'auth:api'])->name('ledger.')->group(function (): void {
            Keen::historyRoutes('ledger');
        });

        $route = namedRoute('ledger.history.index');

        expect($route)->not->toBeNull()
            ->and($route?->uri())->toBe('books/history')
            ->and($route?->gatherMiddleware())->toBe(['api', 'auth:api'])
            ->and($route?->defaults)->toBe(['package' => 'ledger'])
            ->and($route?->getAction('uses'))->toBe(HistoryController::class.'@__invoke');
    });

    it('registers nothing from Keen::historyRoutes() while the package\'s flag is not exactly true', function (mixed $flag): void {
        config()->set('ledger.keen.history.routes', $flag);
        app(PackageRegistry::class)->register(Package::make('ledger', 'RefactorCircus\\Keen\\Tests\\Fixtures\\Ledger'));

        Router::prefix('ledger')->name('ledger.')->group(function (): void {
            Keen::historyRoutes('ledger');
        });

        expect(namedRoute('ledger.history.index'))->toBeNull();
    })->with([false, 'true', 1, null]);

    it('serves no history for keen itself', function (): void {
        expect(namedRoute('keen.history.index'))->toBeNull()
            ->and(array_filter(
                Router::getRoutes()->getRoutes(),
                fn (Route $route): bool => $route->uri() === 'api/keen/history',
            ))->toBe([]);
    });

    it('is cacheable: an invokable controller class, never a closure', function (string $name): void {
        $route = namedRoute($name);

        expect($route?->getAction('uses'))->toBeString()
            ->toBe(HistoryController::class.'@__invoke')
            ->and($route?->getAction('controller'))->toBe(HistoryController::class)
            ->and($route?->getAction('uses'))->not->toBeInstanceOf(Closure::class);
    })->with(['shop.history.index', 'billing.history.index']);
});

describe('the answer (criterion 11)', function (): void {
    it('answers the package\'s entries as {data, next_cursor}, newest first', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 100]);
        ProductCreatedActionEvent::dispatch($product);
        app(UpdateProductAction::class)->execute($product, ['name' => 'Sprocket', 'price' => 120]);
        Keen::record('invoice.paid')->on($product)->save();

        $shop = AuditEntryModel::query()->where('source', 'shop')->orderByDesc('id')->get()->all();

        expect($shop)->toHaveCount(2);

        $this->actingAs(historyReader())->getJson(shopHistory())
            ->assertOk()
            ->assertExactJson(['data' => historyPayload($shop), 'next_cursor' => null]);
    });

    it('filters by subject and action', function (): void {
        $cog = ProductModel::query()->create(['name' => 'Cog', 'price' => 100]);
        $gear = ProductModel::query()->create(['name' => 'Gear', 'price' => 5]);
        ProductCreatedActionEvent::dispatch($cog);
        app(UpdateProductAction::class)->execute($cog, ['price' => 120]);
        app(UpdateProductAction::class)->execute($gear, ['price' => 6]);

        $updated = AuditEntryModel::query()->where('action', 'product.updated')->where('subject_id', (string) $cog->id)->get()->all();

        $this->actingAs(historyReader())
            ->getJson(shopHistory(['subject_type' => ProductModel::class, 'subject_id' => $cog->id, 'action' => 'product.updated']))
            ->assertOk()
            ->assertExactJson(['data' => historyPayload($updated), 'next_cursor' => null]);
    });

    it('pages by per_page and cursor', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);

        foreach ([2, 3, 4] as $price) {
            app(UpdateProductAction::class)->execute($product, ['price' => $price]);
        }

        $entries = AuditEntryModel::query()->orderByDesc('id')->get()->all();
        $this->actingAs(historyReader());

        $first = $this->getJson(shopHistory(['per_page' => 2]))
            ->assertOk()
            ->assertJsonPath('data', historyPayload(array_slice($entries, 0, 2)));

        $cursor = $first->json('next_cursor');

        expect($cursor)->toBeString();

        $this->getJson(shopHistory(['per_page' => 2, 'cursor' => $cursor]))
            ->assertOk()
            ->assertExactJson(['data' => historyPayload(array_slice($entries, 2)), 'next_cursor' => null]);
    });

    it('answers 422 for subject_type without subject_id', function (): void {
        $this->actingAs(historyReader())
            ->getJson(shopHistory(['subject_type' => ProductModel::class]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subject_id');
    });

    it('answers 401 to a guest', function (): void {
        $this->getJson(shopHistory())->assertUnauthorized();
    });

    it('answers 401 to a guest asking for one record on a package with authorization off and no auth middleware', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);
        app(UpdateProductAction::class)->execute($product, ['price' => 2]);

        expect(app(PackageRegistry::class)->get('shop')->authorizes())->toBeFalse()
            ->and(app(PackageRegistry::class)->get('shop')->routeMiddleware())->toBe(['api']);

        $this->getJson(shopHistory(['subject_type' => ProductModel::class, 'subject_id' => $product->id]))
            ->assertUnauthorized();
    });

    it('answers 403 to a signed-in user History::allows() refuses', function (): void {
        FakePermissions::install();

        $this->actingAs(user())->getJson(shopHistory())->assertForbidden();
    });

    it('answers 403 when the package\'s rule refuses, even a reader with Keen\'s view ability', function (): void {
        Keen::authorizeHistory('shop', fn (): bool => false);

        $this->actingAs(historyReader())->getJson(shopHistory())->assertForbidden();
    });

    it('answers 200 when the package\'s rule allows a user without Keen\'s view ability', function (): void {
        FakePermissions::install();
        Keen::authorizeHistory('shop', fn (mixed $user): bool => $user !== null);

        $this->actingAs(user())->getJson(shopHistory())->assertOk()->assertExactJson(['data' => [], 'next_cursor' => null]);
    });

    it('answers 404 while the bound trail is not available, checked before auditing is', function (): void {
        app()->instance(AuditTrail::class, new NullAuditTrail);
        config()->set('shop.audit.enabled', false);

        $this->actingAs(historyReader())->getJson(shopHistory())
            ->assertNotFound()
            ->assertExactJson(['message' => 'No audit log is available.']);
    });

    it('answers 404 while the package turns its auditing off', function (): void {
        config()->set('shop.audit.enabled', false);

        $this->actingAs(historyReader())->getJson(shopHistory())
            ->assertNotFound()
            ->assertExactJson(['message' => 'Auditing is turned off for this package.']);
    });

    it('serves the route of a package whose auditing is off, answering 404', function (): void {
        expect(config('billing.audit.enabled'))->toBeFalse();

        $this->actingAs(historyReader())
            ->withoutMiddleware()
            ->getJson(route('billing.history.index'))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Auditing is turned off for this package.']);
    });
});

describe('authorization off (criterion 9b, D-010)', function (): void {
    it('refuses the whole history to a user without Keen\'s view ability while the package\'s authorization is off', function (): void {
        FakePermissions::install();

        expect(app(PackageRegistry::class)->get('shop')->authorizes())->toBeFalse()
            ->and(Keen::decidesHistory('shop'))->toBeFalse();

        $this->actingAs(user())->getJson(shopHistory())->assertForbidden();
    });

    it('refuses one record\'s history without a policy to a user who may not read the package\'s', function (): void {
        FakePermissions::install();
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);
        app(UpdateProductAction::class)->execute($product, ['price' => 2]);

        $this->actingAs(user())
            ->getJson(shopHistory(['subject_type' => ProductModel::class, 'subject_id' => $product->id]))
            ->assertForbidden();
    });

    it('serves one record\'s history without a policy to a user who may read the package\'s', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);
        app(UpdateProductAction::class)->execute($product, ['price' => 2]);

        $this->actingAs(historyReader())
            ->getJson(shopHistory(['subject_type' => ProductModel::class, 'subject_id' => $product->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'product.updated');
    });
});

describe('the switches', function (): void {
    it('serves no history route while keen.history.enabled is off', function (mixed $off): void {
        $this->rebootWith(['keen.history.enabled' => $off]);

        expect(namedRoute('shop.history.index'))->toBeNull()
            ->and(namedRoute('billing.history.index'))->toBeNull()
            ->and(namedRoute('keen.entries.index'))->not->toBeNull();
    })->with([false, 'false', '0']);

    it('serves no history route while the package\'s flag is off or not exactly true', function (mixed $flag): void {
        $this->rebootWith(['shop.keen.history.routes' => $flag]);

        expect(namedRoute('shop.history.index'))->toBeNull()
            ->and(namedRoute('billing.history.index'))->not->toBeNull();
    })->with([false, 'true', 1, null]);

    it('serves the route while only the package\'s mcp flag is off', function (): void {
        $this->rebootWith(['shop.keen.history.mcp' => false]);

        expect(namedRoute('shop.history.index'))->not->toBeNull();
    });

    it('serves no history route while the package\'s own routes are off', function (): void {
        $this->rebootWith(['shop.routes.enabled' => false]);

        expect(namedRoute('shop.history.index'))->toBeNull()
            ->and(namedRoute('billing.history.index'))->not->toBeNull();
    });

    it('serves the history routes while keen.routes.enabled is off', function (): void {
        $this->rebootWith(['keen.routes.enabled' => false]);

        expect(namedRoute('keen.entries.index'))->toBeNull()
            ->and(namedRoute('shop.history.index'))->not->toBeNull()
            ->and(namedRoute('billing.history.index'))->not->toBeNull();
    });
});
