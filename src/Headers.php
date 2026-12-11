<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/**
 * Message headers (AMQP application headers; Messenger maps message_id, correlation_id and causation_id
 * to its identity stamps through IdentityStampHeaderMapper).
 */
final class Headers
{
    public const string TYPE = 'type';
    public const string CONTENT_TYPE = 'Content-Type';
    public const string MESSAGE_ID = 'message_id';
    public const string CORRELATION_ID = 'correlation_id';
    public const string CAUSATION_ID = 'causation_id';

    /**
     * A task's message_id: deterministic, so a resent errand is recognisably the same one. A retry after
     * a `failed` reply, or a forced redo, gets a nonce, because its reply must not be dropped as a duplicate.
     */
    public static function taskMessageId(Errand $errand, ?string $nonce = null): string
    {
        return WireShape::of($errand::class)->type.'.'.$errand->key().(null !== $nonce ? '.n'.$nonce : '');
    }

    /** A reply's message_id: deterministic from its task, so a duplicate reply is dropped by the client's inbox. */
    public static function replyMessageId(string $taskMessageId): string
    {
        return 'reply.'.$taskMessageId;
    }
}
