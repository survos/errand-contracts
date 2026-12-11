<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Wire;

final readonly class Prop
{
    public function __construct(
        /** Constructor parameter name (camelCase). */
        public string $name,
        /** Name on the wire (snake_case). */
        public string $wire,
        public TypeRef $type,
        public bool $hasDefault,
        public mixed $default = null,
    ) {
    }
}
