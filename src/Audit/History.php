<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Audit;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;
use RefactorCircus\Keen\Support\Authorization\KeenAbilities;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * A package's own audit history, as Keen serves it on the package's JSON API
 * and MCP server.
 *
 * Both surfaces validate with `rules()`, authorize with `allows()` and read
 * with `page()`, so every package's history endpoint and tool agree.
 */
final readonly class History
{
    /**
     * The default name of the Gate ability that guards reading a package's
     * whole history, when an application defines it (`keen.abilities.history`
     * names another). Reading one model's history asks `view` on that model
     * first.
     */
    public const string ABILITY = 'viewAuditLog';

    public function __construct(
        private AuditTrail $trail,
        private Gate $gate,
    ) {}

    /**
     * History pages by cursor, newest first.
     */
    public static function pagination(): Pagination
    {
        return Pagination::cursor(default: 25);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'subject_type' => ['nullable', 'string', 'max:191', 'required_with:subject_id'],
            'subject_id' => ['nullable', 'string', 'max:191', 'required_with:subject_type'],
            'action' => ['nullable', 'string', 'max:191'],
        ] + self::pagination()->rules();
    }

    public function available(): bool
    {
        return $this->trail->available();
    }

    /**
     * Whether the user may read this history, decided by the first of these
     * that applies:
     *
     * 1. no, while the package authorizes and the user is a guest;
     * 2. the package's own rule (`Keen::authorizeHistory()`), handed the
     *    subject the input names: its model, its class once the model is
     *    gone, or null;
     * 3. for a subject whose model has a policy, `view` on the model or
     *    `viewAny` on its class;
     * 4. for a subject, yes while the package's authorization is off - its
     *    whole history is never read this way;
     * 5. the Gate ability `keen.abilities.history` names (`viewAuditLog` by
     *    default), when the Gate defines it, asked with the package key;
     * 6. Keen's own `view` ability (`keen.abilities.view`), through the bound
     *    `Permissions`.
     *
     * @param  array<string, mixed>  $input
     */
    public function allows(Package $package, ?Authenticatable $user, array $input): bool
    {
        $authorizer = Authorizer::for($package);

        if (! $authorizer->authenticated($user)) {
            return false;
        }

        $subject = $this->subject($input);
        $rules = app(HistoryRules::class);

        if ($rules->decides($package->key)) {
            return $rules->allows($package->key, $user, $subject);
        }

        if ($subject !== null) {
            if ($this->gate->getPolicyFor($subject) !== null) {
                return $this->gate->forUser($user)->allows($subject instanceof Model ? 'view' : 'viewAny', [$subject]);
            }

            if (! $authorizer->enabled()) {
                return true;
            }
        }

        $config = app(Repository::class);
        $ability = $config->get('keen.abilities.history', self::ABILITY);

        if (is_string($ability) && $ability !== '' && $this->gate->has($ability)) {
            return $this->gate->forUser($user)->allows($ability, [$package->key]);
        }

        $view = $config->get('keen.abilities.view');

        return app(Permissions::class)->allows($user, is_string($view) && $view !== '' ? $view : KeenAbilities::VIEW);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function page(Package $package, array $validated): AuditPage
    {
        return $this->trail->entries(AuditFilter::make()
            ->source($package->key)
            ->subjectKey($this->string($validated, 'subject_type'), $this->string($validated, 'subject_id'))
            ->action($this->string($validated, 'action'))
            ->cursor($this->string($validated, 'cursor'))
            ->limit(is_numeric($validated['per_page'] ?? null) ? (int) $validated['per_page'] : self::pagination()->default));
    }

    /**
     * The model the input names, its class once the model is gone, or null
     * when the input names none or an unknown type.
     *
     * @param  array<string, mixed>  $input
     * @return Model|class-string<Model>|null
     */
    private function subject(array $input): Model|string|null
    {
        $type = $this->string($input, 'subject_type');
        $id = $this->string($input, 'subject_id');

        if ($type === null || $id === null) {
            return null;
        }

        $class = Relation::getMorphedModel($type) ?? $type;

        if (! is_a($class, Model::class, true)) {
            return null;
        }

        return $class::query()->find($id) ?? $class;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function string(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }
}
