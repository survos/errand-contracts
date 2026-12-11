<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Wire;

/**
 * One property's type, in the small set a cross-language wire allows: scalars, string-backed enums,
 * nested DTOs, lists of those, and string-keyed maps of scalars. Anything else is refused by Shape.
 */
final readonly class TypeRef
{
    public const string SCALAR = 'scalar';
    public const string ENUM = 'enum';
    public const string OBJECT = 'object';
    public const string LIST = 'list';
    public const string MAP = 'map';

    /**
     * @param string       $kind one of the constants
     * @param string       $name scalar name (string, int, float, bool, number), or class-string
     * @param TypeRef|null $item element type of a list or map
     */
    public function __construct(
        public string $kind,
        public string $name,
        public bool $nullable = false,
        public ?TypeRef $item = null,
    ) {
    }
}
