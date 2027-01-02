<?php

declare(strict_types=1);

use RefactorCircus\Keen\Support\Tables;
use RefactorCircus\Keystone\Testing\Arch;

const KEEN_DOMAINS = __DIR__.'/../src/Domains';

arch()->preset()->php();

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('RefactorCircus\Keen')
    ->toUseStrictTypes();

arch('nothing uses Atrium')
    ->expect('RefactorCircus\Keen')
    ->not->toUse('RefactorCircus\Atrium');

arch('nothing uses Cortex, which pulls every package itself')
    ->expect('RefactorCircus\Keen')
    ->not->toUse('RefactorCircus\Cortex');

/**
 * The files under src/, config/, workbench/ and tests/ that still name an
 * audit seam Keystone 3 dropped (Keen owns them now) or a Keystone 2 helper
 * that is gone, as `path: name`. This file holds the names, so it skips
 * itself. Method calls such as `$package->audits()` are left to PHPStan:
 * Keystone 3's `Package` has no such methods.
 *
 * @return list<string>
 */
function removedKeystoneNames(): array
{
    $names = [
        'Keystone\Audit',
        'Keystone\Contracts\UnauditedActionEvent',
        'Keystone\Http\Controllers\HistoryController',
        'Keystone\Http\Requests\ListHistoryRequest',
        'Keystone\Mcp\Requests\ListHistoryMcpRequest',
        'Keystone\Mcp\Tools\ListHistoryTool',
        'registerCortex',
        'loadHistoryRoutes',
        'withoutHistory',
    ];

    $root = dirname(__DIR__);
    $found = [];

    foreach (['src', 'config', 'workbench', 'tests'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            if (! $file->isFile() || $file->getRealPath() === realpath(__FILE__)) {
                continue;
            }

            // Names written inside PHP strings double their backslashes.
            $contents = str_replace('\\\\', '\\', (string) file_get_contents($file->getPathname()));

            foreach ($names as $name) {
                if (str_contains($contents, $name)) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1).': '.$name;
                }
            }
        }
    }

    return $found;
}

arch('nothing names the audit seams or helpers Keystone 3 dropped')
    ->expect(fn (): array => removedKeystoneNames())
    ->toBeEmpty();

arch('nothing uses Scramble, which only the workbench configures')
    ->expect('RefactorCircus\Keen')
    ->not->toUse('Dedoc\Scramble');

arch('actions are final classes')
    ->expect(Arch::domainNamespaces('RefactorCircus\Keen', KEEN_DOMAINS, 'Actions'))
    ->classes()
    ->toBeFinal();

arch('actions take their input as Data objects, not arrays')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $action): ?string {
            // Keen's actions extend Keystone's Action, whose `execute()`
            // forwards to the action's own `handle()`.
            foreach ((new ReflectionMethod($action, 'handle'))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if ($type instanceof ReflectionNamedType && $type->getName() === 'array' && in_array($parameter->getName(), ['data', 'filters', 'input', 'attributes', 'values'], true)) {
                    return $action.'::handle($'.$parameter->getName().')';
                }
            }

            return null;
        }, Arch::domainClasses('RefactorCircus\Keen', KEEN_DOMAINS, 'Actions')),
    )))
    ->toBeEmpty();

arch('action input validates itself')
    ->expect(fn (): array => Arch::dataWithoutRules(Arch::domainClasses('RefactorCircus\Keen', KEEN_DOMAINS, 'Data')))
    ->toBeEmpty();

arch('every action is reachable from the HTTP API and MCP')
    ->expect(fn (): array => parityGaps())
    ->toBeEmpty();

arch('every action dispatches a starting, a finished and a failed event')
    ->expect(fn (): array => Arch::actionEventGaps(KEEN_DOMAINS.'/*/Actions/*.php', failed: true))
    ->toBeEmpty();

arch('actions write inside a transaction')
    ->expect(fn (): array => Arch::writesOutsideTransactions(KEEN_DOMAINS.'/*/Actions/*.php'))
    ->toBeEmpty();

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses('RefactorCircus\\Keen', KEEN_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('requests validate once, with the Data rules, and build from what they validated')
    ->expect(fn (): array => array_values(array_filter(
        [...(array) glob(KEEN_DOMAINS.'/*/Http/Requests/*.php'), ...(array) glob(KEEN_DOMAINS.'/*/Mcp/Requests/*.php')],
        fn (string $path): bool => str_contains((string) file_get_contents($path), 'Data::from('),
    )))
    ->toBeEmpty();

arch('every model has a policy in keen.policies')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses('RefactorCircus\\Keen', KEEN_DOMAINS, 'Models'),
        (require __DIR__.'/../config/keen.php')['policies'],
    ))
    ->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        [...array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with(str_replace('\\', '/', $path), 'Support/Tables.php'),
        )), ...(array) glob(__DIR__.'/../database/migrations/*.php')],
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();
