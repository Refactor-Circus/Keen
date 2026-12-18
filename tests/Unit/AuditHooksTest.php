<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;

it('labels models of a class and its subclasses', function (): void {
    $hooks = (new AuditHooks)
        ->label(ProductModel::class, fn (ProductModel $product): string => 'Product '.$product->name)
        ->label(User::class, fn (User $user): string => 'User '.$user->getAttribute('name'));

    $user = new class extends User {};
    $user->forceFill(['name' => 'Ada']);

    expect($hooks->labelFor(new ProductModel(['name' => 'Cog'])))->toBe('Product Cog')
        ->and($hooks->labelFor($user))->toBe('User Ada')
        ->and($hooks->labelFor(new class extends Model {}))->toBeNull();
});

it('merges every snapshot hook for a model', function (): void {
    $hooks = (new AuditHooks)
        ->snapshot(ProductModel::class, fn (): array => ['parts' => ['a']])
        ->snapshot(Model::class, fn (): array => ['tenant' => 't1']);

    expect($hooks->snapshotFor(new ProductModel))->toBe(['parts' => ['a'], 'tenant' => 't1']);
});

it('takes the first subject and scope a hook names', function (): void {
    $product = new ProductModel(['name' => 'Cog']);
    $hooks = (new AuditHooks)
        ->subject(fn (): ?Model => null)
        ->subject(fn (object $event, array $models): ?Model => $models['product'] ?? null)
        ->scope(fn (): Model => $product);

    expect($hooks->subjectFor(new stdClass, ['product' => $product]))->toBe($product)
        ->and($hooks->scopeFor(new stdClass, [], null))->toBe($product);
});

it('merges context and redacted fields', function (): void {
    $hooks = (new AuditHooks)
        ->context(fn (): array => ['impersonator' => 'ada'])
        ->context(fn (): array => ['transfer' => 7])
        ->redact('secret', 'token')
        ->redact('token');

    expect($hooks->contextFor(new stdClass, null))->toBe(['impersonator' => 'ada', 'transfer' => 7])
        ->and($hooks->redacted())->toBe(['secret', 'token']);
});

it('has a null audit trail that is never available and always empty', function (): void {
    $trail = new NullAuditTrail;

    expect($trail)->toBeInstanceOf(AuditTrail::class)
        ->and($trail->available())->toBeFalse()
        ->and($trail->entries(AuditFilter::make())->isEmpty())->toBeTrue();
});

it('builds filters fluently', function (): void {
    $product = new ProductModel;
    $product->id = 5;

    $filter = AuditFilter::make()->source('shop')->subject($product)->action('product.updated')->limit(0)->cursor('c');

    expect($filter->subjectType)->toBe(ProductModel::class)
        ->and($filter->subjectId)->toBe('5')
        ->and($filter->limit)->toBe(1)
        ->and($filter->cursor)->toBe('c');
});

it('filters by scope', function (): void {
    $scope = new ProductModel;
    $scope->id = 3;

    $filter = AuditFilter::make()->scope($scope);

    expect($filter->scopeType)->toBe(ProductModel::class)
        ->and($filter->scopeId)->toBe('3');
});

it('keeps class-scoped redaction apart from the global list', function (): void {
    $hooks = (new AuditHooks)
        ->redactFor(ProductModel::class, 'name', 'email')
        ->redactFor(ProductModel::class, 'email')
        ->redactFor(User::class, 'nickname')
        ->redactEverywhere('pin');

    expect($hooks->redacted())->toBe(['pin'])
        ->and($hooks->redactedFor(ProductModel::class))->toBe(['pin', 'name', 'email'])
        ->and($hooks->redactedFor(new ProductModel))->toBe(['pin', 'name', 'email'])
        ->and($hooks->redactedFor(new class extends User {}))->toBe(['pin', 'nickname'])
        ->and($hooks->redactedFor('unknown'))->toBe(['pin']);
});

it('keeps the deprecated redact() global', function (): void {
    $hooks = (new AuditHooks)->redact('code')->redactEverywhere('code', 'pin');

    expect($hooks->redacted())->toBe(['code', 'pin'])
        ->and($hooks->redactedFor(ProductModel::class))->toBe(['code', 'pin']);
});
