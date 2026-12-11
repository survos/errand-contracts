<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/** Where one result object is in storage. */
final readonly class OutputRef
{
    public function __construct(
        /** s3://bucket/key, or https:// when the store is public. */
        public string $url,
        /** "sha256:hex" of the stored bytes. */
        public string $hash,
        public int $bytes,
        public string $mime,
        /** "gzip" when the stored bytes are compressed. */
        public ?string $encoding = null,
    ) {
    }
}
