<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Wire;

use Survos\ErrandContracts\Errands;
use Survos\ErrandContracts\WireShape;

/**
 * Describes the wire for other languages: JSON Schema (2020-12), Pydantic v2 models, and a fingerprint
 * per shape. Reads the same Shape description WireCodec uses, so the generated files describe exactly the
 * bytes PHP writes and reads. Generalized from lingua's TranslationContractExporter.
 */
final class ContractExporter
{
    /** @param list<class-string> $shapes */
    public function __construct(
        private readonly array $shapes = Errands::SHAPES,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        $defs = [];
        $oneOf = [];
        foreach ($this->shapes as $class) {
            $this->define($class, $defs);
            $oneOf[] = ['$ref' => '#/$defs/'.self::short($class)];
        }
        ksort($defs);

        return [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            '$id' => 'https://survos.com/schema/errand-contracts.json',
            'title' => 'Errand messages (survos/errand-contracts)',
            'oneOf' => $oneOf,
            '$defs' => $defs,
        ];
    }

    /**
     * sha256 of one shape's schema, itself plus everything it references. Changes whenever a field is
     * added, removed, renamed, retyped or defaulted differently, or the version is bumped.
     *
     * @param class-string $class
     */
    public function fingerprint(string $class): string
    {
        $defs = [];
        $this->define($class, $defs);
        ksort($defs);

        return hash('sha256', json_encode($defs, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    public function python(): string
    {
        $schema = $this->jsonSchema();
        $out = [
            '# GENERATED from survos/errand-contracts (lib/errand-contracts/bin/export) — DO NOT EDIT.',
            '# Source of truth: the #[WireShape] DTOs. A changed shape gets a new version; regenerate instead of editing.',
            'from __future__ import annotations',
            '',
            'from enum import Enum',
            'from typing import Literal, Union',
            '',
            'from pydantic import BaseModel, ConfigDict, Field',
            '',
        ];
        $versions = $prints = [];
        foreach ($this->shapes as $class) {
            $shape = WireShape::of($class);
            $versions[] = \sprintf('    %s: %d,', self::py($shape->type), $shape->version);
            $prints[] = \sprintf('    %s: %s,', self::py($shape->type), self::py($this->fingerprint($class)));
        }
        array_push($out, 'SHAPE_VERSIONS: dict[str, int] = {', ...$versions);
        $out[] = '}';
        array_push($out, 'SHAPE_FINGERPRINTS: dict[str, str] = {', ...$prints);
        $out[] = '}';

        foreach ($schema['$defs'] as $name => $def) {
            $out[] = '';
            $out[] = '';
            if (isset($def['enum'])) {
                $out[] = "class {$name}(str, Enum):";
                foreach ($def['enum'] as $value) {
                    $out[] = '    '.strtoupper((string) preg_replace('/\W/', '_', $value)).' = '.self::py($value);
                }
                continue;
            }
            $out[] = "class {$name}(BaseModel):";
            // Unknown fields are ignored, as WireCodec ignores them; a real change bumps the version.
            $out[] = "    model_config = ConfigDict(extra='ignore')";
            $out[] = '';
            foreach ($def['properties'] as $field => $prop) {
                $required = \in_array($field, $def['required'], true);
                $out[] = '    '.$field.': '.$this->pyType($prop).$this->pyDefault($prop, $required);
            }
        }

        $out[] = '';
        $out[] = '';
        $out[] = 'ErrandMessage = Union['.implode(', ', array_map(self::short(...), $this->shapes)).']';
        $out[] = '';

        return implode("\n", $out);
    }

    /** @param array<string, mixed> $defs */
    private function define(string $class, array &$defs): void
    {
        $name = self::short($class);
        if (isset($defs[$name])) {
            return;
        }
        if (enum_exists($class)) {
            $defs[$name] = ['type' => 'string', 'enum' => array_map(static fn (\BackedEnum $c): string => (string) $c->value, $class::cases())];

            return;
        }

        $defs[$name] = []; // reserve before recursing
        $properties = $required = [];
        if (null !== $shape = Shape::wireShape($class)) {
            $properties['type'] = ['const' => $shape->type];
            $properties['schema_version'] = ['const' => $shape->version];
            $required = ['type', 'schema_version'];
        }
        foreach (Shape::props($class) as $prop) {
            $schema = $this->schemaType($prop->type, $defs);
            if ($prop->hasDefault) {
                $schema['default'] = self::defaultValue($prop->default);
            } else {
                $required[] = $prop->wire;
            }
            $properties[$prop->wire] = $schema;
        }
        $defs[$name] = ['type' => 'object', 'properties' => $properties, 'required' => $required];
    }

    /**
     * @param array<string, mixed> $defs
     *
     * @return array<string, mixed>
     */
    private function schemaType(TypeRef $type, array &$defs): array
    {
        $schema = match ($type->kind) {
            TypeRef::SCALAR => ['type' => match ($type->name) {
                'string' => 'string', 'int' => 'integer', 'float', 'number' => 'number', 'bool' => 'boolean',
            }],
            TypeRef::ENUM, TypeRef::OBJECT => (function () use ($type, &$defs): array {
                $this->define($type->name, $defs);

                return ['$ref' => '#/$defs/'.self::short($type->name)];
            })(),
            TypeRef::LIST => ['type' => 'array', 'items' => $this->schemaType($type->item, $defs)],
            TypeRef::MAP => ['type' => 'object', 'additionalProperties' => $this->schemaType($type->item, $defs)],
        };

        return $type->nullable ? ['anyOf' => [$schema, ['type' => 'null']]] : $schema;
    }

    private static function defaultValue(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    /** @param array<string, mixed> $prop */
    private function pyType(array $prop): string
    {
        if (isset($prop['const'])) {
            return 'Literal['.self::py($prop['const']).']';
        }
        if (isset($prop['anyOf'])) {
            return $this->pyType($prop['anyOf'][0]).' | None';
        }
        if (isset($prop['$ref'])) {
            return substr($prop['$ref'], \strlen('#/$defs/'));
        }

        return match ($prop['type']) {
            'string' => 'str',
            'integer' => 'int',
            'number' => 'float',
            'boolean' => 'bool',
            'array' => 'list['.$this->pyType($prop['items']).']',
            'object' => 'dict[str, '.$this->pyType($prop['additionalProperties']).']',
        };
    }

    /** @param array<string, mixed> $prop */
    private function pyDefault(array $prop, bool $required): string
    {
        if (isset($prop['const']) || $required) {
            return '';
        }

        return match (true) {
            [] === $prop['default'] && ($prop['type'] ?? null) === 'array' => ' = Field(default_factory=list)',
            [] === $prop['default'] => ' = Field(default_factory=dict)',
            \is_array($prop['default']) => ' = Field(default_factory=lambda: '.json_encode($prop['default'], \JSON_THROW_ON_ERROR).')',
            default => ' = '.self::py($prop['default']),
        };
    }

    private static function py(mixed $value): string
    {
        return match (true) {
            null === $value => 'None',
            true === $value => 'True',
            false === $value => 'False',
            \is_int($value), \is_float($value) => (string) $value,
            default => json_encode((string) $value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
        };
    }

    private static function short(string $class): string
    {
        return substr($class, (int) strrpos($class, '\\') + 1);
    }
}
