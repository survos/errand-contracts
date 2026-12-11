<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/** A task sent to a capability queue. Every errand type implements this. */
interface Errand
{
    /** sha256 hex of exactly what decides the output (ErrandKey). Names the result in storage. */
    public function key(): string;

    /** The routing key and queue on survos.tasks.v1. */
    public function capability(): string;

    /** The client app whose replies queue (replies.<app>) gets the reply. */
    public function replyTo(): string;

    /** The client's own reference, echoed on the reply and sent as correlation_id. */
    public function ref(): ?string;

    /** Redo even if a result exists. */
    public function force(): bool;
}
