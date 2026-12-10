<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Billing;

use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A second package of the suite, whose routes run behind other middleware
 * than the Shop's (see `TestCase`), so a test can tell which package's group
 * Keen put each history route in. It declares nothing about its history, and
 * its config turns its auditing off: Keen still serves its route, which
 * answers 404, and lists it nowhere.
 */
final class BillingServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('billing', __NAMESPACE__)->label('Billing');
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
