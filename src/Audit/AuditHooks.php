<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Audit;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * What packages teach the audit log about their own models and events.
 *
 * Packages register hooks from their service providers' `boot()`, on the one
 * shared instance (`app(AuditHooks::class)`), and Keen reads them when it
 * records. Every hook is optional.
 *
 *     $hooks->label(RoleModel::class, fn (RoleModel $role) => $role->name);
 *     $hooks->snapshot(RoleModel::class, fn (RoleModel $role) => ['permissions' => ...]);
 *     $hooks->context(fn (object $event, ?Model $subject) => ['impersonator' => ...]);
 *     $hooks->scope(fn (object $event, array $models, ?Model $subject) => $organization);
 *     $hooks->redactFor(RoleModel::class, 'invite_email');
 *     $hooks->redactEverywhere('client_secret');
 *
 * Redaction is scoped: `redactFor()` hides fields only in entries about its
 * own models, so a package never hides another package's field of the same
 * name. `redactEverywhere()` is the explicit global rule, for names that are
 * secret wherever they appear. A plain name matches that key at any depth; a
 * dotted name (`address.line1`) matches only that path from the root.
 */
final class AuditHooks
{
    /**
     * @var array<class-string, Closure(Model): ?string>
     */
    private array $labels = [];

    /**
     * @var array<class-string, list<Closure(Model): array<string, mixed>>>
     */
    private array $snapshots = [];

    /**
     * @var list<Closure(object, array<string, Model>): ?Model>
     */
    private array $subjects = [];

    /**
     * @var list<Closure(object, ?Model): array<string, mixed>>
     */
    private array $contexts = [];

    /**
     * @var list<Closure(object, array<string, Model>, ?Model): ?Model>
     */
    private array $scopes = [];

    /**
     * @var list<string>
     */
    private array $redacted = [];

    /**
     * @var array<class-string<Model>, list<string>>
     */
    private array $redactedFor = [];

    /**
     * How to name a model of this class, or a subclass, in an entry.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @param  Closure(TModel): ?string  $label
     */
    public function label(string $class, Closure $label): self
    {
        /** @var Closure(Model): ?string $label */
        $this->labels[$class] = $label;

        return $this;
    }

    /**
     * Extra fields to snapshot for a model of this class, such as related
     * records whose changes belong in its diff.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @param  Closure(TModel): array<string, mixed>  $snapshot
     */
    public function snapshot(string $class, Closure $snapshot): self
    {
        /** @var Closure(Model): array<string, mixed> $snapshot */
        $this->snapshots[$class][] = $snapshot;

        return $this;
    }

    /**
     * Pick an entry's subject from an event's models. The first hook to
     * return a model wins; return null to leave the choice to the next.
     *
     * @param  Closure(object, array<string, Model>): ?Model  $subject
     */
    public function subject(Closure $subject): self
    {
        $this->subjects[] = $subject;

        return $this;
    }

    /**
     * Add context to every entry, such as who is impersonating.
     *
     * @param  Closure(object, ?Model): array<string, mixed>  $context
     */
    public function context(Closure $context): self
    {
        $this->contexts[] = $context;

        return $this;
    }

    /**
     * Name the model an entry is scoped to - an organization, a tenant - so
     * the log can be read per scope. The first hook to return a model wins.
     *
     * @param  Closure(object, array<string, Model>, ?Model): ?Model  $scope
     */
    public function scope(Closure $scope): self
    {
        $this->scopes[] = $scope;

        return $this;
    }

    /**
     * Fields whose values never reach the log in entries about a model of
     * this class or a subclass: its snapshots (so its diffs) and the changes
     * and context of entries whose subject it is. A redacted field still
     * shows that it changed.
     *
     * @param  class-string<Model>  $class
     */
    public function redactFor(string $class, string ...$fields): self
    {
        $this->redactedFor[$class] = array_values(array_unique([...$this->redactedFor[$class] ?? [], ...$fields]));

        return $this;
    }

    /**
     * Fields whose values never reach the log in any entry, whatever its
     * subject. Use it only for names that are secret wherever they appear,
     * such as credentials; anything else belongs in `redactFor()`.
     */
    public function redactEverywhere(string ...$fields): self
    {
        $this->redacted = array_values(array_unique([...$this->redacted, ...$fields]));

        return $this;
    }

    /**
     * Fields whose values never reach the log in any entry, whatever its
     * subject: the same as `redactEverywhere()`.
     *
     * @deprecated Redacts across every package's entries. Use `redactFor()`
     *             for a package's own models, or `redactEverywhere()` when a
     *             name is secret everywhere. Removed in the next major.
     */
    public function redact(string ...$fields): self
    {
        return $this->redactEverywhere(...$fields);
    }

    public function labelFor(Model $model): ?string
    {
        foreach ($this->labels as $class => $label) {
            if ($model instanceof $class) {
                return $label($model);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshotFor(Model $model): array
    {
        $extra = [];

        foreach ($this->snapshots as $class => $snapshots) {
            if ($model instanceof $class) {
                foreach ($snapshots as $snapshot) {
                    $extra = [...$extra, ...$snapshot($model)];
                }
            }
        }

        return $extra;
    }

    /**
     * @param  array<string, Model>  $models
     */
    public function subjectFor(object $event, array $models): ?Model
    {
        foreach ($this->subjects as $subject) {
            $model = $subject($event, $models);

            if ($model !== null) {
                return $model;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function contextFor(object $event, ?Model $subject): array
    {
        $context = [];

        foreach ($this->contexts as $provider) {
            $context = [...$context, ...$provider($event, $subject)];
        }

        return $context;
    }

    /**
     * @param  array<string, Model>  $models
     */
    public function scopeFor(object $event, array $models, ?Model $subject): ?Model
    {
        foreach ($this->scopes as $scope) {
            $model = $scope($event, $models, $subject);

            if ($model !== null) {
                return $model;
            }
        }

        return null;
    }

    /**
     * The fields redacted in every entry.
     *
     * @return list<string>
     */
    public function redacted(): array
    {
        return $this->redacted;
    }

    /**
     * The fields redacted in entries about this model or class: the global
     * ones plus those registered for its class or a parent class.
     *
     * @param  Model|class-string  $subject
     * @return list<string>
     */
    public function redactedFor(Model|string $subject): array
    {
        $fields = $this->redacted;

        foreach ($this->redactedFor as $class => $scoped) {
            if (is_a($subject, $class, true)) {
                $fields = [...$fields, ...$scoped];
            }
        }

        return array_values(array_unique($fields));
    }
}
