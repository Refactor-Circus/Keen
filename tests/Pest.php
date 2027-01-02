<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Facade;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keen\Mcp\KeenServer;
use RefactorCircus\Keen\Tests\PennantTestCase;
use RefactorCircus\Keen\Tests\RenamedTablesTestCase;
use RefactorCircus\Keen\Tests\TestCase;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\Parity;

// Unit tests are plain PHP: no TestCase, no framework boot.
uses()->group('unit')->in('Unit');
uses(TestCase::class)->in('Feature');
uses(PennantTestCase::class)->in('Pennant');
uses(RenamedTablesTestCase::class)->in('Modes/RenamedTables');

/**
 * Lets a test boot the application again with config set before the
 * providers boot, for what Keen reads only at boot:
 *
 *     uses(RebootsWithConfig::class);
 *
 *     $this->rebootWith(['keen.mcp.web.enabled' => true]);
 *
 * The new application gets a fresh database, migrated again, which teardown
 * rolls back. If boot throws, the test keeps its own application and database.
 */
trait RebootsWithConfig
{
    /** @var array<string, mixed> */
    private static array $bootConfig = [];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        foreach (self::$bootConfig as $key => $value) {
            $app['config']->set($key, $value);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function rebootWith(array $config): void
    {
        self::$bootConfig = $config;

        try {
            $this->refreshApplication();
        } finally {
            self::$bootConfig = [];

            // An application that failed to boot leaves the container and the
            // facades pointing at it; hand them back to the test's own.
            Container::setInstance($this->app);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->app);
        }

        // The old migrations ran on the old application's in-memory database,
        // which is gone: migrate the new one, so teardown rolls back only that.
        $this->cachedTestMigratorProcessors = [];
        $this->defineDatabaseMigrations();
    }
}

function user(string $name = 'Ada Lovelace'): User
{
    return User::forceCreate(['name' => $name, 'email' => str($name)->slug().'@example.com', 'password' => 'secret']);
}

/**
 * A user granted Keen's `view` ability, which lets them read the whole
 * history of every package that sets no rule of its own.
 */
function historyReader(string $name = 'Ada Lovelace'): User
{
    $user = user($name);

    /** @var Permissions $permissions */
    $permissions = app(Permissions::class);
    ($permissions instanceof FakePermissions ? $permissions : FakePermissions::install())->grant($user, 'keen.entries.view');

    return $user;
}

/**
 * Call a Keen MCP tool as a client does, with its output schema checked.
 *
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function mcpTool(string $tool, array $arguments = []): TestResponse
{
    return McpTools::call(KeenServer::class, $tool, $arguments);
}

/**
 * Actions missing from the JSON API or MCP.
 *
 * @return array<string, array<int, string>>
 */
function parityGaps(): array
{
    $root = dirname(__DIR__).'/src';

    return Parity::gaps($root.'/Domains/*/Actions/*.php', [
        'http' => $root.'/Domains/*/Http/Requests/*.php',
        'mcp' => $root.'/Domains/*/Mcp/Requests/*.php',
    ]);
}
