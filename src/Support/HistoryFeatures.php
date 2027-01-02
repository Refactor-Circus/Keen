<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Support;

use RefactorCircus\Keystone\Packages\Package;

/**
 * The features behind a package's own history: `history.api`, its route, and
 * `history.mcp`, its tool.
 */
final class HistoryFeatures
{
    /**
     * Declare the package's history features, unless it did so itself.
     */
    public static function declare(Package $package): void
    {
        foreach (['history.api' => 'routes', 'history.mcp' => 'mcp'] as $feature => $surface) {
            if (! isset($package->features[$feature])) {
                $package->feature($feature, config: 'keen.history.'.$surface, default: false, strict: true);
            }
        }
    }
}
