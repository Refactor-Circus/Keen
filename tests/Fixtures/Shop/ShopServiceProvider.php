<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Shop;

use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\ShopServer;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * Another package of the suite, whose actions Keen records. It opts in to
 * its history as a real package does: `Keen::historyRoutes()` in its route
 * group and `Keen::historyTools()` in both of its MCP servers, behind its
 * `shop.keen.history.{routes,mcp}` flags (on in `TestCase`).
 */
final class ShopServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('shop', __NAMESPACE__)
            ->label('Shop')
            ->server(ShopServer::class)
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
            Keen::historyRoutes('shop');
        });
    }
}
