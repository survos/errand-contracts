<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Wire;

/** A message with rules a type system cannot express. WireCodec calls check() on encode and on decode. */
interface Checked
{
    /** @throws \InvalidArgumentException */
    public function check(): void;
}
