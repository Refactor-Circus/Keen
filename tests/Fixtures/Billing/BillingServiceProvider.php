<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Billing;

use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A second package of the suite, whose routes run behind other middleware
 * than the Shop's (see `TestCase`), so a test can tell that each history
 * route sits in its own package's group. It opts in to its history route
 * only (`billing.keen.history.routes`), and its config turns its auditing
 * off: the route answers 404, and Keen lists it nowhere.
 */
final class BillingServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('billing', __NAMESPACE__)
            ->label('Billing')
            ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
            ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true);
    }

    public function register(): void
    {
        $this->registerPackage();
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(function (): void {
            Keen::historyRoutes('billing');
        });
    }
}
