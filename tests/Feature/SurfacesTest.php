<?php

declare(strict_types=1);

use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditEntry;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListAuditEntriesTool;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\RecordAuditEventTool;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ShowAuditEntryTool;
use RefactorCircus\Keen\Domains\Audit\Services\KeenAuditTrail;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductCreatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keystone\Packages\PackageRegistry;

it('lists, shows and records entries over the json api', function (): void {
    config()->set('keen.authorization.enabled', false);
    $entry = Keen::record('invoice.paid')->with(['amount' => 1])->save();

    $this->actingAs(user());

    $this->getJson('/api/keen/entries?source=app')
        ->assertOk()
        ->assertJsonPath('data.0.action', 'invoice.paid');

    $this->getJson("/api/keen/entries/{$entry->id}")
        ->assertOk()
        ->assertJsonPath('data.context.amount', 1)
        ->assertJsonPath('data.hash', $entry->hash);

    $this->postJson('/api/keen/entries', ['action' => 'invoice.void', 'subject_label' => 'INV-1'])
        ->assertCreated()
        ->assertJsonPath('data.source', 'app')
        ->assertJsonPath('data.subject.label', 'INV-1');

    $this->postJson('/api/keen/entries', ['action' => 'Not Dotted'])->assertUnprocessable();

    $this->getJson('/api/keen/entries/999')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
});

it('pages the mcp listing by cursor', function (): void {
    config()->set('keen.authorization.enabled', false);
    Keen::record('invoice.paid')->save();
    Keen::record('invoice.sent')->save();

    $first = mcpTool(ListAuditEntriesTool::class, ['per_page' => 1])->assertOk()->assertSee('invoice.sent');
    /** @var array{result: array{structuredContent: array{meta: array{next_cursor: string}}}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($first);

    mcpTool(ListAuditEntriesTool::class, ['per_page' => 1, 'cursor' => $payload['result']['structuredContent']['meta']['next_cursor']])
        ->assertOk()
        ->assertSee('invoice.paid')
        ->assertDontSee('invoice.sent');
});

it('offers the same over mcp', function (): void {
    config()->set('keen.authorization.enabled', false);
    $entry = Keen::record('invoice.paid')->save();

    mcpTool(ListAuditEntriesTool::class, ['action' => 'invoice.'])->assertOk()->assertSee('invoice.paid');
    mcpTool(ShowAuditEntryTool::class, ['id' => $entry->id])->assertOk()->assertSee($entry->hash);
    mcpTool(RecordAuditEventTool::class, ['action' => 'invoice.void', 'changes' => ['status' => ['open', 'void']]])->assertOk()->assertSee('invoice.void');
});

it('lets people who may not read the whole log read their own entries', function (): void {
    config()->set('keen.authorization.enabled', true);
    $ada = user();
    $grace = user('Grace Hopper');

    Keen::record('note.mine')->by($ada)->save();
    $theirs = Keen::record('note.theirs')->by($grace)->save();

    $this->actingAs($ada)->getJson('/api/keen/entries')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.action', 'note.mine')
        ->assertJsonMissingPath('data.0.ip');

    $this->actingAs($ada)->getJson("/api/keen/entries/{$theirs->id}")->assertForbidden();
});

it('answers guests 401 once authorization is on', function (): void {
    config()->set('keen.authorization.enabled', true);

    $this->getJson('/api/keen/entries')->assertUnauthorized();
});

it('reads every package\'s history through the trail', function (): void {
    expect(app(AuditTrail::class))->toBeInstanceOf(KeenAuditTrail::class);

    $product = ProductModel::query()->create(['name' => 'Cog']);
    ProductCreatedActionEvent::dispatch($product);
    Keen::record('invoice.paid')->save();

    $page = app(History::class)->page(app(PackageRegistry::class)->get('shop'), [
        'subject_type' => ProductModel::class,
        'subject_id' => (string) $product->id,
    ]);

    expect($page->toArray())->toMatchArray(['next_cursor' => null])
        ->and(array_map(fn (AuditEntry $entry): array => [$entry->action, $entry->source], $page->entries))
        ->toBe([['product.created', 'shop']]);
});

it('reads the trail by scope', function (): void {
    $org = ProductModel::query()->create(['name' => 'Acme']);
    Keen::record('note.in')->in($org)->save();
    Keen::record('note.out')->save();

    $page = app(AuditTrail::class)->entries(AuditFilter::make()->scope($org));

    expect(array_map(fn ($entry) => $entry->action, $page->entries))->toBe(['note.in']);
});
