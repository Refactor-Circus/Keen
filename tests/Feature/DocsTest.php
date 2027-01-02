<?php

declare(strict_types=1);

use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keen\Contracts\UnauditedActionEvent;

function keenDocsFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

/**
 * One `## [{release}]` section of the CHANGELOG, up to the next release
 * heading.
 */
function keenDocsRelease(string $release): string
{
    $changelog = keenDocsFile('CHANGELOG.md');
    $start = strpos($changelog, "## [{$release}]");

    expect($start)->not->toBeFalse("CHANGELOG.md has no ## [{$release}] section");

    $section = substr($changelog, (int) $start);
    $next = strpos($section, "\n## [", 1);

    return $next === false ? $section : substr($section, 0, $next);
}

/**
 * One `### {heading}` subsection of a CHANGELOG release section.
 */
function keenDocsReleaseSubsection(string $release, string $heading): string
{
    $section = keenDocsRelease($release);
    $start = strpos($section, "### {$heading}\n");

    expect($start)->not->toBeFalse("CHANGELOG.md has no ### {$heading} under ## [{$release}]");

    $subsection = substr($section, (int) $start);
    $next = strpos($subsection, "\n### ", 1);

    return $next === false ? $subsection : substr($subsection, 0, $next);
}

/**
 * The `## Upgrading to 3.0 from 2.x` section of UPGRADE.md, up to the next
 * `## ` heading.
 */
function keenDocsUpgrade(): string
{
    $upgrade = keenDocsFile('UPGRADE.md');
    $start = strpos($upgrade, "## Upgrading to 3.0 from 2.x\n");

    expect($start)->not->toBeFalse('UPGRADE.md has no ## Upgrading to 3.0 from 2.x section');

    $section = substr($upgrade, (int) $start);
    $next = strpos($section, "\n## ", 1);

    return $next === false ? $section : substr($section, 0, $next);
}

/**
 * The rows of the upgrade section's mapping table, as [old, new] cells,
 * without its header and separator rows.
 *
 * @return list<array{0: string, 1: string}>
 */
function keenDocsUpgradeTable(): array
{
    $rows = [];

    foreach (explode("\n", keenDocsUpgrade()) as $line) {
        if (! str_starts_with($line, '|')) {
            continue;
        }

        $cells = array_map(trim(...), explode('|', trim($line, " |\t")));

        if (count($cells) !== 2 || preg_match('/^-+$/', $cells[0]) === 1) {
            continue;
        }

        $rows[] = [$cells[0], $cells[1]];
    }

    // The first row is the table's header.
    return array_slice($rows, 1);
}

/**
 * The code spans of one Markdown table cell.
 *
 * @return list<string>
 */
function keenDocsCodeSpans(string $cell): array
{
    preg_match_all('/`([^`]+)`/', $cell, $matches);

    return $matches[1];
}

/**
 * The names a right-hand cell of the upgrade table promises, checked against
 * the code: fully qualified classes must exist, `Class::method()` and bare
 * `method()` (on the cell's first class, when it names one) must be methods,
 * `Class::CONSTANT` must be defined and `Class::class` must exist. A short
 * class name is the cell's class of that name, else `RefactorCircus\Keen\…`.
 * Route names, config keys and variables are not code and are skipped.
 *
 * @return array{checked: int, missing: list<string>}
 */
function keenDocsCheckNames(string $cell): array
{
    $spans = keenDocsCodeSpans($cell);
    $classes = array_values(array_filter($spans, fn (string $span): bool => preg_match('/^RefactorCircus(\\\\\w+)+$/', $span) === 1));

    $resolve = function (string $name) use ($classes): string {
        foreach ($classes as $class) {
            if (class_basename($class) === $name) {
                return $class;
            }
        }

        return 'RefactorCircus\\Keen\\'.$name;
    };

    $exists = fn (string $class): bool => class_exists($class) || interface_exists($class);
    $checked = 0;
    $missing = [];

    foreach ($spans as $span) {
        if (in_array($span, $classes, true)) {
            $checked++;

            if (! $exists($span)) {
                $missing[] = $span;
            }

            continue;
        }

        if (preg_match('/^(\w+)\(\)$/', $span, $method) === 1) {
            if ($classes !== []) {
                $checked++;

                if (! method_exists($classes[0], $method[1])) {
                    $missing[] = $span;
                }
            }

            continue;
        }

        preg_match_all('/(?<![\w$\\\\])([A-Z]\w*)::(\w+)(\()?/', $span, $members, PREG_SET_ORDER);

        foreach ($members as $member) {
            $class = $resolve($member[1]);
            $checked++;

            $found = match (true) {
                $member[2] === 'class' => $exists($class),
                ($member[3] ?? '') === '(' => method_exists($class, $member[2]),
                default => defined($class.'::'.$member[2]),
            };

            if (! $found) {
                $missing[] = $span;
            }
        }
    }

    return ['checked' => $checked, 'missing' => $missing];
}

/**
 * The names criterion 2's source scan forbids, read from `tests/ArchTest.php`
 * so that this file names none of them.
 *
 * @return list<string>
 */
function keenDocsRemovedNames(): array
{
    $arch = keenDocsFile('tests/ArchTest.php');

    expect(preg_match('/\$names = \[(.*?)\];/s', $arch, $list))->toBe(1, 'tests/ArchTest.php lists no $names');

    preg_match_all("/'([^']+)'/", $list[1], $names);

    return $names[1];
}

/**
 * The namespace Keen's audit seams had in Keystone 2, as the docs would write
 * it (`Keystone\…`), derived from Keen's own so that this file names none.
 */
function keenDocsOldAuditNamespace(): string
{
    return 'Keystone'.substr((new ReflectionClass(AuditHooks::class))->getNamespaceName(), strlen('RefactorCircus\\Keen'));
}

/**
 * The paragraph (text between blank lines) of a document holding the needle.
 */
function keenDocsParagraph(string $path, string $needle): string
{
    foreach (preg_split('/\n\s*\n/', keenDocsFile($path)) ?: [] as $paragraph) {
        if (str_contains($paragraph, $needle)) {
            return $paragraph;
        }
    }

    expect(false)->toBeTrue("{$path} has no paragraph containing {$needle}");

    return '';
}

dataset('documents', [
    'the README' => ['README.md'],
    'the Boost skill' => ['resources/boost/skills/keen-development/SKILL.md'],
    'CLAUDE.md' => ['CLAUDE.md'],
    'AGENTS.md' => ['AGENTS.md'],
]);

dataset('agent documents', [
    'the Boost skill' => ['resources/boost/skills/keen-development/SKILL.md'],
    'CLAUDE.md' => ['CLAUDE.md'],
    'AGENTS.md' => ['AGENTS.md'],
]);

it('documents none of atrium\'s removed history names', function (string $path): void {
    expect(keenDocsFile($path))->not->toBe('')
        ->not->toContain('x-atrium::audit')
        ->not->toContain('atrium.history.show');
})->with('documents');

it('documents none of the removed atrium ui', function (string $path): void {
    expect(keenDocsFile($path))->not->toBe('')
        ->not->toContain('keen.ui.enabled')
        ->not->toContain('keen.atrium')
        ->not->toContain('x-keen::')
        ->not->toContain('atrium.keen.history.show')
        ->not->toContain('registerAtriumPlugin')
        ->not->toContain('test:without-atrium')
        ->not->toContain('without-atrium')
        ->not->toContain('KeenPlugin')
        ->not->toContain('HistoryExtensions')
        ->not->toContain('History in Atrium');
})->with('documents');

it('names none of the audit seams keen 3 moved out of keystone', function (string $path): void {
    $contents = keenDocsFile($path);

    expect($contents)->not->toContain(keenDocsOldAuditNamespace());

    foreach (keenDocsUpgradeTable() as [$old, $new]) {
        if (! str_contains($new, 'RefactorCircus\\Keen\\')) {
            continue;
        }

        foreach (keenDocsCodeSpans($old) as $name) {
            if (str_starts_with($name, 'RefactorCircus\\')) {
                expect($contents)->not->toContain($name);
            }
        }
    }
})->with('documents');

it('describes keen as a json api and mcp in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('JSON API')
        ->toContain('MCP')
        ->toContain('Atrium v2');
});

it('documents the packages endpoint in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('GET {prefix}/packages')
        ->toContain('keen.packages.index')
        ->toContain('list-audited-packages-tool');
});

it('documents the openapi document and the typescript client in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('## OpenAPI and TypeScript client')
        ->toContain('openapi.json')
        ->toContain('@refactor-circus/keen-client')
        ->toContain('#v2.1.0')
        ->toContain('createKeenClient({ baseUrl')
        ->toContain('client:generate');
});

it('keeps the security note on the default api in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('`keen.authorization.enabled` is on')
        ->toContain('`keen.routes.enabled` is on')
        ->toContain('keep an authentication middleware');
});

it('says which packages require keen in the readme', function (): void {
    $readme = keenDocsFile('README.md');

    expect(strtolower($readme))
        ->not->toContain('no package depends on keen')
        ->not->toContain('no other package depends on');

    expect(keenDocsParagraph('README.md', 'require refactor-circus/keen'))
        ->toContain('audit hooks')
        ->toContain('`Auditable`')
        ->toContain('`UnauditedActionEvent`');
});

it('imports the audit seams from keen in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('use '.AuditHooks::class.';')
        ->toContain('use '.Auditable::class.';')
        ->toContain(UnauditedActionEvent::class);
});

it('documents the history route and tool a package opts in to in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('## Package history')
        ->toContain("Keen::historyRoutes('billing');")
        ->toContain("...Keen::historyTools('billing')")
        ->toContain('Keen::servesHistory(')
        ->toContain('public function createContext(): ServerContext')
        ->toContain('GET {prefix}/history')
        ->toContain('{key}.history.index')
        ->toContain('list-{key}-history-tool')
        ->toContain('"next_cursor"')
        ->toContain('No audit log is available.')
        ->toContain('Auditing is turned off for this package.');
});

it('documents the kill switch and the package flags, and none of the removed switches, in the readme', function (): void {
    $readme = keenDocsFile('README.md');

    expect($readme)
        ->toContain('keen.history.enabled')
        ->toContain('KEEN_HISTORY_ENABLED')
        ->toContain('{key}.keen.history.routes')
        ->toContain('{key}.keen.history.mcp')
        ->toContain('{key}.audit.enabled');

    expect(str_replace(['{key}.keen.history.routes', '{key}.keen.history.mcp', "config: 'keen.history.routes'", "config: 'keen.history.mcp'"], '', $readme))
        ->not->toContain('keen.history.routes')
        ->not->toContain('keen.history.mcp')
        ->not->toContain('keen.history.except');
});

it('documents the opt-in history and the hardened authorization to agents', function (string $path): void {
    expect(keenDocsFile($path))
        ->toContain('Keen::historyRoutes(')
        ->toContain('Keen::historyTools(')
        ->toContain('{key}.keen.history')
        ->not->toContain('keen.history.except')
        ->not->toContain('`redact()` is deprecated');
})->with('agent documents');

it('documents no redact() but the removal in the readme', function (): void {
    expect(keenDocsFile('README.md'))
        ->toContain('There is no `redact()`')
        ->not->toContain('`redact(...$fields)`');
});

it('maps the 4.0 removals with package adoption steps in the upgrade guide', function (): void {
    $upgrade = keenDocsFile('UPGRADE.md');
    $start = strpos($upgrade, "## Upgrading to 4.0 from 3.x\n");

    expect($start)->not->toBeFalse('UPGRADE.md has no ## Upgrading to 4.0 from 3.x section');

    $section = substr($upgrade, (int) $start, (int) strpos($upgrade, "\n## Upgrading to 3.0", (int) $start) - (int) $start);

    expect($section)
        ->toContain('### Steps for packages')
        ->toContain('### Steps for applications')
        ->toContain("Keen::historyRoutes('billing');")
        ->toContain("...Keen::historyTools('billing')")
        ->toContain('{key}.keen.history.routes')
        ->toContain('{key}.keen.history.mcp')
        ->toContain('keen.history.except')
        ->toContain('redactFor(')
        ->toContain('redactEverywhere(')
        ->toContain('php artisan route:cache');
});

it('notes the 4.0 breaking changes in the v4.0.0 release notes', function (): void {
    expect(keenDocsReleaseSubsection('v4.0.0', 'Breaking'))
        ->toContain('McpHooks')
        ->toContain('Keen::historyRoutes()')
        ->toContain('Keen::historyTools()')
        ->toContain('keen.history.except')
        ->toContain('guest')
        ->toContain('AuditHooks::redact()');

    expect(keenDocsRelease('v4.0.0'))->toContain('4.0.0')->toContain('UPGRADE.md');
});

it('documents keen::authorizeHistory() with an example and keen::audits() in the readme', function (): void {
    $readme = keenDocsFile('README.md');

    expect($readme)
        ->toContain('Keen::authorizeHistory()')
        ->toContain('Keen::audits()')
        ->toContain('Keen::decidesHistory(')
        ->toContain('Keen::allowsHistory(');

    expect(preg_match('/```php\n(?:(?!```).)*Keen::authorizeHistory\(\'\w+\', fn \((?:(?!```).)*```/s', $readme))
        ->toBe(1, 'README.md has no PHP example calling Keen::authorizeHistory()');
});

it('says history routes are cached with the application in the readme', function (): void {
    expect(keenDocsParagraph('README.md', 'php artisan route:cache'))
        ->toContain('cached')
        ->toContain('keen.history.*')
        ->toContain('regist');
});

it('describes the packages endpoint, the client workflow and the staleness test to agents', function (string $path): void {
    expect(keenDocsFile($path))
        ->toContain('/packages')
        ->toContain('openapi.json')
        ->toContain('client:generate')
        ->toContain('openapi.sha256');
})->with('agent documents');

it('keeps the workflow rules in the agent instructions', function (string $path): void {
    expect(keenDocsFile($path))
        ->toContain('## Workflow')
        ->toContain('Done means `composer test` passes.');
})->with(['CLAUDE.md', 'AGENTS.md']);

it('describes keen as the owner of the audit seams and every package\'s history to agents', function (string $path): void {
    $contents = keenDocsFile($path);
    $start = strpos($contents, "## Role in the suite\n");

    expect($start)->not->toBeFalse("{$path} has no ## Role in the suite section");

    $role = substr($contents, (int) $start, (int) strpos($contents, "\n## ", (int) $start + 1) - (int) $start);

    expect($role)
        ->toContain('Keen::authorizeHistory()')
        ->toContain('audit seams')
        ->toContain('every package');

    expect(strtolower($contents))
        ->not->toContain('no package depends on keen')
        ->not->toContain('no other package depends on')
        ->not->toContain('binds refactor-circus/keystone\'s `audittrail`')
        ->not->toContain('binds keystone\'s `audittrail`');
})->with(['CLAUDE.md', 'AGENTS.md']);

it('maps every name keen 3 removes in the upgrade guide', function (): void {
    $old = implode("\n", array_column(keenDocsUpgradeTable(), 0));

    expect(keenDocsUpgradeTable())->not->toBeEmpty();

    foreach (keenDocsRemovedNames() as $name) {
        expect($old)->toContain($name);
    }

    foreach (keenDocsUpgradeTable() as [$left]) {
        expect(keenDocsCodeSpans($left))->not->toBeEmpty("UPGRADE.md's row \"{$left}\" names nothing");
    }
});

it('maps every old name to a class or method that exists in the upgrade guide', function (): void {
    $checked = 0;

    foreach (keenDocsUpgradeTable() as [$old, $new]) {
        $names = keenDocsCheckNames($new);
        $checked += $names['checked'];

        expect($names['missing'])->toBe([], "UPGRADE.md maps {$old} to names that do not exist");
    }

    expect($checked)->toBeGreaterThanOrEqual(15);
});

it('tells hosts to re-run route:cache and lists the audited packages change in the upgrade guide', function (): void {
    expect(keenDocsUpgrade())
        ->toContain('php artisan route:cache')
        ->toContain('after upgrading')
        ->toContain('keen.history.*')
        ->toContain('GET {prefix}/packages')
        ->toContain('list-audited-packages-tool')
        ->toContain('keen.entries.view')
        ->toContain('require refactor-circus/keen');
});

it('says stored entries need no data upgrade in the upgrade guide', function (): void {
    expect(keenDocsUpgrade())->toContain('No data upgrade');
});

it('states v3.0.0 with breaking, added and removed notes pointing at the upgrade guide in the changelog', function (): void {
    expect(keenDocsRelease('v3.0.0'))
        ->toContain('v3.0.0')
        ->toContain("### Breaking\n")
        ->toContain("### Added\n")
        ->toContain("### Removed\n")
        ->toContain('UPGRADE.md');
});

it('lists the breaking changes of v3.0.0 in the changelog', function (): void {
    expect(keenDocsReleaseSubsection('v3.0.0', 'Breaking'))
        ->toContain('refactor-circus/keystone')
        ->toContain('^3.0')
        ->toContain('RefactorCircus\\Keen\\Audit')
        ->toContain('keen.entries.view')
        ->toContain('{key}.history.index')
        ->toContain('list-{key}-history-tool')
        ->toContain('GET {prefix}/packages');
});

it('lists the additions of v3.0.0 in the changelog', function (): void {
    expect(keenDocsReleaseSubsection('v3.0.0', 'Added'))
        ->toContain('Keen::audits()')
        ->toContain('Keen::authorizeHistory()')
        ->toContain('Keen::decidesHistory()')
        ->toContain('Keen::allowsHistory()')
        ->toContain('keen.history');
});

it('has breaking, added and upgrading notes under v2.0.0 in the changelog', function (): void {
    expect(keenDocsRelease('v2.0.0'))
        ->toContain("### Breaking\n")
        ->toContain("### Added\n")
        ->toContain("### Upgrading to v2.0.0\n");
});

it('lists every removed atrium surface as breaking in the changelog', function (): void {
    expect(keenDocsReleaseSubsection('v2.0.0', 'Breaking'))
        ->toContain('atrium.keen.entries.')
        ->toContain('atrium.keen.history.show')
        ->toContain('`keen.entries`')
        ->toContain('`keen.entry`')
        ->toContain('`keen.history`')
        ->toContain('`keen.activity`')
        ->toContain('x-keen::audit-trail')
        ->toContain('x-keen::audit.entries')
        ->toContain('x-keen::audit.changes')
        ->toContain('KeenPlugin')
        ->toContain('HistoryExtensions')
        ->toContain('keen.ui.enabled')
        ->toContain('keen.atrium')
        ->toContain('keen-views')
        ->toContain('keen-lang')
        ->toContain('lang/en/keen.php')
        ->toContain('refactor-circus/atrium')
        ->toContain('test:without-atrium');
});

it('lists the packages endpoint, the tool, the openapi document and the client as added in the changelog', function (): void {
    expect(keenDocsReleaseSubsection('v2.0.0', 'Added'))
        ->toContain('keen.packages.index')
        ->toContain('list-audited-packages-tool')
        ->toContain('openapi.json')
        ->toContain('@refactor-circus/keen-client');
});

it('points the upgrade note to atrium v2 in the changelog', function (): void {
    expect(keenDocsReleaseSubsection('v2.0.0', 'Upgrading to v2.0.0'))
        ->toContain('Atrium v2')
        ->toContain('atrium.integrations.keen');
});
