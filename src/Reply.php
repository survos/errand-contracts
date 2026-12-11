<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

use Survos\ErrandContracts\Wire\Checked;

/**
 * The one reply type for every errand kind, sent by the worker to survos.replies.v1 with routing key
 * reply_to. It points at the result; it never carries it.
 */
#[WireShape(type: 'errand.reply', version: 1)]
final readonly class Reply implements Checked
{
    /**
     * @param list<OutputRef>          $output
     * @param array<string, string>    $provenance engine, model, device, worker, runner version
     * @param array<string, int|float> $metrics    elapsed_ms, audio_seconds, pieces, ...
     */
    public function __construct(
        public string $key,
        /** The errand's type, e.g. "errand.asr.transcribe". */
        public string $errand,
        public Status $status,
        public array $output = [],
        /** "sha256:hex" of the output manifest; a group's finish step validates against it. */
        public ?string $receipt = null,
        public array $provenance = [],
        public array $metrics = [],
        /** "sha256:hex" of the input as the worker read it (a weak key's real identity). */
        public ?string $inputHash = null,
        /** True when the result was already in storage and no work was done. */
        public bool $cached = false,
        public ?string $ref = null,
        public ?Group $group = null,
        /** Why a skipped errand was skipped. */
        public ?string $reason = null,
        public ?ErrandError $error = null,
    ) {
    }

    public function check(): void
    {
        if (!ErrandKey::isKey($this->key)) {
            throw new \InvalidArgumentException('key must be 64 lower-case hex characters.');
        }
        if ('' === $this->errand) {
            throw new \InvalidArgumentException('errand must name the errand type.');
        }
        match ($this->status) {
            Status::Succeeded => [] !== $this->output && null !== $this->receipt ?: throw new \InvalidArgumentException('A succeeded reply needs output and receipt.'),
            Status::Skipped => null !== $this->reason && '' !== $this->reason ?: throw new \InvalidArgumentException('A skipped reply needs a reason.'),
            Status::Failed => null !== $this->error ?: throw new \InvalidArgumentException('A failed reply needs error.'),
        };
    }

    public static function failed(Errand $errand, ErrandError $error, ?string $ref = null, ?Group $group = null, array $provenance = []): self
    {
        return new self($errand->key(), WireShape::of($errand::class)->type, Status::Failed, provenance: $provenance, ref: $ref, group: $group, error: $error);
    }
}
