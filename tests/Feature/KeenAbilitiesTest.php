<?php

declare(strict_types=1);

use RefactorCircus\Keen\Support\Authorization\KeenAbilities;
use RefactorCircus\Keystone\Authorization\Abilities;

it('defines every keen ability with a description and the default roles it goes to', function (): void {
    $defined = array_filter(
        app(Abilities::class)->all(),
        fn (string $ability): bool => str_starts_with($ability, 'keen.'),
        ARRAY_FILTER_USE_KEY,
    );

    expect($defined)->toBe([
        'keen.entries.record' => ['description' => 'Record audit events through the API and MCP.', 'grantTo' => ['admin']],
        'keen.entries.view' => ['description' => 'Read the whole audit log, from every source.', 'grantTo' => ['admin']],
        'keen.entries.view-personal-data' => ['description' => 'See the IP address and user agent of audit log entries.', 'grantTo' => ['admin']],
    ]);
});

it('grants members nothing and unknown abilities to nobody', function (): void {
    foreach (array_keys(KeenAbilities::ABILITIES) as $ability) {
        expect(KeenAbilities::grantTo($ability))->not->toContain('member');
    }

    expect(KeenAbilities::grantTo('keen.entries.purge'))->toBe([]);
});

it('defaults the configured ability names to the defined abilities', function (): void {
    expect(config('keen.abilities'))->toBe([
        'view' => KeenAbilities::VIEW,
        'view_personal_data' => KeenAbilities::VIEW_PERSONAL_DATA,
        'record' => KeenAbilities::RECORD,
        'history' => 'viewAuditLog',
    ]);
});
