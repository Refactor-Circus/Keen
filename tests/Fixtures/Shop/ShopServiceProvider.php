<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Tests\Fixtures\Shop;

use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * Another package of the suite, whose actions Keen records. It declares
 * nothing about its history: Keen serves it.
 */
final class ShopServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('shop', __NAMESPACE__)->label('Shop');
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
