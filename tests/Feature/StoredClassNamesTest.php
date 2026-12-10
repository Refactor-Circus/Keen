<?php

declare(strict_types=1);

use Illuminate\Pagination\Cursor;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditEntry;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Contracts\UnauditedActionEvent;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Actions\UpdateProductAction;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductCreatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/*
 * Criterion 25: moving the audit seams from Keystone to Keen needs no data
 * upgrade, because no stored column and no pagination cursor names one of
 * the moved classes, under either namespace.
 */

/**
 * Every moved class under its Keen name and its Keystone 2.x name, plus the
 * Keystone namespace it left. The Keystone names are derived, so this file
 * names none of them (tests/ArchTest.php scans for them).
 *
 * @return list<string>
 */
function movedClassNames(): array
{
    $keen = [
        AuditHooks::class,
        NullAuditTrail::class,
        History::class,
        AuditTrail::class,
        Auditable::class,
        AuditEntry::class,
        AuditFilter::class,
        AuditPage::class,
        UnauditedActionEvent::class,
    ];

    $keystone = array_map(fn (string $class): string => 'RefactorCircus\\Keystone\\'.substr($class, strlen('RefactorCircus\\Keen\\')), $keen);
    $namespace = (new ReflectionClass(AuditHooks::class))->getNamespaceName();

    return [...$keen, ...$keystone, 'RefactorCircus\\Keystone\\'.substr($namespace, strlen('RefactorCircus\\Keen\\'))];
}

/**
 * The moved names a stored value holds, written plainly or JSON-escaped.
 *
 * @return list<string>
 */
function movedNamesIn(string $value): array
{
    return array_values(array_filter(
        movedClassNames(),
        fn (string $name): bool => str_contains($value, $name) || str_contains($value, trim((string) json_encode($name), '"')),
    ));
}

it('derives the keystone names it looks for', function (): void {
    expect(movedClassNames())->toContain('RefactorCircus\\Keystone\\'.'Audit', 'RefactorCircus\\Keystone\\'.'Contracts\\UnauditedActionEvent')
        ->and(movedNamesIn('{"type":"RefactorCircus\\\\Keen\\\\Audit\\\\History"}'))->toContain(History::class);
});

it('stores no moved class name in any audit entry column', function (): void {
    $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 100]);

    app(AuditHooks::class)
        ->snapshot(ProductModel::class, fn (ProductModel $model): array => ['band' => $model->price > 100 ? 'high' : 'low'])
        ->context(fn (): array => ['via' => 'hook']);

    ProductCreatedActionEvent::dispatch($product);
    app(UpdateProductAction::class)->execute($product, ['name' => 'Sprocket', 'price' => 120]);

    event(new class($product) implements ActionFinishedEvent, Auditable
    {
        public function __construct(public ProductModel $product) {}

        public function auditSubject(): ProductModel
        {
            return $this->product;
        }

        /**
         * @return array<string, mixed>
         */
        public function auditContext(): array
        {
            return ['reason' => 'stock count'];
        }
    });

    $rows = AuditEntryModel::query()->toBase()->get();
    $found = [];

    foreach ($rows as $row) {
        foreach ((array) $row as $column => $value) {
            foreach (is_scalar($value) ? movedNamesIn((string) $value) : [] as $name) {
                $found[] = "{$column}: {$name}";
            }
        }
    }

    expect($rows)->toHaveCount(3)
        ->and($found)->toBe([]);
});

it('hands out no cursor that names a moved class', function (): void {
    $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);

    foreach ([2, 3, 4] as $price) {
        app(UpdateProductAction::class)->execute($product, ['price' => $price]);
    }

    $cursor = $this->actingAs(historyReader())
        ->getJson(route('shop.history.index', ['per_page' => 1, 'subject_type' => ProductModel::class, 'subject_id' => $product->id]))
        ->assertOk()
        ->json('next_cursor');

    expect($cursor)->toBeString();

    $decoded = (string) base64_decode(strtr((string) $cursor, '-_', '+/'), true);

    expect(Cursor::fromEncoded($cursor))->toBeInstanceOf(Cursor::class)
        ->and($decoded)->not->toBe('')
        ->and(movedNamesIn($decoded))->toBe([]);
});
