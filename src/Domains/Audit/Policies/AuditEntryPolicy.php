<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Support\Authorization\KeenAbilities;
use RefactorCircus\Keystone\Audit\History;
use RefactorCircus\Keystone\Policies\Policy;

/**
 * The bundled audit log policy.
 *
 * Each check asks a Keen ability (named in `keen.abilities`) of the bound
 * `Permissions`: a role store such as Guardian, or the host Gate without one,
 * which denies an ability nobody defined. Reading also follows a source's
 * history rule: whoever the Gate's `viewAuditLog` ability (Keystone's
 * `History::ABILITY`, named in `keen.abilities.history`) allows for a source
 * may read that source's entries. People may always read entries they made or
 * that are about them. Point `keen.policies` at another class to change it.
 */
class AuditEntryPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, $this->ability('view', KeenAbilities::VIEW))
            || $this->allowsHistory($user, null);
    }

    public function view(Model $user, AuditEntryModel $entry): bool
    {
        return $entry->concerns($user)
            || $this->holds($user, $this->ability('view', KeenAbilities::VIEW))
            || $this->allowsHistory($user, $entry->source);
    }

    /**
     * IP addresses and user agents are personal data: only people granted
     * the ability see them, whatever else they may read.
     */
    public function viewPersonalData(Model $user, AuditEntryModel $entry): bool
    {
        return $this->holds($user, $this->ability('view_personal_data', KeenAbilities::VIEW_PERSONAL_DATA));
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, $this->ability('record', KeenAbilities::RECORD));
    }

    /**
     * Whether the Gate's per-source history ability lets the user read a
     * source's history (null: the whole log). Only an ability the application
     * or a package defines (or a `Gate::before`) allows it; a null or empty
     * `keen.abilities.history` stops asking.
     */
    private function allowsHistory(Model $user, ?string $source): bool
    {
        $ability = config('keen.abilities.history', History::ABILITY);

        return is_string($ability) && $ability !== '' && Gate::forUser($user)->allows($ability, [$source]);
    }

    /**
     * Whether the bound `Permissions` lets the user use the ability. A user
     * model that is not `Authenticatable` holds none.
     */
    private function holds(Model $user, string $ability): bool
    {
        return $user instanceof Authenticatable && $this->allowsAbility($user, $ability);
    }

    /**
     * The ability name configured under `keen.abilities.{key}`, or Keen's own.
     */
    private function ability(string $key, string $default): string
    {
        $ability = config('keen.abilities.'.$key);

        return is_string($ability) && $ability !== '' ? $ability : $default;
    }
}
