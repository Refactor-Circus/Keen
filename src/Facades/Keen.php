<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Facades;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;
use RefactorCircus\Keen\Domains\Audit\Data\PendingAuditEntry;
use RefactorCircus\Keystone\Packages\Package;

/**
 * @method static PendingAuditEntry record(string $action)
 * @method static bool audits(Package|string $package)
 * @method static bool mayAudit(Package|string $package)
 * @method static \RefactorCircus\Keen\Keen authorizeHistory(Package|string $package, Closure $rule)
 * @method static bool decidesHistory(Package|string $package)
 * @method static bool allowsHistory(Package|string $package, ?Authenticatable $user, Model|string|null $subject = null)
 * @method static bool servesHistory(Package|string $package, string $surface)
 * @method static void historyRoutes(Package|string $package)
 * @method static list<\RefactorCircus\Keystone\Mcp\Tool> historyTools(Package|string $package)
 *
 * @see \RefactorCircus\Keen\Keen
 */
class Keen extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Keen\Keen::class;
    }
}
