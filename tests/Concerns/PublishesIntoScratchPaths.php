<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Concerns;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\ParallelTesting;

/**
 * Points the host's config and database paths at a scratch directory of
 * this test's own, before the service providers register what they
 * publish, so a test that publishes never writes into Testbench's
 * skeleton, whose database/migrations every parallel worker migrates
 * from. TestCase::defineEnvironment() calls usePublishScratchPaths() for a
 * test that uses this trait; the directory is removed with the application.
 */
trait PublishesIntoScratchPaths
{
    protected function usePublishScratchPaths(Application $app): void
    {
        $scratch = sys_get_temp_dir().'/keen-publish-'.(ParallelTesting::token() ?: 'serial').'-'.getmypid().'-'.bin2hex(random_bytes(4));

        $files = new Filesystem;
        $files->ensureDirectoryExists($scratch.'/config');
        $files->ensureDirectoryExists($scratch.'/database/migrations');

        $app->useConfigPath($scratch.'/config');
        $app->useDatabasePath($scratch.'/database');

        $this->beforeApplicationDestroyed(fn (): bool => $files->deleteDirectory($scratch));
    }
}
