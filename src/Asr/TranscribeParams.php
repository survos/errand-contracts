<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Asr;

/** Everything that decides a transcript. All of it is part of the key. */
final readonly class TranscribeParams
{
    public const array GRANULARITIES = ['segment', 'word'];

    /**
     * @param list<string> $timestampGranularities
     */
    public function __construct(
        /** OpenAI-style model name the engine maps (VoiceStudio: whisper-1 → Whisper large-v3). */
        public string $model = 'whisper-1',
        /** ISO 639-1; null lets the engine detect it. */
        public ?string $language = null,
        public array $timestampGranularities = ['segment', 'word'],
        /** Long audio is cut into pieces of this length... */
        public int $pieceSeconds = 600,
        /** ...each overlapping the next by this much; the stitcher keeps each word once. */
        public int $overlapSeconds = 3,
        /** Version of the stitching rule. A new rule is a new key. */
        public int $stitcher = 1,
    ) {
    }
}
