<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Wire;

use Survos\ErrandContracts\Errands;
use Survos\ErrandContracts\WireShape;

/**
 * The one mapping between the errand DTOs and wire JSON.
 *
 * Mechanical on purpose, so other languages can be generated rather than hand-kept in sync: every
 * constructor property becomes its snake_case name, nested DTOs become objects, enums their value, and
 * nulls are omitted. `type` and `schema_version` come from the class's #[WireShape] and are checked on
 * decode. Unknown fields are ignored (adding an optional field is not a new version); a missing required
 * field, a wrong type or a broken rule (Checked) is refused.
 *
 * No Symfony Serializer: app-wide normalizer config must never be able to change bytes on this wire.
 */
final class WireCodec
{
    public const int MAX_BODY_BYTES = 1_048_576;

    public function encode(object $message): string
    {
        $shape = Shape::wireShape($message::class) ?? throw new \LogicException($message::class.' is not a #[WireShape] message.');
        if ($message instanceof Checked) {
            $message->check();
        }

        return json_encode(
            ['type' => $shape->type, 'schema_version' => $shape->version, ...$this->normalize($message)],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /**
     * Decodes any registered errand or reply, by its `type`.
     *
     * @throws \InvalidArgumentException for anything that is not a valid message
     */
    public function decode(string $body): object
    {
        $data = $this->parse($body);
        $class = Errands::classFor((string) ($data['type'] ?? ''), $data['schema_version'] ?? null)
            ?? throw new \InvalidArgumentException(\sprintf('Unknown errand type %s v%s.', json_encode($data['type'] ?? null), json_encode($data['schema_version'] ?? null)));

        return $this->build($data, $class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function decodeAs(string $body, string $class): object
    {
        $data = $this->parse($body);
        $shape = WireShape::of($class);
        if (($data['type'] ?? null) !== $shape->type) {
            throw new \InvalidArgumentException('type must be '.$shape->type.'.');
        }
        if (($data['schema_version'] ?? null) !== $shape->version) {
            throw new \InvalidArgumentException('Unsupported schema_version for '.$shape->type.' (expected '.$shape->version.').');
        }

        return $this->build($data, $class);
    }

    /** @return array<string, mixed> */
    public function normalize(object $dto): array
    {
        $out = [];
        foreach (Shape::props($dto::class) as $prop) {
            $value = $dto->{$prop->name};
            if (null === $value) {
                continue;
            }
            $out[$prop->wire] = $this->normalizeValue($value, $prop->type);
        }

        return $out;
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $data
     * @param class-string<T>      $class
     *
     * @return T
     */
    public function denormalize(array $data, string $class, string $path = ''): object
    {
        $args = [];
        foreach (Shape::props($class) as $prop) {
            $where = ltrim($path.'.'.$prop->wire, '.');
            if (!\array_key_exists($prop->wire, $data) || null === $data[$prop->wire]) {
                if ($prop->hasDefault) {
                    continue;
                }
                if ($prop->type->nullable) {
                    $args[$prop->name] = null;
                    continue;
                }
                throw new \InvalidArgumentException($where.' is required.');
            }
            $args[$prop->name] = $this->denormalizeValue($data[$prop->wire], $prop->type, $where);
        }

        try {
            return new \ReflectionClass($class)->newInstanceArgs($args);
        } catch (\TypeError $e) {
            throw new \InvalidArgumentException(($path ?: $class).': '.$e->getMessage(), 0, $e);
        }
    }

    private function normalizeValue(mixed $value, TypeRef $type): mixed
    {
        return match ($type->kind) {
            TypeRef::SCALAR => $value,
            TypeRef::ENUM => $value->value,
            TypeRef::OBJECT => $this->normalize($value),
            TypeRef::LIST => array_map(fn (mixed $v): mixed => $this->normalizeValue($v, $type->item), array_values($value)),
            // An empty map must stay an object on the wire, not become [].
            TypeRef::MAP => [] === $value ? new \stdClass() : $value,
        };
    }

    private function denormalizeValue(mixed $value, TypeRef $type, string $where): mixed
    {
        switch ($type->kind) {
            case TypeRef::SCALAR:
                return $this->scalar($value, $type->name, $where);
            case TypeRef::ENUM:
                if (!\is_string($value) || null === $case = $type->name::tryFrom($value)) {
                    throw new \InvalidArgumentException($where.' must be one of: '.implode(', ', array_map(static fn (\BackedEnum $c): string => (string) $c->value, $type->name::cases())).'.');
                }

                return $case;
            case TypeRef::OBJECT:
                if (!\is_array($value) || ([] !== $value && array_is_list($value))) {
                    throw new \InvalidArgumentException($where.' must be an object.');
                }

                return $this->denormalize($value, $type->name, $where);
            case TypeRef::LIST:
                if (!\is_array($value) || !array_is_list($value)) {
                    throw new \InvalidArgumentException($where.' must be an array.');
                }
                $out = [];
                foreach ($value as $i => $item) {
                    $out[] = $this->denormalizeValue($item, $type->item, $where.'['.$i.']');
                }

                return $out;
            default: // MAP
                if (!\is_array($value) || ([] !== $value && array_is_list($value))) {
                    throw new \InvalidArgumentException($where.' must be an object.');
                }
                $out = [];
                foreach ($value as $k => $item) {
                    $out[(string) $k] = $this->scalar($item, $type->item->name, $where.'.'.$k);
                }

                return $out;
        }
    }

    private function scalar(mixed $value, string $name, string $where): mixed
    {
        $ok = match ($name) {
            'string' => \is_string($value),
            'int' => \is_int($value),
            'float', 'number' => \is_int($value) || \is_float($value),
            'bool' => \is_bool($value),
        };
        if (!$ok) {
            throw new \InvalidArgumentException($where.' must be '.('number' === $name ? 'a number' : 'of type '.$name).'.');
        }

        return 'float' === $name ? (float) $value : $value;
    }

    /** @return array<string, mixed> */
    private function parse(string $body): array
    {
        if (\strlen($body) > self::MAX_BODY_BYTES) {
            throw new \InvalidArgumentException('Body exceeds '.self::MAX_BODY_BYTES.' bytes.');
        }
        try {
            $data = json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Body is not JSON: '.$e->getMessage(), 0, $e);
        }
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw new \InvalidArgumentException('Body is not a JSON object.');
        }

        return $data;
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $data
     * @param class-string<T>      $class
     *
     * @return T
     */
    private function build(array $data, string $class): object
    {
        unset($data['type'], $data['schema_version']);
        $message = $this->denormalize($data, $class);
        if ($message instanceof Checked) {
            $message->check();
        }

        return $message;
    }
}
