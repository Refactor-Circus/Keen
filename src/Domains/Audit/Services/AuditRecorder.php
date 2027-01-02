<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Services;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keen\Contracts\UnauditedActionEvent;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Contracts\ReadActionEvent;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;
use ReflectionObject;
use ReflectionProperty;
use stdClass;

/**
 * Turns every package's action events into audit entries.
 *
 * The starting event snapshots the model the action is about to touch; the
 * finished event diffs it against its new state and appends the entry. Reads
 * (`*Listed`, `*Shown`) and per-row steps (`UnauditedActionEvent`) are not
 * recorded. A failed event drops the snapshot, and is recorded only while
 * `keen.failures` is on.
 *
 * The entry's source is the package that owns the event class. Its subject is
 * the one the event names through `Auditable`, else the one a package's
 * `AuditHooks::subject()` picks, else the event's first model.
 *
 * Bound per request: snapshots must not outlive it.
 */
final class AuditRecorder
{
    /** @var array<int, string> */
    private const array READ_VERBS = ['Listed', 'Shown', 'Listing', 'Showing'];

    /**
     * The most snapshots kept at once. One whose action announces neither
     * its finish nor its failure is never taken back; in a long-running
     * command the oldest go first rather than piling up.
     */
    public const int MAX_SNAPSHOTS = 1000;

    /** @var array<string, array<string, mixed>> */
    private array $snapshots = [];

    /**
     * The starting event each snapshot was taken for, by the same key.
     *
     * @var array<string, class-string>
     */
    private array $startedBy = [];

    /**
     * How many actions of each package started while it was audited and have
     * not ended yet, by package key.
     *
     * @var array<string, int>
     */
    private array $open = [];

    public function __construct(
        private readonly Snapshots $snapshotter,
        private readonly Labels $labels,
        private readonly AuditLog $log,
        private readonly Surface $surface,
        private readonly AuditHooks $hooks,
        private readonly PackageRegistry $packages,
        private readonly Repository $config,
        private readonly Keen $keen,
    ) {}

    public function starting(ActionStartingEvent $event): void
    {
        if ($this->ignores($event) || ! $this->audits($event)) {
            return;
        }

        $package = $this->packages->for($event)?->key;

        if ($package !== null) {
            $this->open[$package] = ($this->open[$package] ?? 0) + 1;
        }

        $subject = $this->subject($event, $this->models($event));

        // Read back from the database, as the finished side is, so columns
        // filled by database defaults never show as changes.
        if ($subject === null || ! $subject->exists || isset($this->snapshots[$this->key($subject)])) {
            return;
        }

        if (count($this->snapshots) >= self::MAX_SNAPSHOTS) {
            $this->forget(array_key_first($this->snapshots));
        }

        $this->snapshots[$this->key($subject)] = $this->snapshotter->of($subject->fresh() ?? $subject);
        $this->startedBy[$this->key($subject)] = $event::class;
    }

    /**
     * Forget what the action was about to change and, while `keen.failures`
     * is on, record that it failed: `product.updating_failed`, with the
     * exception's class. Never its message, nor the event's other values,
     * which a finished event would not have carried: either may hold input
     * nobody chose to keep.
     */
    public function failed(ActionFailedEvent $event): void
    {
        if ($this->ignores($event) || ! $this->closes($event)) {
            return;
        }

        $models = $this->models($event);
        $subject = $this->subject($event, $models);

        // An inner action on the same record may fail while the outer one
        // carries on; only the action that took the snapshot drops it.
        if ($subject !== null && ($this->startedBy[$this->key($subject)] ?? null) === $this->startingClass($event)) {
            $this->forget($this->key($subject));
        }

        if ($this->config->get('keen.failures') !== true) {
            return;
        }

        $this->write(
            source: $this->packages->for($event)->key ?? AuditEntryModel::SOURCE_APP,
            action: $this->failedAction($event),
            subject: $subject,
            context: [
                ...$this->related($models, $subject),
                ...($event instanceof Auditable ? $event->auditContext() : []),
                'exception' => $event->exception::class,
            ],
            scope: $this->hooks->scopeFor($event, $models, $subject),
            event: $event,
        );
    }

    public function finished(ActionFinishedEvent $event): void
    {
        if ($this->ignores($event) || ! $this->closes($event)) {
            return;
        }

        [$noun, $verb] = $this->name($event);
        $models = $this->models($event);
        $subject = $this->subject($event, $models);

        $context = [
            ...$this->context($event, $subject),
            ...($event instanceof Auditable ? $event->auditContext() : []),
        ];

        $this->write(
            source: $this->packages->for($event)->key ?? AuditEntryModel::SOURCE_APP,
            action: $noun.'.'.$verb,
            subject: $subject,
            changes: $subject === null ? [] : $this->changes($subject, $verb),
            context: $context,
            scope: $this->hooks->scopeFor($event, $models, $subject),
            event: $event,
        );
    }

    /**
     * Append one entry, filling in who made it, through which surface, and
     * the context every package adds.
     *
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     * @param  array<string, mixed>  $context
     */
    public function write(
        string $source,
        string $action,
        ?Model $subject = null,
        array $changes = [],
        array $context = [],
        ?Model $scope = null,
        ?Model $actor = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $subjectLabel = null,
        ?object $event = null,
    ): AuditEntryModel {
        $surface = $this->surface->current();
        $request = in_array($surface, ['cli', 'code', 'cortex'], true) ? null : $this->surface->request();
        $actor ??= $this->surface->actor();
        $context = [...$context, ...$this->hooks->contextFor($event ?? new stdClass, $subject)];
        $subjectClass = $this->subjectClass($subject, $subjectType);

        return $this->log->append([
            'source' => $source,
            'action' => $action,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor === null ? null : (string) $actor->getKey(),
            'actor_label' => $actor === null ? null : $this->labels->for($actor),
            'subject_type' => $subject?->getMorphClass() ?? $subjectType,
            'subject_id' => $subject === null ? $subjectId : (string) $subject->getKey(),
            'subject_label' => $subject === null ? $subjectLabel : $this->labels->for($subject),
            'scope_type' => $scope?->getMorphClass(),
            'scope_id' => $scope === null ? null : (string) $scope->getKey(),
            'surface' => $surface,
            'ip' => $request?->ip(),
            'user_agent' => $request === null ? null : Str::limit((string) $request->userAgent(), 500, ''),
            'changes' => $this->snapshotter->redactChanges($changes, $subjectClass),
            'context' => $this->snapshotter->redact($context, $subjectClass),
        ]);
    }

    /**
     * The class whose scoped redaction rules apply to an entry: its subject
     * model's, else the class its subject type names (directly or through
     * the morph map). Null leaves only the global rules.
     *
     * @return class-string|null
     */
    private function subjectClass(?Model $subject, ?string $subjectType): ?string
    {
        if ($subject !== null) {
            return $subject::class;
        }

        if ($subjectType === null) {
            return null;
        }

        $class = Relation::getMorphedModel($subjectType) ?? $subjectType;

        return class_exists($class) ? $class : null;
    }

    /**
     * A create lists every field as new and a delete every field as gone;
     * anything else diffs against the snapshot taken when the action started.
     * A model with no snapshot records no field changes.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function changes(Model $subject, string $verb): array
    {
        $key = $this->key($subject);
        $before = $this->snapshots[$key] ?? null;
        $this->forget($key);

        return match (true) {
            $verb === 'created' => $this->snapshotter->diff([], $this->snapshotter->of($subject)),
            $verb === 'deleted' => $before === null ? [] : $this->snapshotter->diff($before, []),
            $before === null => [],
            default => $this->snapshotter->diff($before, $this->snapshotter->of($subject->fresh() ?? $subject)),
        };
    }

    /**
     * Reads, Keen's own actions, and anything `keen.ignore` names are not
     * recorded.
     */
    private function ignores(object $event): bool
    {
        $package = $this->packages->for($event);

        if ($package?->key === 'keen') {
            return true;
        }

        /** @var array<int, string> $ignored */
        $ignored = (array) $this->config->get('keen.ignore', []);

        if (in_array($event::class, $ignored, true) || ($package !== null && in_array($package->key, $ignored, true))) {
            return true;
        }

        if ($event instanceof ReadActionEvent || $event instanceof UnauditedActionEvent) {
            return true;
        }

        foreach (self::READ_VERBS as $verb) {
            if (Str::endsWith(class_basename($event), [$verb.'ActionEvent', $verb.'FailedActionEvent'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the event's package is audited: its `keen` feature, or
     * `{key}.audit.enabled`, is on and the trail is available. Asked after
     * `ignores()`, since a flag may take a query.
     */
    private function audits(object $event): bool
    {
        $package = $this->packages->for($event);

        return $package === null || $this->keen->audits($package);
    }

    /**
     * Whether to record the end of an action: when its package is audited,
     * or was when the action started. So the change that turns a package's
     * own auditing off is still recorded.
     */
    private function closes(object $event): bool
    {
        $package = $this->packages->for($event)?->key;
        $open = $package === null ? 0 : ($this->open[$package] ?? 0);

        if ($open > 0) {
            $this->open[$package] = $open - 1;

            return true;
        }

        return $this->audits($event);
    }

    /**
     * `UserSuspendedActionEvent` => ['user', 'suspended'];
     * `TeamMemberAddedActionEvent` => ['team_member', 'added'].
     *
     * @return array{0: string, 1: string}
     */
    private function name(object $event): array
    {
        $words = explode(' ', Str::headline(Str::beforeLast(class_basename($event), 'ActionEvent')));
        $verb = strtolower((string) array_pop($words));

        return [Str::snake(implode('', $words)), $verb];
    }

    /**
     * @return array<string, Model>
     */
    private function models(object $event): array
    {
        $models = [];

        foreach ((new ReflectionObject($event))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($event);

            if ($value instanceof Model) {
                $models[$property->getName()] = $value;
            }
        }

        return $models;
    }

    /**
     * @param  array<string, Model>  $models
     */
    private function subject(object $event, array $models): ?Model
    {
        if ($event instanceof Auditable) {
            return $event->auditSubject();
        }

        return $this->hooks->subjectFor($event, $models) ?? ($models === [] ? null : reset($models));
    }

    /**
     * The event's other models and scalar values, by property name.
     *
     * @return array<string, mixed>
     */
    private function context(object $event, ?Model $subject): array
    {
        $context = [];

        foreach ((new ReflectionObject($event))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($event);
            $name = $property->getName();

            if ($value instanceof Model) {
                if ($subject !== null && $value->is($subject)) {
                    continue;
                }

                $context[$name] = $this->reference($value);
            } elseif (is_scalar($value) || is_array($value)) {
                $context[$name] = $value;
            }
        }

        return $context;
    }

    /**
     * The event's models other than its subject, by property name.
     *
     * @param  array<string, Model>  $models
     * @return array<string, array{type: string, id: string, label: string|null}>
     */
    private function related(array $models, ?Model $subject): array
    {
        return array_map($this->reference(...), array_filter($models, fn (Model $model): bool => $subject === null || ! $model->is($subject)));
    }

    /**
     * @return array{type: string, id: string, label: string|null}
     */
    private function reference(Model $model): array
    {
        return ['type' => $model->getMorphClass(), 'id' => (string) $model->getKey(), 'label' => $this->labels->for($model)];
    }

    /**
     * `ProductUpdatingFailedActionEvent` => 'product.updating_failed'.
     */
    private function failedAction(ActionFailedEvent $event): string
    {
        $words = explode(' ', Str::headline(Str::beforeLast(Str::beforeLast(class_basename($event), 'ActionEvent'), 'Failed')));
        $verb = strtolower((string) array_pop($words));

        return Str::snake(implode('', $words)).'.'.$verb.'_failed';
    }

    /**
     * The starting event a failed one belongs to, by the suite's naming.
     */
    private function startingClass(ActionFailedEvent $event): string
    {
        return Str::replaceLast('FailedActionEvent', 'ActionEvent', $event::class);
    }

    private function forget(string $key): void
    {
        unset($this->snapshots[$key], $this->startedBy[$key]);
    }

    private function key(Model $model): string
    {
        return $model::class.':'.$model->getKey();
    }
}
