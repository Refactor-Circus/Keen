<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Keen\Tests\Concerns\PublishesIntoScratchPaths;

// vendor:publish writes into the host's database/ and config/: a scratch
// copy of each, never Testbench's skeleton, whose migrations the suite's
// other parallel workers run.
uses(PublishesIntoScratchPaths::class);

/**
 * The package's own migration files, by name.
 *
 * @return list<string>
 */
function keenMigrationNames(): array
{
    return array_map(basename(...), (array) glob(dirname(__DIR__, 2).'/database/migrations/*.php'));
}

it('never loads its migrations into the host migrator', function (): void {
    $packageMigrations = (string) realpath(dirname(__DIR__, 2).'/database/migrations');

    $registered = array_map(
        fn (string $path): string => (string) (realpath($path) ?: $path),
        app('migrator')->paths(),
    );

    expect($registered)->not->toContain($packageMigrations);
});

it('publishes its migrations under the keen and keen-migrations tags', function (): void {
    $packageMigrations = (string) realpath(dirname(__DIR__, 2).'/database/migrations');

    foreach (['keen', 'keen-migrations'] as $tag) {
        $targets = [];

        foreach (ServiceProvider::pathsToPublish(KeenServiceProvider::class, $tag) as $from => $to) {
            $targets[(string) realpath($from)] = $to;
        }

        expect($targets)->toHaveKey($packageMigrations)
            ->and($targets[$packageMigrations])->toBe(database_path('migrations'));
    }
});

it('copies every migration into the host with keen-migrations', function (): void {
    $before = File::files(database_path('migrations'));

    try {
        $this->artisan('vendor:publish', ['--tag' => 'keen-migrations'])->assertSuccessful();

        $published = array_values(array_diff(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), File::files(database_path('migrations'))),
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), $before),
        ));

        $suffixes = array_map(fn (string $path): string => (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($path)), $published);
        $expected = array_map(fn (string $name): string => (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $name), keenMigrationNames());

        sort($suffixes);
        sort($expected);

        expect($expected)->not->toBeEmpty()
            ->and($suffixes)->toBe($expected);
    } finally {
        foreach ($published ?? [] as $path) {
            File::delete($path);
        }
    }
});
