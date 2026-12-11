<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

enum Priority: string
{
    case Bulk = 'bulk';
    case Normal = 'normal';
    case High = 'high';
}
