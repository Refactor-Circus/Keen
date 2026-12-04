<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

uses(RebootsWithConfig::class);

/**
 * @return list<string>
 */
function routeMiddleware(string $name): array
{
    /** @var list<string> $middleware */
    $middleware = Route::getRoutes()->getByName($name)?->middleware() ?? [];

    return $middleware;
}

it('guards the json api with passport\'s auth:api by default', function (): void {
    expect(config('keen.routes.middleware'))->toBe(['api', 'auth:api'])
        ->and(config('keen.mcp.web.middleware'))->toBe(['api', 'auth:api']);

    foreach (['keen.entries.index', 'keen.entries.store', 'keen.entries.show', 'keen.packages.index'] as $name) {
        expect(routeMiddleware($name))->toBe(['api', 'auth:api']);
    }
});

it('answers guests 401 even with authorization off', function (): void {
    expect(config('keen.authorization'))->toBeFalse();

    $this->getJson('/api/keen/entries')->assertUnauthorized();
    $this->postJson('/api/keen/entries', ['action' => 'invoice.void'])->assertUnauthorized();
    $this->getJson('/api/keen/packages')->assertUnauthorized();
});

it('lets a user signed in to the api guard through', function (): void {
    $this->actingAs(user(), 'api')->getJson('/api/keen/entries')->assertOk();
});

it('guards the mcp route with auth:api once it is on', function (): void {
    $this->rebootWith(['keen.mcp.web.enabled' => true]);

    $this->postJson('/mcp/keen', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
});

it('keeps another guard set in keen.routes.middleware', function (): void {
    $this->rebootWith(['keen.routes.middleware' => ['api', 'auth:web']]);

    expect(routeMiddleware('keen.entries.index'))->toBe(['api', 'auth:web']);

    $this->getJson('/api/keen/entries')->assertUnauthorized();
    $this->actingAs(user(), 'web')->getJson('/api/keen/entries')->assertOk();
});
