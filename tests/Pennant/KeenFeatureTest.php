<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Feature;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductCreatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductUpdatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductUpdatingActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keystone\Packages\PackageRegistry;

beforeEach(function (): void {
    app(PackageRegistry::class)->get('shop')->feature('keen', config: 'audit.enabled', default: true, everyone: true);
});

it('follows the package flag, whatever the config says later', function (): void {
    expect(Keen::audits('shop'))->toBeTrue();

    Feature::for(null)->deactivate('shop.keen');
    config()->set('shop.audit.enabled', true);

    expect(Keen::audits('shop'))->toBeFalse();

    Feature::for(null)->activate('shop.keen');
    config()->set('shop.audit.enabled', false);

    expect(Keen::audits('shop'))->toBeTrue();
});

it('starts the flag at the config switch', function (): void {
    config()->set('shop.audit.enabled', false);

    expect(Keen::audits('shop'))->toBeFalse();
});

it('records the package only while its flag is on', function (): void {
    Feature::for(null)->deactivate('shop.keen');
    ProductCreatedActionEvent::dispatch(ProductModel::query()->create(['name' => 'Cog']));

    expect(AuditEntryModel::query()->count())->toBe(0);

    Feature::for(null)->activate('shop.keen');
    ProductCreatedActionEvent::dispatch(ProductModel::query()->create(['name' => 'Cog']));

    expect(AuditEntryModel::query()->count())->toBe(1);
});

it('still records the action that turns the audit off', function (): void {
    $product = ProductModel::query()->create(['name' => 'Cog']);

    ProductUpdatingActionEvent::dispatch($product, []);
    Feature::for(null)->deactivate('shop.keen');
    ProductUpdatedActionEvent::dispatch($product);

    expect(AuditEntryModel::query()->count())->toBe(1);

    ProductUpdatingActionEvent::dispatch($product, []);
    ProductUpdatedActionEvent::dispatch($product);

    expect(AuditEntryModel::query()->count())->toBe(1);
});

it('lets a provider wire up the audit while the flag is off, without a query', function (): void {
    Feature::for(null)->deactivate('shop.keen');
    $queries = 0;
    Event::listen(QueryExecuted::class, function () use (&$queries): void {
        $queries++;
    });

    expect(Keen::mayAudit('shop'))->toBeTrue()
        ->and($queries)->toBe(0);

    app()->instance(AuditTrail::class, new NullAuditTrail);

    expect(Keen::mayAudit('shop'))->toBeFalse();
});
