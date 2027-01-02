<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Domains\Audit\Services\AuditRecorder;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Actions\UpdateProductAction;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductUpdatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductUpdatingActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductUpdatingFailedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;

function failToUpdate(ProductModel $product): void
{
    ProductModel::updating(fn () => throw new DomainException('Secret 4111 refused.'));

    expect(fn () => app(UpdateProductAction::class)->execute($product, ['name' => 'Hidden name']))
        ->toThrow(DomainException::class, 'Secret 4111 refused.');
}

it('records no failure by default', function (): void {
    failToUpdate(ProductModel::query()->create(['name' => 'Cog']));

    expect(AuditEntryModel::query()->count())->toBe(0);
});

it('records a failure with the exception\'s class, and neither its message nor the input', function (): void {
    config()->set('keen.failures', true);
    Auth::login($ada = user());
    $product = ProductModel::query()->create(['name' => 'Cog']);

    failToUpdate($product);

    $entry = AuditEntryModel::query()->sole();

    expect($entry->source)->toBe('shop')
        ->and($entry->action)->toBe('product.updating_failed')
        ->and($entry->subject_id)->toBe((string) $product->id)
        ->and($entry->actor_id)->toBe((string) $ada->id)
        ->and($entry->changes)->toBe([])
        ->and($entry->context)->toBe(['exception' => DomainException::class])
        ->and(json_encode($entry->getAttributes()))->not->toContain('4111', 'Hidden name');
});

it('records no failure of a package that turned its auditing off', function (): void {
    config()->set(['keen.failures' => true, 'shop.audit.enabled' => false]);

    failToUpdate(ProductModel::query()->create(['name' => 'Cog']));

    expect(AuditEntryModel::query()->count())->toBe(0);
});

it('forgets the snapshot of a failed action, so a later change is not measured from it', function (): void {
    $product = ProductModel::query()->create(['name' => 'Cog']);

    ProductUpdatingActionEvent::dispatch($product, []);
    ProductUpdatingFailedActionEvent::dispatch(new DomainException, $product, []);
    ProductModel::query()->whereKey($product->id)->update(['name' => 'Gear']);
    ProductUpdatingActionEvent::dispatch($product, []);
    ProductModel::query()->whereKey($product->id)->update(['name' => 'Sprocket']);
    ProductUpdatedActionEvent::dispatch($product);

    expect(AuditEntryModel::query()->sole()->changes)->toBe(['name' => ['Gear', 'Sprocket']]);
});

it('keeps the outer action\'s snapshot when another action on the record fails', function (): void {
    $product = ProductModel::query()->create(['name' => 'Cog']);

    ProductUpdatingActionEvent::dispatch($product, []);
    app(AuditRecorder::class)->failed(new class($product) implements ActionFailedEvent
    {
        public Throwable $exception;

        public function __construct(public ProductModel $product)
        {
            $this->exception = new DomainException;
        }
    });
    ProductModel::query()->whereKey($product->id)->update(['name' => 'Sprocket']);
    ProductUpdatedActionEvent::dispatch($product);

    expect(AuditEntryModel::query()->sole()->changes)->toBe(['name' => ['Cog', 'Sprocket']]);
});
