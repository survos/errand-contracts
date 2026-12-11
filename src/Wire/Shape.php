<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Wire;

use Survos\ErrandContracts\WireShape;

/**
 * Reflects a DTO's constructor into the wire properties that WireCodec reads and writes and
 * ContractExporter describes. Both use this one description, so the bytes and the schema cannot disagree.
 *
 * Arrays must be documented on the constructor: `list<string>`, `list<\Fqcn>` (or a class in the DTO's
 * namespace), `array<string, string>`, `array<string, int|float>`. Anything the wire cannot carry the
 * same way in PHP, Python and JavaScript throws.
 */
final class Shape
{
    /** @var array<class-string, list<Prop>> */
    private static array $cache = [];

    /**
     * @param class-string $class
     *
     * @return list<Prop>
     */
    public static function props(string $class): array
    {
        if (isset(self::$cache[$class])) {
            return self::$cache[$class];
        }

        $reflection = new \ReflectionClass($class);
        $constructor = $reflection->getConstructor();
        $docTypes = self::docParamTypes($constructor?->getDocComment() ?: '');
        $props = [];
        foreach ($constructor?->getParameters() ?? [] as $param) {
            $where = $class.'::$'.$param->getName();
            $type = self::type($param->getType(), $docTypes[$param->getName()] ?? null, $reflection, $where);
            $hasDefault = $param->isDefaultValueAvailable();
            $props[] = new Prop($param->getName(), self::snake($param->getName()), $type, $hasDefault, $hasDefault ? $param->getDefaultValue() : null);
        }

        return self::$cache[$class] = $props;
    }

    /** @param class-string $class */
    public static function wireShape(string $class): ?WireShape
    {
        $attributes = new \ReflectionClass($class)->getAttributes(WireShape::class);

        return [] === $attributes ? null : $attributes[0]->newInstance();
    }

    public static function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    private static function type(?\ReflectionType $type, ?string $docType, \ReflectionClass $owner, string $where): TypeRef
    {
        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException($where.': only single, optionally nullable types are allowed on the wire.');
        }
        $nullable = $type->allowsNull();
        $name = $type->getName();

        return match (true) {
            \in_array($name, ['string', 'int', 'float', 'bool'], true) => new TypeRef(TypeRef::SCALAR, $name, $nullable),
            'array' === $name => self::arrayType($docType, $owner, $nullable, $where),
            enum_exists($name) => self::enumType($name, $nullable, $where),
            class_exists($name) => new TypeRef(TypeRef::OBJECT, $name, $nullable),
            default => throw new \LogicException($where.': type '.$name.' is not allowed on the wire.'),
        };
    }

    private static function enumType(string $class, bool $nullable, string $where): TypeRef
    {
        if ('string' !== (string) new \ReflectionEnum($class)->getBackingType()) {
            throw new \LogicException($where.': '.$class.' must be a string-backed enum.');
        }

        return new TypeRef(TypeRef::ENUM, $class, $nullable);
    }

    private static function arrayType(?string $docType, \ReflectionClass $owner, bool $nullable, string $where): TypeRef
    {
        if (null !== $docType && preg_match('/^list<\s*([\\\\\w]+)\s*>$/', $docType, $m)) {
            $item = match ($m[1]) {
                'string', 'int', 'float', 'bool' => new TypeRef(TypeRef::SCALAR, $m[1]),
                default => self::classItem($m[1], $owner, $where),
            };

            return new TypeRef(TypeRef::LIST, 'list', $nullable, $item);
        }
        if (null !== $docType && preg_match('/^array<\s*string\s*,\s*([a-z|]+)\s*>$/', $docType, $m)) {
            $values = explode('|', $m[1]);
            $item = match (true) {
                $values === ['string'] => new TypeRef(TypeRef::SCALAR, 'string'),
                $values === ['int'] => new TypeRef(TypeRef::SCALAR, 'int'),
                $values === ['bool'] => new TypeRef(TypeRef::SCALAR, 'bool'),
                [] === array_diff($values, ['int', 'float']) => new TypeRef(TypeRef::SCALAR, 'number'),
                default => throw new \LogicException($where.': unsupported map value type '.$m[1].'.'),
            };

            return new TypeRef(TypeRef::MAP, 'map', $nullable, $item);
        }

        throw new \LogicException($where.': arrays must be documented as list<X> or array<string, scalar>.');
    }

    private static function classItem(string $name, \ReflectionClass $owner, string $where): TypeRef
    {
        $class = self::resolve($name, $owner);
        if (enum_exists($class)) {
            return self::enumType($class, false, $where);
        }
        if (!class_exists($class)) {
            throw new \LogicException($where.': list item '.$name.' is not a class.');
        }

        return new TypeRef(TypeRef::OBJECT, $class);
    }

    /** Resolves a docblock class name as PHP would: leading backslash, a `use` import, or the owner's namespace. */
    private static function resolve(string $name, \ReflectionClass $owner): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }
        [$first] = explode('\\', $name, 2);
        $source = (string) file_get_contents((string) $owner->getFileName());
        preg_match_all('/^use\s+([\\\\\w]+)(?:\s+as\s+(\w+))?\s*;/m', $source, $uses, \PREG_SET_ORDER);
        foreach ($uses as $use) {
            $alias = ($use[2] ?? '') !== '' ? $use[2] : substr($use[1], (int) strrpos($use[1], '\\') + 1);
            if ($alias === $first) {
                return $use[1].substr($name, \strlen($first));
            }
        }

        return $owner->getNamespaceName().'\\'.$name;
    }

    /** @return array<string, string> param name => documented type */
    private static function docParamTypes(string $doc): array
    {
        preg_match_all('/@param\s+(\S+(?:\s*,\s*\S+)?)\s+\$(\w+)/', $doc, $matches, \PREG_SET_ORDER);
        $out = [];
        foreach ($matches as $m) {
            $out[$m[2]] = (string) preg_replace('/\s+/', ' ', $m[1]);
        }

        return $out;
    }
}
