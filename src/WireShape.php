<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/**
 * Names a top-level wire message: its `type` and its major `schema_version`.
 *
 * A breaking change to the shape is a new version (and a new class beside the old one); adding an
 * optional field is not. ContractTest pins a fingerprint of every shape so a change cannot slip
 * through without a decision. Moved here from lingua's translation-worker contract.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class WireShape
{
    public function __construct(
        public string $type,
        public int $version,
    ) {
    }

    /** @param class-string $class */
    public static function of(string $class): self
    {
        $attributes = new \ReflectionClass($class)->getAttributes(self::class);
        if ([] === $attributes) {
            throw new \LogicException($class.' is not a #[WireShape] message.');
        }

        return $attributes[0]->newInstance();
    }

    /** The AMQP/Messenger `type` header: "errand.asr.transcribe.v1". */
    public function header(): string
    {
        return $this->type.'.v'.$this->version;
    }
}
