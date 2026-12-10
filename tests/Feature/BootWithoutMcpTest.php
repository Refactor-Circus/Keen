<?php

declare(strict_types=1);

use RefactorCircus\Keen\Facades\Keen as KeenFacade;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Keen\Mcp\KeenServer;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\ShopServer;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/*
 * laravel/mcp is suggest-only: Keen boots without it and builds its history
 * tool only when a package's server asks for its tools. CI runs this file in
 * a lane that removes laravel/mcp (criterion 17).
 */

it('boots Keen\'s provider and resolves McpHooks and Keen without creating an MCP server', function (): void {
    expect(app()->providerIsLoaded(KeenServiceProvider::class))->toBeTrue()
        ->and(app(McpHooks::class))->toBeInstanceOf(McpHooks::class)
        ->and(app(McpHooks::class))->toBe(app(McpHooks::class))
        ->and(app(Keen::class))->toBeInstanceOf(Keen::class)
        ->and(KeenFacade::audits('shop'))->toBeTrue()
        ->and(app(PackageRegistry::class)->get('keen')->server)->toBe(KeenServer::class)
        ->and(app()->resolved(KeenServer::class))->toBeFalse()
        ->and(app()->resolved(ShopServer::class))->toBeFalse();
});

it('is run by a CI lane that removes laravel/mcp', function (): void {
    $workflow = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/tests.yml'));

    expect(preg_match('/^  without-mcp:\n(.*?)(?=^  \S|\z)/ms', $workflow, $match))->toBe(1)
        ->and($match[1] ?? '')->toContain('composer remove --dev laravel/mcp')
        ->and($match[1] ?? '')->toContain('vendor/bin/pest tests/Feature/BootWithoutMcpTest.php');
});
