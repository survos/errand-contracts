<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

use Survos\ErrandContracts\Asr\TranscribeAudio;

/** Every top-level wire shape, in the order the schema lists them. */
final class Errands
{
    /** @var list<class-string> */
    public const array SHAPES = [
        TranscribeAudio::class,
        Reply::class,
    ];

    /** @return class-string|null */
    public static function classFor(string $type, mixed $version): ?string
    {
        foreach (self::SHAPES as $class) {
            $shape = WireShape::of($class);
            if ($shape->type === $type && $shape->version === $version) {
                return $class;
            }
        }

        return null;
    }

    /** @return class-string|null from a `type` header such as "errand.asr.transcribe.v1" */
    public static function classForHeader(string $header): ?string
    {
        foreach (self::SHAPES as $class) {
            if (WireShape::of($class)->header() === $header) {
                return $class;
            }
        }

        return null;
    }
}
