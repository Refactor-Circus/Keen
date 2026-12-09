<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Shop;

use RefactorCircus\Keen\Tests\Fixtures\Shop\Mcp\ShopServer;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * Another package of the suite, whose actions Keen records. It declares
 * nothing about its history: Keen serves its route and adds its tool to the
 * Shop's MCP servers.
 */
final class ShopServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('shop', __NAMESPACE__)->label('Shop')->server(ShopServer::class);
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
