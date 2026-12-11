<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

enum ErrorCode: string
{
    /** An input URL could not be fetched (404, 403, DNS). */
    case InputUnreachable = 'input_unreachable';
    /** An input was fetched but cannot be read (not audio, corrupt, wrong hash). */
    case InputUnreadable = 'input_unreadable';
    /** An input exceeds what one errand may take (e.g. audio over the runner's cap). */
    case TooLong = 'too_long';
    /** The engine (VoiceStudio, OCR) failed after the runner's own retries. */
    case EngineError = 'engine_error';
    /** Source geometry does not match what the recipe expects (newspapers). */
    case GeometryMismatch = 'geometry_mismatch';
    /** The errand arrived after its not_after. */
    case DeadlinePassed = 'deadline_passed';
    /** The errand's params are not something this worker can do. */
    case Unsupported = 'unsupported';
    /** Anything else. The message says more. */
    case Internal = 'internal';
}
