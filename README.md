# survos/errand-contracts

The wire contract for **errands**: bulk tasks that apps send to shared capability queues, and the replies
that edge workers (the Omen, the m6, Forge, an M4 at night) send back. Design: `docs/design/errand-task-queue.md`
in the Survos monorepo.

- **Plain JSON, no PHP classes on the wire.** Each top-level message has `type` and `schema_version`; every
  property is its snake_case name; nested DTOs are objects, enums their value, nulls omitted, unknown fields
  ignored. `WireCodec` is the one mapping and has no Symfony dependency.
- **PHP DTOs are the source of truth.** `bin/export` writes `schema/errand-contracts.schema.json` (JSON Schema
  2020-12, for Node senders) and `python/errand_contracts.py` (Pydantic v2) from the same reflection
  (`Wire\Shape`) the codec uses. `ContractTest` pins a fingerprint per shape and fails until a changed shape is
  versioned, re-exported and re-pinned. (The approach comes from lingua's translation-worker contract.)
- **Links, never bytes.** Inputs are URLs (with a content hash when known); results go to object storage and the
  `Reply` points at them.
- **The key is the content.** `ErrandKey` is sha256 of canonical JSON of the inputs' content hashes, the params
  and the type/version; it names the result in storage, so a repeated errand costs nothing. Its docblock defines
  the canonical form other languages must produce.

| Type | Class | Queue |
|---|---|---|
| `errand.asr.transcribe` v1 | `Asr\TranscribeAudio` | `tasks.asr` |
| `errand.reply` v1 | `Reply` | `replies.<app>` (exchange `survos.replies.v1`) |

```php
$errand = TranscribeAudio::create(
    new InputRef('https://archive.org/download/x/x.mp3', 'sha1:…'),
    new TranscribeParams(language: 'en'),
    replyTo: 'jardinado', client: 'jardinado', ref: 'calrev/x',
);
$json = new WireCodec()->encode($errand);          // checks the rules, then encodes
$message = new WireCodec()->decode($json);         // TranscribeAudio or Reply, by `type`
Headers::taskMessageId($errand);                   // "errand.asr.transcribe.<key>"
```

```bash
bin/export            # after changing a shape
composer test
```
