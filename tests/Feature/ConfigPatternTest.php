<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Registrar;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\RecordAuditEventTool;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\ConfigShape;
use RefactorCircus\Keystone\Testing\FakePermissions;

uses(RebootsWithConfig::class);

it('follows the suite config pattern', function (): void {
    ConfigShape::assertFollowsSuitePattern('keen', dirname(__DIR__, 2).'/config/keen.php');
});

it('keeps recording on and its abilities alongside the shared sections', function (): void {
    expect(config('keen.enabled'))->toBeTrue()
        ->and(config('keen.abilities.view'))->toBe('keen.entries.view');
});

it('turns authorization on by default', function (): void {
    FakePermissions::install();
    $ada = user();
    $theirs = Keen::record('note.theirs')->by(user('Grace Hopper'))->save();

    expect(config('keen.authorization.enabled'))->toBeTrue()
        ->and(app(PackageRegistry::class)->get('keen')->authorizes())->toBeTrue();

    $this->actingAs($ada);

    $this->getJson("/api/keen/entries/{$theirs->id}")->assertForbidden();
    $this->postJson('/api/keen/entries', ['action' => 'invoice.void'])->assertForbidden();
    mcpTool(RecordAuditEventTool::class, ['action' => 'invoice.void'])->assertHasErrors();

    expect(AuditEntryModel::query()->count())->toBe(1);
});

it('lets every signed-in caller through with authorization off', function (): void {
    config()->set('keen.authorization.enabled', false);
    FakePermissions::install();
    $theirs = Keen::record('note.theirs')->by(user('Grace Hopper'))->save();

    $this->actingAs(user());

    $this->getJson('/api/keen/entries')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/keen/entries/{$theirs->id}")->assertOk();
    $this->postJson('/api/keen/entries', ['action' => 'invoice.void'])->assertCreated();
});

it('still authenticates with authorization off', function (): void {
    config()->set('keen.authorization.enabled', false);

    $this->getJson('/api/keen/entries')->assertUnauthorized();
});

it('reads a plain bool authorization from a config published before v2.1', function (bool $value): void {
    config()->set('keen.authorization', $value);

    expect(app(PackageRegistry::class)->get('keen')->authorizes())->toBe($value);
})->with([true, false]);

it('serves the routes and web mcp by default, and no local mcp outside APP_ENV=local', function (): void {
    expect(app('router')->getRoutes()->getByName('keen.entries.index'))->not->toBeNull()
        ->and(app(Registrar::class)->getWebServer('mcp/keen'))->not->toBeNull()
        ->and(app()->environment('local'))->toBeFalse()
        ->and(app(Registrar::class)->getLocalServer('keen'))->toBeNull();
});

it('serves local mcp while APP_ENV is local', function (): void {
    $previous = [$_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null];
    $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'local';

    try {
        $this->rebootWith([]);
    } finally {
        [$_ENV['APP_ENV'], $_SERVER['APP_ENV']] = $previous;

        if ($previous[0] === null) {
            unset($_ENV['APP_ENV']);
        }

        if ($previous[1] === null) {
            unset($_SERVER['APP_ENV']);
        }
    }

    expect(config('keen.mcp.local.enabled'))->toBeTrue()
        ->and(app(Registrar::class)->getLocalServer('keen'))->not->toBeNull();
});

it('turns the routes and web mcp off by their switches', function (): void {
    $this->rebootWith(['keen.routes.enabled' => false, 'keen.mcp.web.enabled' => false]);

    expect(app('router')->getRoutes()->getByName('keen.entries.index'))->toBeNull()
        ->and(app(Registrar::class)->getWebServer('mcp/keen'))->toBeNull();
});
