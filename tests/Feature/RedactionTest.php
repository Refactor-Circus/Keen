<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Domains\Audit\Actions\RecordAuditEventAction;
use RefactorCircus\Keen\Domains\Audit\Data\RecordAuditEventData;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Host\OrganizationModel;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Actions\UpdateProductAction;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;

it('redacts a field only in entries about the model it was registered for', function (): void {
    app(AuditHooks::class)->redactFor(ProductModel::class, 'name');
    $product = ProductModel::query()->create(['name' => 'Cog', 'slug' => 'cog']);
    $organization = OrganizationModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    app(UpdateProductAction::class)->execute($product, ['name' => 'Sprocket']);
    Keen::record('organization.renamed')->on($organization)->changes(['name' => ['Acme', 'Acme Ltd']])->with(['name' => 'Acme Ltd'])->save();

    [$productEntry, $organizationEntry] = AuditEntryModel::query()->oldest('id')->get()->all();

    expect($productEntry->changes)->toBe(['name' => ['[redacted]', '[redacted]']])
        ->and($organizationEntry->changes)->toBe(['name' => ['Acme', 'Acme Ltd']])
        ->and($organizationEntry->context)->toBe(['name' => 'Acme Ltd']);
});

it('redacts a scoped field in the context of an entry about the model', function (): void {
    app(AuditHooks::class)->redactFor(ProductModel::class, 'email');
    $product = ProductModel::query()->create(['name' => 'Cog', 'slug' => 'cog']);

    $entry = Keen::record('product.shared')->on($product)->with(['email' => 'ada@example.com', 'channel' => 'mail'])->save();

    expect($entry->context)->toBe(['email' => '[redacted]', 'channel' => 'mail']);
});

it('redacts by a subject type given as a class or a morph alias', function (): void {
    app(AuditHooks::class)->redactFor(OrganizationModel::class, 'name');
    Relation::morphMap(['organization' => OrganizationModel::class]);

    try {
        foreach ([OrganizationModel::class, 'organization', 'invoice'] as $type) {
            app(RecordAuditEventAction::class)->execute(new RecordAuditEventData(
                action: 'organization.renamed',
                subjectType: $type,
                subjectId: '1',
                changes: ['name' => ['Acme', 'Acme Ltd']],
            ));
        }
    } finally {
        Relation::morphMap([], false);
    }

    expect(AuditEntryModel::query()->oldest('id')->pluck('changes')->all())->toBe([
        ['name' => ['[redacted]', '[redacted]']],
        ['name' => ['[redacted]', '[redacted]']],
        ['name' => ['Acme', 'Acme Ltd']],
    ]);
});

it('redacts a field everywhere only when asked to, and through the deprecated redact()', function (): void {
    app(AuditHooks::class)->redactEverywhere('pin')->redact('code');
    $organization = OrganizationModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    $withSubject = Keen::record('member.verified')->on($organization)->with(['pin' => '1234', 'code' => 'x'])->save();
    $without = Keen::record('member.verified')->with(['pin' => '1234', 'code' => 'x'])->save();

    expect($withSubject->context)->toBe(['pin' => '[redacted]', 'code' => '[redacted]'])
        ->and($without->context)->toBe(['pin' => '[redacted]', 'code' => '[redacted]']);
});

it('redacts a dotted path from the root only, and a plain name at any depth', function (): void {
    app(AuditHooks::class)->redactEverywhere('meta.email', 'ssn');

    $entry = Keen::record('member.invited')
        ->with(['meta' => ['email' => 'ada@example.com'], 'sender' => ['email' => 'ops@example.com', 'id' => ['ssn' => '123']]])
        ->changes(['meta' => [['email' => 'a@example.com'], ['email' => 'b@example.com']]])
        ->save();

    expect($entry->context)->toBe(['meta' => ['email' => '[redacted]'], 'sender' => ['email' => 'ops@example.com', 'id' => ['ssn' => '[redacted]']]])
        ->and($entry->changes)->toBe(['meta' => [['email' => '[redacted]'], ['email' => '[redacted]']]]);
});

it('tracks a scoped dotted path in a model snapshot by hash, so the change still shows', function (): void {
    app(AuditHooks::class)
        ->snapshot(ProductModel::class, fn (ProductModel $product): array => ['owner' => ['email' => $product->name.'@example.com', 'team' => 'ops']])
        ->redactFor(ProductModel::class, 'owner.email');
    $product = ProductModel::query()->create(['name' => 'cog', 'slug' => 'cog']);

    app(UpdateProductAction::class)->execute($product, ['name' => 'gear']);

    expect(AuditEntryModel::query()->sole()->changes)->toBe([
        'name' => ['cog', 'gear'],
        'owner' => [['email' => '[redacted]', 'team' => 'ops'], ['email' => '[redacted]', 'team' => 'ops']],
    ]);
});

it('reads keen.redact list entries as global and class keys as scoped', function (): void {
    config(['keen.redact' => ['pin', ProductModel::class => ['name']]]);
    $product = ProductModel::query()->create(['name' => 'Cog', 'slug' => 'cog']);
    $organization = OrganizationModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    $productEntry = Keen::record('product.noted')->on($product)->with(['name' => 'Cog', 'pin' => '1'])->save();
    $organizationEntry = Keen::record('organization.noted')->on($organization)->with(['name' => 'Acme', 'pin' => '1'])->save();

    expect($productEntry->context)->toBe(['name' => '[redacted]', 'pin' => '[redacted]'])
        ->and($organizationEntry->context)->toBe(['name' => 'Acme', 'pin' => '[redacted]']);
});
