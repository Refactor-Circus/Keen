<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListAuditEntriesTool;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\RecordAuditEventTool;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ShowAuditEntryTool;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Domains\Audit\Policies\AuditEntryPolicy;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Keen\Tests\Fixtures\Policies\ReadOnlyAuditPolicy;
use RefactorCircus\Keystone\Testing\FakePermissions;

it('registers the policies from the config', function (): void {
    expect(Gate::getPolicyFor(AuditEntryModel::class))->toBeInstanceOf(AuditEntryPolicy::class);
});

it('uses a policy swapped in the config', function (): void {
    config()->set('keen.authorization.enabled', true);
    config()->set('keen.policies.'.AuditEntryModel::class, ReadOnlyAuditPolicy::class);

    // Register the policies again, as the provider does on boot.
    (fn () => $this->registerPolicies())->call(app()->getProvider(KeenServiceProvider::class));

    $this->actingAs(user());

    expect(Gate::getPolicyFor(AuditEntryModel::class))->toBeInstanceOf(ReadOnlyAuditPolicy::class);

    $this->getJson('/api/keen/entries')->assertOk();
    $this->postJson('/api/keen/entries', ['action' => 'invoice.void'])->assertForbidden();
    mcpTool(RecordAuditEventTool::class, ['action' => 'invoice.void'])->assertHasErrors();

    expect(AuditEntryModel::query()->count())->toBe(0);
});

describe('the bundled policy', function (): void {
    beforeEach(function (): void {
        config()->set('keen.authorization.enabled', true);
    });

    it('lets nobody read the whole log, see personal data or record without an ability', function (): void {
        FakePermissions::install();
        $ada = user();
        $entry = Keen::record('note.theirs')->by(user('Grace Hopper'))->save();

        expect(Gate::forUser($ada)->allows('viewAny', AuditEntryModel::class))->toBeFalse()
            ->and(Gate::forUser($ada)->allows('view', $entry))->toBeFalse()
            ->and(Gate::forUser($ada)->allows('viewPersonalData', $entry))->toBeFalse()
            ->and(Gate::forUser($ada)->allows('create', AuditEntryModel::class))->toBeFalse();
    });

    it('lets keen.entries.view read the whole log', function (): void {
        $ada = user();
        FakePermissions::install()->grant($ada, 'keen.entries.view');
        $entry = Keen::record('note.theirs')->by(user('Grace Hopper'))->save();

        expect(Gate::forUser($ada)->allows('viewAny', AuditEntryModel::class))->toBeTrue()
            ->and(Gate::forUser($ada)->allows('view', $entry))->toBeTrue()
            ->and(Gate::forUser($ada)->allows('viewPersonalData', $entry))->toBeFalse();

        $this->actingAs($ada)->getJson('/api/keen/entries')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'note.theirs')
            ->assertJsonMissingPath('data.0.ip');
        $this->actingAs($ada)->getJson("/api/keen/entries/{$entry->id}")->assertOk();
        mcpTool(ListAuditEntriesTool::class)->assertOk()->assertSee('note.theirs');
        mcpTool(ShowAuditEntryTool::class, ['id' => $entry->id])->assertOk()->assertSee($entry->hash);
    });

    it('shows ip addresses and user agents only with keen.entries.view-personal-data', function (): void {
        $ada = user();
        FakePermissions::install()->grant($ada, 'keen.entries.view')->grant($ada, 'keen.entries.view-personal-data');
        $entry = Keen::record('note.theirs')->by(user('Grace Hopper'))->save();

        expect(Gate::forUser($ada)->allows('viewPersonalData', $entry))->toBeTrue();

        $this->actingAs($ada)->getJson("/api/keen/entries/{$entry->id}")->assertOk()->assertJsonPath('data.ip', $entry->ip);
    });

    it('lets keen.entries.record record events over the api and mcp', function (): void {
        $ada = user();
        $grace = user('Grace Hopper');
        FakePermissions::install()->grant($ada, 'keen.entries.record');

        $this->actingAs($grace)->postJson('/api/keen/entries', ['action' => 'invoice.void'])->assertForbidden();
        mcpTool(RecordAuditEventTool::class, ['action' => 'invoice.void'])->assertHasErrors();

        $this->actingAs($ada)->postJson('/api/keen/entries', ['action' => 'invoice.void'])->assertCreated();
        mcpTool(RecordAuditEventTool::class, ['action' => 'invoice.paid'])->assertOk();

        expect(AuditEntryModel::query()->orderBy('id')->pluck('action')->all())->toBe(['invoice.void', 'invoice.paid']);
    });

    it('still lets people read the entries they made or that are about them', function (): void {
        FakePermissions::install();
        $ada = user();
        $mine = Keen::record('note.mine')->by($ada)->save();
        $aboutMe = Keen::record('note.about')->by(user('Grace Hopper'))->on($ada)->save();

        expect(Gate::forUser($ada)->allows('view', $mine))->toBeTrue()
            ->and(Gate::forUser($ada)->allows('view', $aboutMe))->toBeTrue()
            ->and(Gate::forUser($ada)->allows('viewPersonalData', $mine))->toBeFalse();
    });

    it('lets the gate\'s per-source history ability read that source\'s entries', function (): void {
        FakePermissions::install();
        Gate::define('viewAuditLog', fn (User $user, ?string $source = null): bool => $source === 'shop');
        $ada = user();
        $shop = Keen::record('product.created')->source('shop')->by(user('Grace Hopper'))->save();
        $app = Keen::record('note.theirs')->by(user('Alan Turing'))->save();

        expect(Gate::forUser($ada)->allows('view', $shop))->toBeTrue()
            ->and(Gate::forUser($ada)->allows('view', $app))->toBeFalse()
            ->and(Gate::forUser($ada)->allows('viewAny', AuditEntryModel::class))->toBeFalse()
            ->and(Gate::forUser($ada)->allows('viewPersonalData', $shop))->toBeFalse();

        config()->set('keen.abilities.history', null);

        expect(Gate::forUser($ada)->allows('view', $shop))->toBeFalse();
    });

    it('asks the ability names set in keen.abilities', function (): void {
        $ada = user();
        FakePermissions::install()->grant($ada, 'audit.read');
        config()->set('keen.abilities.view', 'audit.read');

        expect(Gate::forUser($ada)->allows('viewAny', AuditEntryModel::class))->toBeTrue();
    });

    it('denies without a role store until the gate defines the ability', function (): void {
        $ada = user();

        expect(Gate::forUser($ada)->allows('create', AuditEntryModel::class))->toBeFalse();

        Gate::define('keen.entries.record', fn (User $user): bool => $user->is($ada));

        expect(Gate::forUser($ada)->allows('create', AuditEntryModel::class))->toBeTrue();
    });
});
