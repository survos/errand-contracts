<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Asr;

use Survos\ErrandContracts\Capability;
use Survos\ErrandContracts\Errand;
use Survos\ErrandContracts\ErrandKey;
use Survos\ErrandContracts\Group;
use Survos\ErrandContracts\InputRef;
use Survos\ErrandContracts\Priority;
use Survos\ErrandContracts\Wire\Checked;
use Survos\ErrandContracts\Wire\WireCodec;
use Survos\ErrandContracts\WireShape;

/**
 * Transcribe one recording (one interview), however long. The worker cuts it into overlapping pieces,
 * checkpoints each piece and stitches them; the reply points at one verbose_json transcript with
 * segment and word timings.
 */
#[WireShape(type: 'errand.asr.transcribe', version: 1)]
final readonly class TranscribeAudio implements Errand, Checked
{
    private const string NAME = '/^[a-z0-9][a-z0-9_-]{0,40}$/D';

    /**
     * @param list<InputRef> $input exactly one recording
     */
    public function __construct(
        public string $key,
        public array $input,
        public TranscribeParams $params,
        /** Client app; the reply goes to queue replies.<reply_to>. */
        public string $replyTo,
        public string $client,
        /** The client's own reference, echoed on the reply (and sent as correlation_id). */
        public ?string $ref = null,
        public ?Group $group = null,
        public Priority $priority = Priority::Bulk,
        /** Redo even if a result exists. Not part of the key. */
        public bool $force = false,
        /** ISO 8601; the worker fails the errand with deadline_passed after this. */
        public ?string $notAfter = null,
    ) {
    }

    public static function create(InputRef $recording, TranscribeParams $params, string $replyTo, string $client, ?string $ref = null, ?Group $group = null, Priority $priority = Priority::Bulk, bool $force = false, ?\DateTimeInterface $notAfter = null): self
    {
        return new self(self::keyFor([$recording], $params), [$recording], $params, $replyTo, $client, $ref, $group, $priority, $force, $notAfter?->format(\DATE_ATOM));
    }

    /** @param list<InputRef> $input */
    public static function keyFor(array $input, TranscribeParams $params): string
    {
        $shape = WireShape::of(self::class);

        return ErrandKey::compute($shape->type, $shape->version, $input, new WireCodec()->normalize($params));
    }

    public function key(): string
    {
        return $this->key;
    }

    public function capability(): string
    {
        return Capability::Asr->value;
    }

    public function replyTo(): string
    {
        return $this->replyTo;
    }

    public function ref(): ?string
    {
        return $this->ref;
    }

    public function force(): bool
    {
        return $this->force;
    }

    public function check(): void
    {
        if (1 !== \count($this->input)) {
            throw new \InvalidArgumentException('input must hold exactly one recording.');
        }
        $url = $this->input[0]->url;
        if (!preg_match('#^(https?|s3)://\S+$#', $url)) {
            throw new \InvalidArgumentException('input url must be http(s) or s3; links, never bytes.');
        }
        if (null !== $this->input[0]->hash && !preg_match('/^(md5|sha1|sha256):[0-9a-fA-F]+$/D', $this->input[0]->hash)) {
            throw new \InvalidArgumentException('input hash must be "md5:", "sha1:" or "sha256:" + hex.');
        }
        foreach (['reply_to' => $this->replyTo, 'client' => $this->client] as $field => $value) {
            if (!preg_match(self::NAME, $value)) {
                throw new \InvalidArgumentException($field.' must be a short lower-case app name.');
            }
        }
        $p = $this->params;
        if ($p->pieceSeconds < 60 || $p->pieceSeconds > 3600) {
            throw new \InvalidArgumentException('piece_seconds must be 60..3600.');
        }
        if ($p->overlapSeconds < 0 || $p->overlapSeconds * 4 > $p->pieceSeconds) {
            throw new \InvalidArgumentException('overlap_seconds must be 0..piece_seconds/4.');
        }
        if ([] === $p->timestampGranularities || [] !== array_diff($p->timestampGranularities, TranscribeParams::GRANULARITIES)) {
            throw new \InvalidArgumentException('timestamp_granularities must be a subset of segment, word.');
        }
        if (null !== $p->language && !preg_match('/^[a-z]{2,3}$/D', $p->language)) {
            throw new \InvalidArgumentException('language must be an ISO 639 code.');
        }
        if (null !== $this->notAfter && false === \DateTimeImmutable::createFromFormat(\DATE_ATOM, $this->notAfter)) {
            throw new \InvalidArgumentException('not_after must be ISO 8601 (Y-m-d\TH:i:sP).');
        }
        if ($this->key !== self::keyFor($this->input, $this->params)) {
            throw new \InvalidArgumentException('key does not match input and params (see ErrandKey for the canonical form).');
        }
    }
}
