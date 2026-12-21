<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * bin/composer-local.php, run against a scratch workspace: a package beside
 * sibling git checkouts, the way the suite is laid out locally.
 */

beforeEach(function (): void {
    $this->workspace = sys_get_temp_dir().'/keen-composer-local-'.getmypid().'-'.bin2hex(random_bytes(4));
    $this->package = $this->workspace.'/Package';

    File::ensureDirectoryExists($this->package.'/bin');
    File::copy(dirname(__DIR__, 2).'/bin/composer-local.php', $this->package.'/bin/composer-local.php');
    File::put($this->package.'/composer.json', json_encode([
        'name' => 'refactor-circus/package',
        'require' => ['refactor-circus/alpha' => '^4.0'],
        'require-dev' => ['refactor-circus/tooling' => 'dev-main'],
        'repositories' => [
            ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Alpha.git'],
            ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Beta.git'],
            ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Gamma.git'],
            ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Tooling.git'],
            ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Absent.git'],
        ],
        'minimum-stability' => 'stable',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
});

afterEach(function (): void {
    File::deleteDirectory($this->workspace);
});

/**
 * Creates a git checkout at $directory on $branch with $manifest committed.
 *
 * @param  array<string, mixed>  $manifest
 */
function siblingCheckout(string $directory, string $branch, array $manifest): void
{
    File::ensureDirectoryExists($directory);
    File::put($directory.'/composer.json', json_encode($manifest));

    foreach ([
        ['git', 'init', '--quiet', '--initial-branch='.$branch],
        ['git', 'add', 'composer.json'],
        ['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-m', 'Initial'],
    ] as $command) {
        Process::path($directory)->run($command)->throw();
    }
}

/**
 * Runs the generator and returns the manifest it wrote.
 *
 * @return array<string, mixed>
 */
function generateLocalManifest(string $package): array
{
    Process::path($package)->run([PHP_BINARY, 'bin/composer-local.php'])->throw();

    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents($package.'/composer.local.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('links each sibling checkout as a local git repository at its branch', function (): void {
    siblingCheckout($this->workspace.'/Alpha', 'main', [
        'name' => 'refactor-circus/alpha',
        'require' => ['refactor-circus/beta' => '^4.0'],
        'extra' => ['branch-alias' => ['dev-main' => '4.0.x-dev']],
    ]);
    siblingCheckout($this->workspace.'/Beta', 'main', [
        'name' => 'refactor-circus/beta',
        'extra' => ['branch-alias' => ['dev-main' => '4.0.x-dev']],
    ]);
    siblingCheckout($this->workspace.'/Gamma', 'main', ['name' => 'refactor-circus/gamma']);
    siblingCheckout($this->workspace.'/Tooling', 'main', ['name' => 'refactor-circus/tooling']);

    $manifest = generateLocalManifest($this->package);

    expect(array_slice($manifest['repositories'], 0, 4))->toBe([
        ['type' => 'vcs', 'url' => realpath($this->workspace.'/Alpha')],
        ['type' => 'vcs', 'url' => realpath($this->workspace.'/Beta')],
        ['type' => 'vcs', 'url' => realpath($this->workspace.'/Gamma')],
        ['type' => 'vcs', 'url' => realpath($this->workspace.'/Tooling')],
    ])
        ->and(array_column(array_slice($manifest['repositories'], 4), 'url'))->toContain('https://github.com/Refactor-Circus/Absent.git')
        ->and($manifest['require'])->toBe(['refactor-circus/alpha' => 'dev-main as 4.0.x-dev'])
        ->and($manifest['require-dev'])->toBe([
            'refactor-circus/tooling' => 'dev-main',
            'refactor-circus/beta' => 'dev-main as 4.0.x-dev',
        ])
        ->and($manifest['minimum-stability'])->toBe('stable');
});

it('links the checkout an override names, at its job branch', function (): void {
    siblingCheckout($this->workspace.'/Alpha', 'main', [
        'name' => 'refactor-circus/alpha',
        'extra' => ['branch-alias' => ['dev-main' => '3.0.x-dev']],
    ]);
    siblingCheckout($this->workspace.'/Alpha--job', 'ring-master/job', [
        'name' => 'refactor-circus/alpha',
        'extra' => ['branch-alias' => ['dev-main' => '4.0.x-dev']],
    ]);
    File::put($this->package.'/composer.local.overrides.json', json_encode(['Alpha' => '../Alpha--job']));

    $manifest = generateLocalManifest($this->package);

    expect($manifest['repositories'][0])->toBe(['type' => 'vcs', 'url' => realpath($this->workspace.'/Alpha--job')])
        ->and($manifest['require']['refactor-circus/alpha'])->toBe('dev-ring-master/job as 4.0.x-dev');
});

it('refuses an override for a repository the package does not list', function (): void {
    File::put($this->package.'/composer.local.overrides.json', json_encode(['Unknown' => '../Unknown']));

    $result = Process::path($this->package)->run([PHP_BINARY, 'bin/composer-local.php']);

    expect($result->failed())->toBeTrue()
        ->and($result->errorOutput())->toContain('`Unknown` must be one of')
        ->and($this->package.'/composer.local.json')->not->toBeFile();
});
