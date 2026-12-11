<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

enum Status: string
{
    /** Output is in object storage; `output` and `receipt` say where and what. */
    case Succeeded = 'succeeded';
    /** Explicitly nothing to do (an issue with no articles); `reason` says why. Never inferred from silence. */
    case Skipped = 'skipped';
    /** `error` says why and whether sending it again could help. */
    case Failed = 'failed';
}
