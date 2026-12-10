<?php

declare(strict_types=1);

use RefactorCircus\Keen\Audit\Data\AuditEntry;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Audit\NullAuditTrail;

/**
 * The public face of a class, one line per part: its modifiers and
 * interfaces, then its public constants, properties and methods, each with
 * the types, names and defaults a caller relies on. Sorted, so the order
 * members are declared in does not matter.
 *
 * @param  class-string  $class
 * @return list<string>
 */
function publicSurface(string $class): array
{
    $reflection = new ReflectionClass($class);

    $lines = [surfaceLine([
        $reflection->isFinal() ? 'final' : '',
        $reflection->isReadOnly() ? 'readonly' : '',
        $reflection->isInterface() ? 'interface' : 'class',
        implode(', ', $reflection->getInterfaceNames()),
    ])];

    foreach ($reflection->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
        $lines[] = 'const '.$constant->getName().' = '.json_encode($constant->getValue());
    }

    foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
        $lines[] = surfaceLine([
            'public',
            $property->isPrivateSet() ? 'private(set)' : '',
            $property->isReadOnly() ? 'readonly' : '',
            $property->isStatic() ? 'static' : '',
            surfaceType($property->getType(), $class),
            '$'.$property->getName(),
            $property->hasDefaultValue() ? '= '.json_encode($property->getDefaultValue()) : '',
        ]);
    }

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class) {
            continue;
        }

        $parameters = array_map(
            fn (ReflectionParameter $parameter): string => surfaceLine([
                surfaceType($parameter->getType(), $class),
                '$'.$parameter->getName(),
                $parameter->isDefaultValueAvailable() ? '= '.json_encode($parameter->getDefaultValue()) : '',
            ]),
            $method->getParameters(),
        );

        $lines[] = ($method->isStatic() ? 'static ' : '').'function '.$method->getName().'('.implode(', ', $parameters).')'
            .($method->hasReturnType() ? ': '.surfaceType($method->getReturnType(), $class) : '');
    }

    sort($lines);

    return $lines;
}

/**
 * The non-empty parts, joined by single spaces.
 *
 * @param  list<string>  $parts
 */
function surfaceLine(array $parts): string
{
    return implode(' ', array_filter($parts, fn (string $part): bool => $part !== ''));
}

/**
 * A type as declared: the class's own name as `self`, and union members
 * sorted, since reflection resolves `self` and orders unions its own way.
 *
 * @param  class-string  $class
 */
function surfaceType(?ReflectionType $type, string $class): string
{
    if ($type instanceof ReflectionUnionType) {
        $names = array_map(fn (ReflectionType $member): string => surfaceType($member, $class), $type->getTypes());
        sort($names);

        return implode('|', $names);
    }

    $name = (string) $type;

    return match ($name) {
        $class => 'self',
        '?'.$class => '?self',
        default => $name,
    };
}

/**
 * @param  list<string>  $lines
 * @return list<string>
 */
function sortedSurface(array $lines): array
{
    sort($lines);

    return $lines;
}

it('keeps History\'s public surface', function (): void {
    expect(publicSurface(History::class))->toBe(sortedSurface([
        'final readonly class',
        'const ABILITY = "viewAuditLog"',
        'function __construct(RefactorCircus\Keen\Audit\Contracts\AuditTrail $trail, Illuminate\Contracts\Auth\Access\Gate $gate)',
        'static function pagination(): RefactorCircus\Keystone\Pagination\Pagination',
        'static function rules(): array',
        'function available(): bool',
        'function allows(RefactorCircus\Keystone\Packages\Package $package, ?Illuminate\Contracts\Auth\Authenticatable $user, array $input): bool',
        'function page(RefactorCircus\Keystone\Packages\Package $package, array $validated): RefactorCircus\Keen\Audit\Data\AuditPage',
    ]));
});

it('keeps AuditEntry\'s public surface', function (): void {
    expect(publicSurface(AuditEntry::class))->toBe(sortedSurface([
        'final class Illuminate\Contracts\Support\Arrayable',
        'public private(set) int|string $id',
        'public private(set) string $source',
        'public private(set) string $action',
        'public private(set) string $surface',
        'public private(set) Carbon\CarbonImmutable $createdAt',
        'public private(set) ?string $actorId',
        'public private(set) ?string $actorLabel',
        'public private(set) ?string $subjectType',
        'public private(set) ?string $subjectId',
        'public private(set) ?string $subjectLabel',
        'public private(set) array $changes',
        'public private(set) array $context',
        'function __construct(int|string $id, string $source, string $action, string $surface, Carbon\CarbonImmutable $createdAt, ?string $actorId = null, ?string $actorLabel = null, ?string $subjectType = null, ?string $subjectId = null, ?string $subjectLabel = null, array $changes = [], array $context = [])',
        'function toArray(): array',
    ]));
});

it('keeps AuditFilter\'s public surface', function (): void {
    expect(publicSurface(AuditFilter::class))->toBe(sortedSurface([
        'final class',
        'public private(set) ?string $source = null',
        'public private(set) ?string $subjectType = null',
        'public private(set) ?string $subjectId = null',
        'public private(set) ?string $scopeType = null',
        'public private(set) ?string $scopeId = null',
        'public private(set) ?string $action = null',
        'public private(set) ?string $actorId = null',
        'public private(set) int $limit = 25',
        'public private(set) ?string $cursor = null',
        'static function make(): self',
        'function source(?string $source): self',
        'function subject(?Illuminate\Database\Eloquent\Model $subject): self',
        'function subjectKey(?string $type, ?string $id): self',
        'function scope(?Illuminate\Database\Eloquent\Model $scope): self',
        'function action(?string $action): self',
        'function actorId(?string $actorId): self',
        'function limit(int $limit): self',
        'function cursor(?string $cursor): self',
    ]));
});

it('keeps AuditPage\'s public surface', function (): void {
    expect(publicSurface(AuditPage::class))->toBe(sortedSurface([
        'final class Illuminate\Contracts\Support\Arrayable',
        'public private(set) array $entries',
        'public private(set) ?string $nextCursor',
        'function __construct(array $entries = [], ?string $nextCursor = null)',
        'function isEmpty(): bool',
        'function toArray(): array',
    ]));
});

it('keeps NullAuditTrail\'s public surface', function (): void {
    expect(publicSurface(NullAuditTrail::class))->toBe(sortedSurface([
        'final class RefactorCircus\Keen\Audit\Contracts\AuditTrail',
        'function available(): bool',
        'function entries(RefactorCircus\Keen\Audit\Data\AuditFilter $filter): RefactorCircus\Keen\Audit\Data\AuditPage',
    ]));
});
