<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Services;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Keen\Audit\AuditHooks;

/**
 * Point-in-time copies of models for the audit log, and the diff between two.
 *
 * A snapshot is the model's attributes plus whatever its package adds through
 * `AuditHooks::snapshot()` (related records whose changes belong in its diff).
 *
 * Secrets never leave this class: a redacted field is kept only as a hash, so
 * a change is still detected, and written to the log as `[redacted]`.
 *
 * Which fields are secret depends on the subject: the built-in names, the
 * global rules (`AuditHooks::redactEverywhere()`, `keen.redact` list entries)
 * and the rules scoped to the subject's class (`AuditHooks::redactFor()`,
 * `keen.redact` class keys). A plain name matches a key at any depth; a
 * dotted name matches only that path from the root.
 */
final class Snapshots
{
    public const string REDACTED = '[redacted]';

    private const string SECRET = "\0secret:";

    /** @var array<int, string> */
    private const array ALWAYS_REDACTED = ['password', 'remember_token', 'token_hash', 'token', 'client_secret', 'private_key', 'secret'];

    /** @var array<int, string> */
    private const array IGNORED = ['created_at', 'updated_at'];

    /**
     * The secret names as a set per subject class ('' for no subject), with
     * the hook and config lists each was built from, so a set is rebuilt only
     * when either changes.
     *
     * @var array<string, array{0: list<string>, 1: mixed, 2: array<string, true>}>
     */
    private array $secrets = [];

    public function __construct(
        private readonly Repository $config,
        private readonly AuditHooks $hooks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Model $model): array
    {
        $class = $model::class;
        $values = $this->attributes($model, $class);

        foreach ($this->hooks->snapshotFor($model) as $key => $value) {
            $values[$key] = $this->isSecret($key, $class) ? $this->secret($value) : $this->hashSecrets($this->normalize($value), $class, $key);
        }

        return $values;
    }

    /**
     * Field changes between two snapshots, as `field => [old, new]`.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function diff(array $before, array $after): array
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            if ($old !== $new) {
                $changes[$key] = [$this->reveal($old), $this->reveal($new)];
            }
        }

        ksort($changes);

        return $changes;
    }

    /**
     * Redact secret keys anywhere in caller-supplied data, such as an entry's
     * context, by the rules for a subject of this class (global rules only
     * when null).
     *
     * @param  array<array-key, mixed>  $values
     * @param  class-string|null  $class
     * @return array<array-key, mixed>
     */
    public function redact(array $values, ?string $class = null, string $path = ''): array
    {
        foreach ($values as $key => $value) {
            $at = $path === '' ? (string) $key : $path.'.'.$key;

            if (is_string($key) && $this->isSecret($key, $class, $at)) {
                $values[$key] = is_array($value) ? array_map(fn (): string => self::REDACTED, $value) : self::REDACTED;
            } elseif (is_array($value)) {
                $values[$key] = $this->redact($value, $class, $at);
            }
        }

        return $values;
    }

    /**
     * Redact an entry's `field => [old, new]` changes by the rules for a
     * subject of this class. Paths inside a value start at its field, not at
     * the old/new pair.
     *
     * @param  array<array-key, mixed>  $changes
     * @param  class-string|null  $class
     * @return array<array-key, mixed>
     */
    public function redactChanges(array $changes, ?string $class = null): array
    {
        foreach ($changes as $field => $change) {
            $field = (string) $field;

            if ($this->isSecret($field, $class)) {
                $changes[$field] = is_array($change) ? array_map(fn (): string => self::REDACTED, $change) : self::REDACTED;
            } elseif (is_array($change)) {
                $changes[$field] = array_map(fn (mixed $side): mixed => is_array($side) ? $this->redact($side, $class, $field) : $side, $change);
            }
        }

        return $changes;
    }

    /**
     * Whether a key is secret for a subject of this class: its own name (or
     * last segment), or its full path from the root, is redacted.
     *
     * @param  class-string|null  $class
     */
    public function isSecret(string $key, ?string $class = null, ?string $path = null): bool
    {
        $field = str_contains($key, '.') ? substr($key, (int) strrpos($key, '.') + 1) : $key;
        $secrets = $this->secrets($class);

        return isset($secrets[$field]) || isset($secrets[$key]) || ($path !== null && isset($secrets[$path]));
    }

    /**
     * @param  class-string|null  $class
     * @return array<string, true>
     */
    private function secrets(?string $class): array
    {
        $hooked = $class === null ? $this->hooks->redacted() : $this->hooks->redactedFor($class);
        $configured = $this->config->get('keen.redact', []);
        $cached = $this->secrets[$class ?? ''] ?? null;

        if ($cached === null || $cached[0] !== $hooked || $cached[1] !== $configured) {
            $names = [...self::ALWAYS_REDACTED, ...$hooked, ...$this->configured($configured, $class)];
            $cached = $this->secrets[$class ?? ''] = [$hooked, $configured, array_fill_keys($names, true)];
        }

        return $cached[2];
    }

    /**
     * `keen.redact`: list entries apply to every entry, a class key's names
     * only to subjects of that class or a subclass.
     *
     * @param  class-string|null  $class
     * @return list<string>
     */
    private function configured(mixed $configured, ?string $class): array
    {
        $names = [];

        foreach ((array) $configured as $key => $value) {
            if (is_int($key)) {
                $names = [...$names, ...$this->names($value)];
            } elseif ($class !== null && is_a($class, $key, true)) {
                $names = [...$names, ...$this->names($value)];
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function names(mixed $value): array
    {
        return array_values(array_map(strval(...), array_filter((array) $value, is_scalar(...))));
    }

    /**
     * @param  class-string  $class
     * @return array<string, mixed>
     */
    private function attributes(Model $model, string $class): array
    {
        $values = [];

        foreach (array_keys($model->getAttributes()) as $key) {
            if (in_array($key, self::IGNORED, true)) {
                continue;
            }

            $raw = $model->getAttribute($key);

            $values[$key] = match (true) {
                $this->isSecret($key, $class) => $this->secret($raw),
                // Secrets nested in arrays (e.g. encrypted connection config)
                // are tracked by hash too, so changes show without values.
                is_array($raw) => $this->hashSecrets($this->normalize($raw), $class, $key),
                default => $this->normalize($raw),
            };
        }

        return $values;
    }

    private function secret(mixed $value): ?string
    {
        return $value === null ? null : self::SECRET.hash('sha256', is_scalar($value) ? (string) $value : (string) json_encode($value));
    }

    /**
     * @param  class-string  $class
     */
    private function hashSecrets(mixed $value, string $class, string $path): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $at = $path.'.'.$key;
            $value[$key] = is_string($key) && $this->isSecret($key, $class, $at) && $item !== null
                ? $this->secret($item)
                : $this->hashSecrets($item, $class, $at);
        }

        return $value;
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            is_array($value) => array_map(fn (mixed $item): mixed => $this->normalize($item), $value),
            is_object($value) => (string) json_encode($value),
            default => $value,
        };
    }

    private function reveal(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->reveal($item), $value);
        }

        return is_string($value) && str_starts_with($value, self::SECRET) ? self::REDACTED : $value;
    }
}
