<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Support\Authorization;

use RefactorCircus\Keystone\Authorization\Abilities;

/**
 * The abilities Keen checks, declared in Keystone's `Abilities` registry from
 * `KeenServiceProvider::boot()`, so a role store can list and grant them.
 *
 * `AuditEntryPolicy` asks them (by the names in `keen.abilities`) once
 * `keen.authorization.enabled` is on (the default). The built-in `admin` role gets all three: the
 * log is append-only, so Keen has no destructive ability (pruning is the
 * console's `keen:prune`). The `member` role gets none: members read only the
 * entries they made or that are about them, which needs no ability.
 */
final class KeenAbilities
{
    public const string VIEW = 'keen.entries.view';

    public const string VIEW_PERSONAL_DATA = 'keen.entries.view-personal-data';

    public const string RECORD = 'keen.entries.record';

    /**
     * Every ability Keen declares, with its description.
     *
     * @var array<string, string>
     */
    public const array ABILITIES = [
        self::VIEW => 'Read the whole audit log, from every source.',
        self::VIEW_PERSONAL_DATA => 'See the IP address and user agent of audit log entries.',
        self::RECORD => 'Record audit events through the API and MCP.',
    ];

    /**
     * Define every Keen ability in the registry.
     */
    public static function define(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            $abilities->define($ability, $description, self::grantTo($ability));
        }
    }

    /**
     * The default roles an ability is granted to.
     *
     * @return array<int, string>
     */
    public static function grantTo(string $ability): array
    {
        return array_key_exists($ability, self::ABILITIES) ? ['admin'] : [];
    }
}
