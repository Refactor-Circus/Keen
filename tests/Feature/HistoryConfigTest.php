<?php

declare(strict_types=1);

/*
 * config/keen.php's `history` section: only the host's kill switch for the
 * history routes and tools packages opt in to.
 */

function keenConfigPath(): string
{
    return dirname(__DIR__, 2).'/config/keen.php';
}

/**
 * The banner comment directly above the `history` section.
 */
function historyBanner(): string
{
    $source = (string) file_get_contents(keenConfigPath());

    preg_match_all('~/\*(?:(?!\*/).)*\*/\s*\'(\w+)\'\s*=>~s', $source, $sections, PREG_SET_ORDER);

    foreach ($sections as $section) {
        if ($section[1] === 'history') {
            return $section[0];
        }
    }

    return '';
}

/**
 * The config file as it reads with KEEN_HISTORY_ENABLED set to the value.
 *
 * @return array<string, mixed>
 */
function keenConfigWithHistoryEnv(string $value): array
{
    $previous = [$_ENV['KEEN_HISTORY_ENABLED'] ?? null, $_SERVER['KEEN_HISTORY_ENABLED'] ?? null, getenv('KEEN_HISTORY_ENABLED')];
    $_ENV['KEEN_HISTORY_ENABLED'] = $_SERVER['KEEN_HISTORY_ENABLED'] = $value;
    putenv('KEEN_HISTORY_ENABLED='.$value);

    try {
        /** @var array<string, mixed> $config */
        $config = require keenConfigPath();
    } finally {
        if ($previous[0] === null) {
            unset($_ENV['KEEN_HISTORY_ENABLED']);
        } else {
            $_ENV['KEEN_HISTORY_ENABLED'] = $previous[0];
        }

        if ($previous[1] === null) {
            unset($_SERVER['KEEN_HISTORY_ENABLED']);
        } else {
            $_SERVER['KEEN_HISTORY_ENABLED'] = $previous[1];
        }

        putenv($previous[2] === false ? 'KEEN_HISTORY_ENABLED' : 'KEEN_HISTORY_ENABLED='.$previous[2]);
    }

    return $config;
}

it('lists the history section before routes', function (): void {
    $keys = array_keys((array) config('keen'));

    expect($keys)->toContain('history', 'routes')
        ->and(array_search('history', $keys, true))->toBeLessThan(array_search('routes', $keys, true));
});

it('holds only the kill switch, on by default', function (): void {
    expect(config('keen.history'))->toBe(['enabled' => true]);
});

it('reads KEEN_HISTORY_ENABLED as a boolean', function (string $value, bool $enabled): void {
    $history = keenConfigWithHistoryEnv($value)['history'] ?? null;

    expect($history)->toBeArray()
        ->and(is_array($history) ? $history['enabled'] : null)->toBe($enabled);
})->with([
    ['false', false],
    ['0', false],
    ['true', true],
    ['1', true],
]);

it('documents the history section in its banner', function (): void {
    $banner = historyBanner();

    expect($banner)->toContain('History', 'enabled:', '{key}.audit.enabled', 'route:cache', 'auth:api')
        ->toContain('Keen::historyRoutes(', 'Keen::historyTools(', '{key}.keen.history.routes', '{key}.keen.history.mcp', 'signed-in user')
        ->not->toContain('routes:', 'mcp:', 'except:');
});

it('keeps the cortex section', function (): void {
    expect(config('keen.cortex'))->toBeArray()
        ->and(array_keys((array) config('keen')))->toContain('cortex');
});
