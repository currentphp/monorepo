<?php

declare(strict_types=1);

namespace Current\Tests\Fixtures\Contracts;

use PHPUnit\Framework\Assert;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use ReflectionType;
use Reflector;

/** Captures Current-owned supported signatures without inherited framework machinery. */
final class PhpApi
{
    /** @return array<string, array<string, mixed>> */
    public static function capture(): array
    {
        $root = dirname(__DIR__, 3).'/src';
        $api = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $name = 'Current\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));
            $class = new ReflectionClass($name);
            if (self::internal($class)) {
                continue;
            }
            $parent = $class->getParentClass();
            $interfaces = array_values(array_diff($class->getInterfaceNames(), $parent === false ? [] : $parent->getInterfaceNames()));
            sort($interfaces);
            $api[$name] = [
                'kind' => $class->isInterface() ? 'interface' : ($class->isTrait() ? 'trait' : ($class->isEnum() ? 'enum' : 'class')),
                'final' => $class->isFinal(),
                'abstract' => $class->isAbstract(),
                'readonly' => $class->isReadOnly(),
                'parent' => $parent === false ? null : $parent->getName(),
                'interfaces' => $interfaces,
            ];
            foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $name || $method->isInternal() || self::internal($method)) {
                    continue;
                }
                $parameters = [];
                foreach ($method->getParameters() as $parameter) {
                    $parameters[] = [
                        'name' => $parameter->getName(),
                        'type' => self::type($parameter->getType()),
                        'reference' => $parameter->isPassedByReference(),
                        'variadic' => $parameter->isVariadic(),
                        'optional' => $parameter->isOptional(),
                        'hasDefault' => $parameter->isDefaultValueAvailable(),
                        'default' => $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null,
                    ];
                }
                $api[$name.'::'.$method->getName().'()'] = [
                    'static' => $method->isStatic(),
                    'final' => $method->isFinal(),
                    'abstract' => $method->isAbstract(),
                    'reference' => $method->returnsReference(),
                    'parameters' => $parameters,
                    'return' => self::type($method->getReturnType()),
                ];
            }
            if ($class->isEnum()) {
                $cases = [];
                foreach ($class->getConstants() as $case) {
                    if ($case instanceof \UnitEnum) {
                        $cases[$case->name] = $case instanceof \BackedEnum ? $case->value : null;
                    }
                }
                ksort($cases);
                // Exhaustive consumers make new cases incompatible too.
                $api[$name]['cases'] = $cases;

                continue;
            }
            foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->getDeclaringClass()->getName() === $name && ! self::internal($property)) {
                    $api[$name.'::$'.$property->getName()] = [
                        'type' => self::type($property->getType()),
                        'static' => $property->isStatic(),
                        'readonly' => $property->isReadOnly(),
                    ];
                }
            }
            foreach ($class->getReflectionConstants() as $constant) {
                if ($constant->isPublic() && $constant->getDeclaringClass()->getName() === $name && ! self::internal($constant)) {
                    $api[$name.'::'.$constant->getName()] = ['value' => $constant->getValue()];
                }
            }
        }
        ksort($api);

        return $api;
    }

    /**
     * New symbols can extend the API; existing signatures need explicit review.
     *
     * @param  array<string, array<string, mixed>>  $baseline
     * @param  array<string, array<string, mixed>>  $actual
     */
    public static function assertPreserved(array $baseline, array $actual): void
    {
        foreach ($baseline as $symbol => $contract) {
            Assert::assertArrayHasKey($symbol, $actual, "Supported API removed: {$symbol}");
            Assert::assertSame($contract, $actual[$symbol], "Supported contract changed: {$symbol}");
        }
    }

    private static function internal(Reflector $element): bool
    {
        return str_contains((string) $element->getDocComment(), '@internal');
    }

    private static function type(?ReflectionType $type): ?string
    {
        if ($type === null) {
            return null;
        }
        if ($type instanceof \ReflectionNamedType) {
            return $type->getName().($type->allowsNull() && ! in_array($type->getName(), ['mixed', 'null'], true) ? '|null' : '');
        }
        $types = array_map(self::type(...), $type->getTypes());
        sort($types);

        return implode($type instanceof \ReflectionIntersectionType ? '&' : '|', $types);
    }
}
