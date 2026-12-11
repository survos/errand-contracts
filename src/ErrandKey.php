<?php

declare(strict_types=1);

namespace Survos\ErrandContracts;

/**
 * The idempotency key: sha256 of canonical JSON of exactly what decides the output, in the style of
 * cicerone's Utterance::key(). The same key names the result's place in storage, so a repeated or
 * redelivered errand costs nothing.
 *
 * Canonical JSON (other languages must produce the same bytes):
 *   {"inputs":[...],"params":{...},"type":"errand.asr.transcribe","version":1}
 * - object keys sorted ascending (byte order) at every level, lists kept in order;
 * - no whitespace, "/" and non-ASCII not escaped (JavaScript's JSON.stringify does the same);
 * - each input is its content hash in lower case ("sha1:2fd4…"), or "url:" + the URL when none is known;
 * - params are the wire form of the errand's params object (snake_case, nulls omitted).
 * Never in the key: priority, reply_to, client, group, ref, force, not_after.
 */
final class ErrandKey
{
    /**
     * @param list<InputRef>       $inputs
     * @param array<string, mixed> $params wire-form params
     */
    public static function compute(string $type, int $version, array $inputs, array $params): string
    {
        $canonical = [
            'inputs' => array_map(static fn (InputRef $i): string => null !== $i->hash ? strtolower($i->hash) : 'url:'.$i->url, $inputs),
            'params' => $params,
            'type' => $type,
            'version' => $version,
        ];

        return hash('sha256', self::canonicalJson($canonical));
    }

    public static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortKeys($value), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function isKey(string $key): bool
    {
        return (bool) preg_match('/^[0-9a-f]{64}$/D', $key);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = (array) $value;
            if ([] === $value) {
                return new \stdClass();
            }
        }
        if (!\is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(self::sortKeys(...), $value);
        }
        ksort($value, \SORT_STRING);

        return array_map(self::sortKeys(...), $value);
    }
}
