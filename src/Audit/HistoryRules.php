<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Audit;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Each package's own rule for who may read its history, by package key, in
 * place of the subject's policy, the history Gate ability and Keen's `view`
 * ability. Packages register them from their providers' `boot()` through
 * `Keen::authorizeHistory()`; one shared instance holds them.
 */
final class HistoryRules
{
    /**
     * @var array<string, Closure(?Authenticatable, Model|class-string<Model>|null): mixed>
     */
    private array $rules = [];

    /**
     * Store the package's rule, replacing any it had. The package need not
     * be registered yet.
     *
     * @param  Closure(?Authenticatable, Model|class-string<Model>|null): mixed  $rule
     */
    public function authorize(string $package, Closure $rule): self
    {
        $this->rules[$package] = $rule;

        return $this;
    }

    /**
     * Whether the package stored a rule.
     */
    public function decides(string $package): bool
    {
        return isset($this->rules[$package]);
    }

    /**
     * Whether the package's rule lets the user read about the subject (a
     * model, its class once the model is gone, or null for the whole
     * history). Without a rule, it does; a rule answering anything but
     * `true` refuses.
     *
     * @param  Model|class-string<Model>|null  $subject
     */
    public function allows(string $package, ?Authenticatable $user, Model|string|null $subject = null): bool
    {
        $rule = $this->rules[$package] ?? null;

        return $rule === null || $rule($user, $subject) === true;
    }
}
