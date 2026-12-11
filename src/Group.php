<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/**
 * Membership in a whole made of many errands (a newspaper's issues, a batch's lines). The group and its
 * finish barrier belong to the sending app; workers only echo this back.
 */
final readonly class Group
{
    public function __construct(
        public string $id,
        public ?int $index = null,
    ) {
    }
}
