<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\HistoryRules;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Domains\Audit\Services\KeenAuditTrail;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductCreatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;

it('reads the audit trail through Keen\'s own', function (): void {
    expect(app(AuditTrail::class))->toBeInstanceOf(KeenAuditTrail::class)
        ->and(app(AuditTrail::class))->toBe(app(AuditTrail::class));
});

it('shares one instance of the hooks, the history rules and Keen', function (string $class): void {
    expect(app()->isShared($class))->toBeTrue()
        ->and(app($class))->toBe(app($class));
})->with([AuditHooks::class, HistoryRules::class, Keen::class]);

it('records with the label hooks a provider registers from boot()', function (): void {
    app()->register(new class(app()) extends ServiceProvider
    {
        public function boot(): void
        {
            $this->app->make(AuditHooks::class)->label(ProductModel::class, fn (ProductModel $product): string => 'Hooked '.$product->name);
        }
    });

    ProductCreatedActionEvent::dispatch(ProductModel::query()->create(['name' => 'Cog']));

    expect(AuditEntryModel::query()->sole()->subject_label)->toBe('Hooked Cog');
});

it('leaves the null audit trail unbound', function (): void {
    expect(app()->bound(NullAuditTrail::class))->toBeFalse()
        ->and(app(AuditTrail::class))->not->toBeInstanceOf(NullAuditTrail::class);
});
