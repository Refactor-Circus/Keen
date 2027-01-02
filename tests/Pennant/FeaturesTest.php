<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

it('defines the history flags of each package that serves its history', function (): void {
    expect(Feature::defined())->toContain('keen.cortex', 'keen.api', 'keen.mcp', 'billing.history.api', 'billing.history.mcp', 'shop.history.mcp')
        ->not->toContain('keen.history.api');
});

it('serves a package history tool to the one user whose flag is on', function (): void {
    $user = user();
    Feature::for(null)->deactivate('shop.history.mcp');
    Feature::for($user)->activate('shop.history.mcp');

    expect(Keen::historyTools('shop'))->toBe([]);

    $this->actingAs($user);

    expect(Keen::historyTools('shop'))->toHaveCount(1);
});

it('answers 404 on a package history route while its flag is off', function (): void {
    config()->set('billing.authorization.enabled', false);
    $this->actingAs(user());

    Feature::for(null)->deactivate('billing.history.api');

    $this->getJson(route('billing.history.index'))->assertNotFound()->assertJsonPath('message', 'Not found.');

    $route = Route::getRoutes()->getByName('billing.history.index');
    expect($route?->gatherMiddleware())->toContain(...app(Features::class)->middleware('billing.history.api'));
});

it('keeps the host kill switch above the flags', function (): void {
    Feature::for(null)->activate(['shop.history.api', 'shop.history.mcp']);
    config()->set('keen.history.enabled', false);

    expect(Keen::servesHistory('shop', 'routes'))->toBeFalse()
        ->and(Keen::servesHistory('shop', 'mcp'))->toBeFalse();
});

it('leaves the config in charge of a package that declares no history feature', function (bool $served): void {
    config()->set('ledger.keen.history', ['routes' => $served, 'mcp' => $served]);
    app(PackageRegistry::class)->register(Package::make('ledger', 'Ledger'));
    app(Features::class)->defineAll();

    Route::name('ledger.')->group(fn () => Keen::historyRoutes('ledger'));
    Route::getRoutes()->refreshNameLookups();

    expect(Feature::defined())->not->toContain('ledger.history.api', 'ledger.history.mcp')
        ->and(Keen::servesHistory('ledger', 'routes'))->toBe($served)
        ->and(Keen::servesHistory('ledger', 'mcp'))->toBe($served)
        ->and(Route::has('ledger.history.index'))->toBe($served);
})->with([true, false]);
