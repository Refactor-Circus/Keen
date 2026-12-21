<?php

declare(strict_types=1);

use RefactorCircus\Keen\Facades\Keen as KeenFacade;
use RefactorCircus\Keen\Keen;

/**
 * A type as a docblock writes it: class names without their namespace,
 * `self` and `static` as the class that declares them, `?T` as `T|null`,
 * `list<T>` as `array`, union members sorted.
 */
function docblockType(string $type, string $self): string
{
    $type = str_starts_with($type, '?') ? substr($type, 1).'|null' : $type;
    $type = (string) preg_replace('/^list<[^<>]+>$/', 'array', $type);

    $members = array_map(function (string $member) use ($self): string {
        $member = in_array($member, ['self', 'static'], true) ? $self : $member;

        return ltrim(str_contains($member, '\\') ? substr($member, (int) strrpos($member, '\\') + 1) : $member, '\\');
    }, explode('|', $type));

    sort($members);

    return implode('|', $members);
}

/**
 * Every public method of `Keen`, as its facade's `@method static` line should
 * read: `ReturnType name(Type $param = default, ...)`.
 *
 * @return array<string, string>
 */
function keenMethods(): array
{
    $methods = [];

    foreach ((new ReflectionClass(Keen::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isConstructor() || $method->isStatic()) {
            continue;
        }

        $parameters = array_map(
            fn (ReflectionParameter $parameter): string => docblockType((string) $parameter->getType(), 'Keen').' $'.$parameter->getName()
                .($parameter->isDefaultValueAvailable() ? ' = '.strtolower((string) json_encode($parameter->getDefaultValue())) : ''),
            $method->getParameters(),
        );

        $methods[$method->getName()] = docblockType((string) $method->getReturnType(), 'Keen').' '.$method->getName().'('.implode(', ', $parameters).')';
    }

    ksort($methods);

    return $methods;
}

/**
 * The facade's `@method static` lines, normalised as `keenMethods()` writes
 * them.
 *
 * @return array<string, string>
 */
function facadeMethods(): array
{
    preg_match_all('/@method\s+static\s+(\S+)\s+(\w+)\((.*)\)\s*$/m', (string) (new ReflectionClass(KeenFacade::class))->getDocComment(), $matches, PREG_SET_ORDER);

    $methods = [];

    foreach ($matches as [, $return, $name, $parameters]) {
        $rendered = array_map(function (string $parameter): string {
            preg_match('/^(\S+)\s+(\$\w+)(?:\s*=\s*(.+))?$/', trim($parameter), $parts);

            return docblockType($parts[1] ?? '', 'Keen').' '.($parts[2] ?? '').(isset($parts[3]) ? ' = '.strtolower(trim($parts[3])) : '');
        }, $parameters === '' ? [] : explode(',', $parameters));

        $methods[$name] = docblockType($return, 'Keen').' '.$name.'('.implode(', ', $rendered).')';
    }

    ksort($methods);

    return $methods;
}

it('documents every public Keen method on the facade, with its signature', function (): void {
    expect(facadeMethods())->toBe(keenMethods());
});

it('documents the history and auditing methods', function (): void {
    expect(array_keys(facadeMethods()))->toContain('record', 'audits', 'authorizeHistory', 'decidesHistory', 'allowsHistory', 'servesHistory', 'historyRoutes', 'historyTools');
});

it('points the facade at Keen', function (): void {
    expect((string) (new ReflectionClass(KeenFacade::class))->getDocComment())->toContain('@see \RefactorCircus\Keen\Keen');
});
