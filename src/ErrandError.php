<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/** Why an errand failed. No stack traces or secrets: this crosses machines and apps. */
final readonly class ErrandError
{
    public function __construct(
        public ErrorCode $code,
        public string $message,
        /** Whether sending the same errand again could succeed. */
        public bool $retryable = false,
    ) {
    }
}
