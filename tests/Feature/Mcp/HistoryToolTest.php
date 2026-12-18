<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Testing\TestListResponse;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\SearchTools;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Audit\NullAuditTrail;
use RefactorCircus\Keen\Domains\Audit\Mcp\Requests\ListHistoryMcpRequest;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Mcp\KeenServer;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Actions\UpdateProductAction;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Events\ProductCreatedActionEvent;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Domains\Product\Models\ProductModel;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\SearchShopServer;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\ShopServer;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\Tools\PingShopTool;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Mcp\Tool as KeystoneTool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\McpTools;

/*
 * A package offers `list-{key}-history-tool` by spreading
 * `Keen::historyTools()` into its MCP server's tools from `boot()`, behind
 * its `{key}.keen.history.mcp` flag. The Shop fixture does so on
 * `ShopServer` (its tools listed directly) and `SearchShopServer` (its tools
 * behind tool search); Billing opts in to its route only.
 */

/**
 * The tool names a server answers to `tools/list`.
 *
 * @param  class-string<Server>  $server
 * @return list<string>
 */
function listedTools(string $server): array
{
    /** @var TestListResponse $response */
    $response = $server::tools();

    /** @var array<int, array<string, mixed>> $items */
    $items = (fn (): array => $this->items)->call($response);

    return array_values(Arr::pluck($items, 'name'));
}

/**
 * Keen's history tool for the package, built directly.
 */
function historyTool(string $key = 'shop'): ListHistoryTool
{
    return new ListHistoryTool(app(PackageRegistry::class)->get($key));
}

/**
 * Call the Shop's history tool as a client does, with its output schema
 * checked.
 *
 * @param  array<string, mixed>  $arguments
 */
function callShopHistory(array $arguments = []): TestResponse
{
    return McpTools::call(ShopServer::class, historyTool(), $arguments);
}

/**
 * The structured content of a tool's answer.
 *
 * @return array<string, mixed>
 */
function structuredContent(TestResponse $response): array
{
    /** @var array{result: array{structuredContent: array<string, mixed>}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($response);

    return $payload['result']['structuredContent'];
}

/**
 * The Shop entries as the history tool answers each, newest first.
 *
 * @param  list<AuditEntryModel>  $entries
 * @return list<array<string, mixed>>
 */
function toolPayload(array $entries): array
{
    return array_map(fn (AuditEntryModel $entry): array => $entry->toAuditEntry()->toArray(), $entries);
}

describe('the listing', function (): void {
    it('offers list-shop-history-tool on the Shop server next to its declared tools', function (): void {
        expect(listedTools(ShopServer::class))->toBe(['ping-shop-tool', 'list-shop-history-tool']);
    });

    it('omits the tool while keen.history.enabled is off, read on each createContext()', function (mixed $off): void {
        config()->set('keen.history.enabled', $off);

        expect(listedTools(ShopServer::class))->toBe(['ping-shop-tool']);

        config()->set('keen.history.enabled', true);

        expect(listedTools(ShopServer::class))->toContain('list-shop-history-tool');
    })->with([false, 'false', '0']);

    it('omits the tool while the package\'s mcp flag is not exactly true, read on each createContext()', function (mixed $flag): void {
        config()->set('shop.keen.history.mcp', $flag);

        expect(listedTools(ShopServer::class))->toBe(['ping-shop-tool'])
            ->and(Keen::historyTools('shop'))->toBe([]);

        config()->set('shop.keen.history.mcp', true);

        expect(listedTools(ShopServer::class))->toContain('list-shop-history-tool');
    })->with([false, 'true', 1, null]);

    it('still offers the tool while the package\'s routes flag is off', function (): void {
        config()->set('shop.keen.history.routes', false);

        expect(listedTools(ShopServer::class))->toContain('list-shop-history-tool');
    });

    it('gives no tool to a package that does not opt in to it', function (): void {
        expect(Keen::historyTools('billing'))->toBe([]);
    });

    it('adds no tool to any package\'s server through McpHooks', function (): void {
        $registry = app(PackageRegistry::class);

        expect(app(McpHooks::class)->toolsFor($registry->get('shop')))->toBe([])
            ->and(app(McpHooks::class)->toolsFor($registry->get('billing')))->toBe([]);
    });

    it('appears and disappears as shop.audit.enabled flips between two calls in one process', function (): void {
        expect(listedTools(ShopServer::class))->toContain('list-shop-history-tool');

        config()->set('shop.audit.enabled', false);

        expect(Keen::audits('shop'))->toBeFalse()
            ->and(listedTools(ShopServer::class))->not->toContain('list-shop-history-tool');

        config()->set('shop.audit.enabled', true);

        expect(Keen::audits('shop'))->toBeTrue()
            ->and(listedTools(ShopServer::class))->toContain('list-shop-history-tool');
    });

    it('omits the tool while the bound trail is not available', function (): void {
        app()->instance(AuditTrail::class, new NullAuditTrail);

        expect(listedTools(ShopServer::class))->toBe(['ping-shop-tool']);
    });

    it('adds no history tool to Keen\'s own server', function (): void {
        $names = listedTools(KeenServer::class);

        expect($names)->toBe(array_map(fn (string $tool): string => app($tool)->name(), KeenServer::TOOLS))
            ->and(array_filter($names, fn (string $name): bool => str_contains($name, 'history')))->toBe([]);
    });

    it('builds a new tool for the package on every Keen::historyTools() call', function (): void {
        $first = Keen::historyTools('shop');
        $second = Keen::historyTools('shop');

        expect($first)->toHaveCount(1)
            ->and($first[0])->toBeInstanceOf(ListHistoryTool::class)
            ->and($first[0]->name())->toBe('list-shop-history-tool')
            ->and($second[0])->not->toBe($first[0]);
    });

    it('finds list-shop-history-tool through tool search on a tool-search server', function (): void {
        $search = (new SearchShopServer(new FakeTransporter))->createContext()->tools()
            ->first(fn (Tool $tool): bool => $tool instanceof SearchTools);

        expect($search)->toBeInstanceOf(SearchTools::class)
            ->and(listedTools(SearchShopServer::class))->toBe(['search_tools', 'execute_tools']);

        /** @var SearchTools $search */
        $response = SearchShopServer::tool($search, ['query' => 'history'])->assertOk();

        /** @var array{result: array{content: list<array{text: string}>}} $payload */
        $payload = (fn (): array => $this->response->toArray())->call($response);

        /** @var array{tools: list<array{name: string}>} $found */
        $found = json_decode($payload['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);

        expect(array_column($found['tools'], 'name'))->toContain('list-shop-history-tool');
    });

    it('answers the tool on a tool-search server', function (): void {
        $this->actingAs(historyReader());

        McpTools::call(SearchShopServer::class, historyTool())
            ->assertOk()
            ->assertStructuredContent(['data' => [], 'next_cursor' => null]);
    });
});

describe('the answer (criterion 14)', function (): void {
    it('answers the package\'s entries as {data, next_cursor}, newest first', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 100]);
        ProductCreatedActionEvent::dispatch($product);
        app(UpdateProductAction::class)->execute($product, ['name' => 'Sprocket', 'price' => 120]);
        Keen::record('invoice.paid')->on($product)->save();

        $shop = AuditEntryModel::query()->where('source', 'shop')->orderByDesc('id')->get()->all();

        expect($shop)->toHaveCount(2);

        $this->actingAs(historyReader());

        expect(structuredContent(callShopHistory()->assertOk()))->toBe(['data' => toolPayload($shop), 'next_cursor' => null]);
    });

    it('filters by subject and action', function (): void {
        $cog = ProductModel::query()->create(['name' => 'Cog', 'price' => 100]);
        $gear = ProductModel::query()->create(['name' => 'Gear', 'price' => 5]);
        ProductCreatedActionEvent::dispatch($cog);
        app(UpdateProductAction::class)->execute($cog, ['price' => 120]);
        app(UpdateProductAction::class)->execute($gear, ['price' => 6]);

        $updated = AuditEntryModel::query()->where('action', 'product.updated')->where('subject_id', (string) $cog->id)->get()->all();

        $this->actingAs(historyReader());

        $response = callShopHistory(['subject_type' => ProductModel::class, 'subject_id' => (string) $cog->id, 'action' => 'product.updated'])->assertOk();

        expect(structuredContent($response))->toBe(['data' => toolPayload($updated), 'next_cursor' => null]);
    });

    it('pages by per_page and cursor', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);

        foreach ([2, 3, 4] as $price) {
            app(UpdateProductAction::class)->execute($product, ['price' => $price]);
        }

        $entries = AuditEntryModel::query()->orderByDesc('id')->get()->all();
        $this->actingAs(historyReader());

        $first = structuredContent(callShopHistory(['per_page' => 2])->assertOk());

        expect($first['data'])->toBe(toolPayload(array_slice($entries, 0, 2)))
            ->and($first['next_cursor'])->toBeString();

        $second = structuredContent(callShopHistory(['per_page' => 2, 'cursor' => $first['next_cursor']])->assertOk());

        expect($second)->toBe(['data' => toolPayload(array_slice($entries, 2)), 'next_cursor' => null]);
    });

    it('refuses subject_type without subject_id', function (): void {
        $this->actingAs(historyReader());

        callShopHistory(['subject_type' => ProductModel::class])->assertHasErrors();
    });

    it('answers Unauthorized. when the package\'s rule refuses, even a reader with Keen\'s view ability', function (): void {
        Keen::authorizeHistory('shop', fn (): bool => false);
        $this->actingAs(historyReader());

        callShopHistory()->assertHasErrors(['Unauthorized.']);
    });

    it('answers when the package\'s rule allows a user without Keen\'s view ability', function (): void {
        FakePermissions::install();
        Keen::authorizeHistory('shop', fn (mixed $user): bool => $user !== null);
        $this->actingAs(user());

        callShopHistory()->assertOk()->assertStructuredContent(['data' => [], 'next_cursor' => null]);
    });

    it('answers No audit log is available. while the bound trail is not, checked before auditing is', function (): void {
        app()->instance(AuditTrail::class, new NullAuditTrail);
        config()->set('shop.audit.enabled', false);
        $this->actingAs(historyReader());

        // Not listed now, so no server reaches it: call the tool itself.
        $response = historyTool()->handle(new ListHistoryMcpRequest([]));

        expect($response)->toBeInstanceOf(Response::class);

        /** @var Response $response */
        expect($response->isError())->toBeTrue()
            ->and((string) $response->content())->toBe('No audit log is available.');
    });

    it('answers Auditing is turned off for this package. while the package turns its auditing off', function (): void {
        config()->set('shop.audit.enabled', false);
        $this->actingAs(historyReader());

        // Not listed now, so no server reaches it: call the tool itself.
        $response = historyTool()->handle(new ListHistoryMcpRequest([]));

        expect($response)->toBeInstanceOf(Response::class);

        /** @var Response $response */
        expect($response->isError())->toBeTrue()
            ->and((string) $response->content())->toBe('Auditing is turned off for this package.');
    });
});

describe('authorization off (criterion 9b, D-010)', function (): void {
    it('refuses the whole history to a user without Keen\'s view ability while the package\'s authorization is off', function (): void {
        FakePermissions::install();

        expect(app(PackageRegistry::class)->get('shop')->authorizes())->toBeFalse()
            ->and(Keen::decidesHistory('shop'))->toBeFalse();

        $this->actingAs(user());

        callShopHistory()->assertHasErrors(['Unauthorized.']);
    });

    it('answers Unauthorized. to a guest, with or without a subject', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);
        app(UpdateProductAction::class)->execute($product, ['price' => 2]);

        callShopHistory()->assertHasErrors(['Unauthorized.']);
        callShopHistory(['subject_type' => ProductModel::class, 'subject_id' => (string) $product->id])->assertHasErrors(['Unauthorized.']);
    });

    it('refuses one record\'s history without a policy to a user who may not read the package\'s', function (): void {
        FakePermissions::install();
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);
        app(UpdateProductAction::class)->execute($product, ['price' => 2]);
        $this->actingAs(user());

        callShopHistory(['subject_type' => ProductModel::class, 'subject_id' => (string) $product->id])->assertHasErrors(['Unauthorized.']);
    });

    it('serves one record\'s history without a policy to a user who may read the package\'s', function (): void {
        $product = ProductModel::query()->create(['name' => 'Cog', 'price' => 1]);
        app(UpdateProductAction::class)->execute($product, ['price' => 2]);
        $this->actingAs(historyReader());

        $response = callShopHistory(['subject_type' => ProductModel::class, 'subject_id' => (string) $product->id])->assertOk();

        /** @var list<array<string, mixed>> $data */
        $data = structuredContent($response)['data'];

        expect($data)->toHaveCount(1)
            ->and($data[0]['action'])->toBe('product.updated');
    });
});

describe('the tool (criterion 15)', function (): void {
    it('is named for the package', function (): void {
        expect(historyTool()->name())->toBe('list-shop-history-tool')
            ->and(historyTool('billing')->name())->toBe('list-billing-history-tool');
    });

    it('describes the package\'s history by its label', function (): void {
        expect(historyTool()->description())->toBe("List Shop's audit history, newest first: who did what, through which surface, and which fields changed. Pass subject_type and subject_id for one record's history. Cursor paginated.");

        ShopServer::tool(historyTool())->assertDescription("List Shop's audit history, newest first: who did what, through which surface, and which fields changed. Pass subject_type and subject_id for one record's history. Cursor paginated.");
    });

    it('takes subject_type, subject_id, action and the history\'s pagination', function (): void {
        /** @var array{inputSchema: array{properties: array<string, array<string, mixed>>}} $schema */
        $schema = historyTool()->toArray();
        $pagination = array_keys(History::rules());

        expect(array_keys($schema['inputSchema']['properties']))->toBe(['subject_type', 'subject_id', 'action', ...array_slice($pagination, 3)])
            ->and(array_slice($pagination, 3))->toBe(['per_page', 'cursor'])
            ->and($schema['inputSchema']['properties']['subject_type']['type'])->toBe('string')
            ->and($schema['inputSchema']['properties']['subject_id']['type'])->toBe('string')
            ->and($schema['inputSchema']['properties']['action']['type'])->toBe('string')
            ->and($schema['inputSchema']['properties']['per_page']['type'])->toBe('integer')
            ->and($schema['inputSchema']['properties']['cursor']['type'])->toBe('string');
    });

    it('declares {data, next_cursor} as its output schema', function (): void {
        /** @var array{outputSchema: array<string, mixed>} $tool */
        $tool = historyTool()->toArray();
        $schema = $tool['outputSchema'];

        /** @var array{type: string, properties: array<string, mixed>, required: list<string>} $item */
        $item = data_get($schema, 'properties.data.items');

        expect(data_get($schema, 'required'))->toEqualCanonicalizing(['data', 'next_cursor'])
            ->and(data_get($schema, 'properties.data.type'))->toBe('array')
            ->and(data_get($schema, 'properties.next_cursor.type'))->toEqualCanonicalizing(['string', 'null'])
            ->and($item['type'])->toBe('object')
            ->and(array_keys($item['properties']))->toBe(['id', 'source', 'action', 'surface', 'actor', 'subject', 'changes', 'context', 'created_at'])
            ->and($item['required'])->toEqualCanonicalizing(['id', 'source', 'action', 'surface', 'actor', 'subject', 'changes', 'context', 'created_at'])
            ->and(data_get($item, 'properties.id.type'))->toEqualCanonicalizing(['integer', 'string'])
            ->and(data_get($item, 'properties.source.type'))->toBe('string')
            ->and(data_get($item, 'properties.action.type'))->toBe('string')
            ->and(data_get($item, 'properties.surface.type'))->toBe('string')
            ->and(data_get($item, 'properties.actor.type'))->toEqualCanonicalizing(['object', 'null'])
            ->and(array_keys((array) data_get($item, 'properties.actor.properties')))->toBe(['id', 'label'])
            ->and(data_get($item, 'properties.subject.type'))->toEqualCanonicalizing(['object', 'null'])
            ->and(array_keys((array) data_get($item, 'properties.subject.properties')))->toBe(['type', 'id', 'label'])
            ->and(data_get($item, 'properties.changes.type'))->toBe('object')
            ->and(data_get($item, 'properties.context.type'))->toBe('object')
            ->and(data_get($item, 'properties.created_at.type'))->toBe('string');
    });

    it('takes its description from an McpHooks callback answering for the history\'s package, and changes no other tool', function (): void {
        /** @var list<KeystoneTool> $others */
        $others = [historyTool('billing'), app(PingShopTool::class), ...array_map(fn (string $class): KeystoneTool => app($class), KeenServer::TOOLS)];
        $declared = array_map(fn (KeystoneTool $tool): string => $tool->description(), $others);
        $asked = [];

        app(McpHooks::class)->description(function (KeystoneTool $tool, Package $package) use (&$asked): ?string {
            $asked[$tool->name()] = $package->key;

            return $package->key === 'shop' && $tool instanceof ListHistoryTool ? 'The Shop\'s history, as published.' : null;
        });

        expect(historyTool()->description())->toBe('The Shop\'s history, as published.')
            ->and($asked['list-shop-history-tool'])->toBe('shop')
            ->and(array_map(fn (KeystoneTool $tool): string => $tool->description(), $others))->toBe($declared)
            ->and($declared[0])->toBe("List Billing's audit history, newest first: who did what, through which surface, and which fields changed. Pass subject_type and subject_id for one record's history. Cursor paginated.")
            ->and($asked['list-billing-history-tool'])->toBe('billing')
            ->and($asked['list-audit-entries-tool'])->toBe('keen');

        ShopServer::tool(historyTool())->assertDescription('The Shop\'s history, as published.');
    });
});
