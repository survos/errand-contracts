<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/**
 * The capability queues on exchange survos.tasks.v1. The value is both the routing key and the queue name.
 * Queues are named by what can serve them, never by who asks.
 */
enum Capability: string
{
    case Asr = 'tasks.asr';
    case TtsOmnivoice = 'tasks.tts.omnivoice';
    case TtsIndextts = 'tasks.tts.indextts';
    case Ocr = 'tasks.ocr';
    case NewspaperIssue = 'tasks.newspaper.issue';

    public const string TASKS_EXCHANGE = 'survos.tasks.v1';
    public const string REPLIES_EXCHANGE = 'survos.replies.v1';

    /** The queue (and routing key on survos.replies.v1) for one client app's replies. */
    public static function repliesQueue(string $app): string
    {
        return 'replies.'.$app;
    }
}
