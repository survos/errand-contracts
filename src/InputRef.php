<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/**
 * A link to an input, never its bytes. It must be fetchable by the worker until the errand's not_after
 * (public, or presigned with that expiry).
 */
final readonly class InputRef
{
    public function __construct(
        /** http(s) or s3 URL. */
        public string $url,
        /** Content hash as "algo:hex" (archive.org gives sha1 per file). Null when unknown: the key then uses the URL. */
        public ?string $hash = null,
        public ?int $bytes = null,
        public ?string $mime = null,
    ) {
    }
}
