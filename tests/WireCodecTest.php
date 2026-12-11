<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Survos\ErrandContracts\Asr\TranscribeAudio;
use Survos\ErrandContracts\Asr\TranscribeParams;
use Survos\ErrandContracts\ErrandError;
use Survos\ErrandContracts\ErrandKey;
use Survos\ErrandContracts\ErrorCode;
use Survos\ErrandContracts\Group;
use Survos\ErrandContracts\Headers;
use Survos\ErrandContracts\InputRef;
use Survos\ErrandContracts\OutputRef;
use Survos\ErrandContracts\Reply;
use Survos\ErrandContracts\Status;
use Survos\ErrandContracts\Wire\WireCodec;

final class WireCodecTest extends TestCase
{
    private static function errand(?TranscribeParams $params = null): TranscribeAudio
    {
        return TranscribeAudio::create(
            new InputRef('https://archive.org/download/ssh_000123/ssh_000123.mp3', 'sha1:2FD4E1C67A2D28FCED849EE1BB76E7391B93EB12', 81233920, 'audio/mpeg'),
            $params ?? new TranscribeParams(language: 'en'),
            'jardinado',
            'jardinado',
            ref: 'calrev/ssh_000123',
            group: new Group('jardinado:calrev-pilot-1', 7),
        );
    }

    public function testErrandRoundTrips(): void
    {
        $codec = new WireCodec();
        $errand = self::errand();
        $json = $codec->encode($errand);
        $data = json_decode($json, true);

        self::assertSame('errand.asr.transcribe', $data['type']);
        self::assertSame(1, $data['schema_version']);
        self::assertSame('jardinado', $data['reply_to']);
        self::assertSame(['segment', 'word'], $data['params']['timestamp_granularities']);
        self::assertArrayNotHasKey('not_after', $data, 'nulls are omitted');
        self::assertEquals($errand, $codec->decode($json));
        self::assertEquals($errand, $codec->decodeAs($json, TranscribeAudio::class));
    }

    public function testKeyIgnoresRoutingAndUsesTheContentHash(): void
    {
        $a = self::errand();
        $b = TranscribeAudio::create(new InputRef('https://mirror.example/x.mp3', 'sha1:2fd4e1c67a2d28fced849ee1bb76e7391b93eb12'), new TranscribeParams(language: 'en'), 'mediary', 'mediary', force: true);
        self::assertSame($a->key(), $b->key(), 'same content and params, different URL, client and force: same key');
        self::assertNotSame($a->key(), self::errand(new TranscribeParams(language: 'es'))->key());
        self::assertNotSame($a->key(), self::errand(new TranscribeParams(language: 'en', stitcher: 2))->key());
        self::assertTrue(ErrandKey::isKey($a->key()));
    }

    public function testCanonicalJsonIsWhatOtherLanguagesMustProduce(): void
    {
        // The exact string a Node or Python sender hashes; see ErrandKey's docblock.
        $canonical = ErrandKey::canonicalJson([
            'inputs' => ['sha1:abc'],
            'params' => ['timestamp_granularities' => ['segment', 'word'], 'model' => 'whisper-1', 'stitcher' => 1, 'piece_seconds' => 600, 'overlap_seconds' => 3, 'language' => 'en'],
            'type' => 'errand.asr.transcribe',
            'version' => 1,
        ]);
        self::assertSame('{"inputs":["sha1:abc"],"params":{"language":"en","model":"whisper-1","overlap_seconds":3,"piece_seconds":600,"stitcher":1,"timestamp_granularities":["segment","word"]},"type":"errand.asr.transcribe","version":1}', $canonical);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $codec = new WireCodec();
        $data = json_decode($codec->encode(self::errand()), true);
        $data['added_in_1_1'] = 'whatever';
        $data['params']['also_new'] = true;
        self::assertEquals(self::errand(), $codec->decode(json_encode($data)));
    }

    /** @return iterable<string, array{callable(array): array, string}> */
    public static function broken(): iterable
    {
        yield 'tampered key' => [static fn (array $d): array => ['key' => str_repeat('0', 64)] + $d, 'key does not match'];
        yield 'missing reply_to' => [static function (array $d): array {
            unset($d['reply_to']);

            return $d;
        }, 'reply_to is required'];
        yield 'bytes not links' => [static function (array $d): array {
            $d['input'][0]['url'] = 'data:audio/mpeg;base64,AAAA';

            return $d;
        }, 'links, never bytes'];
        yield 'wrong type' => [static function (array $d): array {
            $d['params']['piece_seconds'] = '600';

            return $d;
        }, 'params.piece_seconds must be of type int'];
        yield 'bad enum' => [static fn (array $d): array => ['priority' => 'urgent'] + $d, 'priority must be one of'];
        yield 'future version' => [static fn (array $d): array => ['schema_version' => 2] + $d, 'Unknown errand type'];
        yield 'two recordings' => [static function (array $d): array {
            $d['input'][] = $d['input'][0];

            return $d;
        }, 'exactly one recording'];
    }

    /** @param callable(array): array $break */
    #[DataProvider('broken')]
    public function testBrokenMessagesAreRefused(callable $break, string $message): void
    {
        $codec = new WireCodec();
        $data = $break(json_decode($codec->encode(self::errand()), true));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $codec->decode(json_encode($data));
    }

    public function testReplyRulesAndRoundTrip(): void
    {
        $codec = new WireCodec();
        $errand = self::errand();
        $ok = new Reply(
            $errand->key(), 'errand.asr.transcribe', Status::Succeeded,
            [new OutputRef('s3://survos-errands/asr/ab/'.$errand->key().'/result.json.gz', 'sha256:'.str_repeat('a', 64), 912345, 'application/json', 'gzip')],
            receipt: 'sha256:'.str_repeat('b', 64),
            provenance: ['engine' => 'faster-whisper', 'worker' => 'omen'],
            metrics: ['elapsed_ms' => 611000, 'audio_seconds' => 5412.3],
            ref: 'calrev/ssh_000123',
            group: new Group('jardinado:calrev-pilot-1', 7),
        );
        $json = $codec->encode($ok);
        self::assertEquals($ok, $codec->decode($json));
        self::assertStringContainsString('"audio_seconds":5412.3', $json);

        $failed = Reply::failed($errand, new ErrandError(ErrorCode::InputUnreachable, 'HTTP 404'));
        self::assertEquals($failed, $codec->decode($codec->encode($failed)));

        $this->expectExceptionMessage('A succeeded reply needs output and receipt.');
        $codec->encode(new Reply($errand->key(), 'errand.asr.transcribe', Status::Succeeded));
    }

    public function testEmptyMapsStayObjects(): void
    {
        $errand = self::errand();
        $json = new WireCodec()->encode(Reply::failed($errand, new ErrandError(ErrorCode::Internal, 'x')));
        self::assertStringContainsString('"provenance":{}', $json);
    }

    public function testMessageIds(): void
    {
        $errand = self::errand();
        $id = Headers::taskMessageId($errand);
        self::assertSame('errand.asr.transcribe.'.$errand->key(), $id);
        self::assertSame('reply.'.$id, Headers::replyMessageId($id));
        self::assertNotSame($id, Headers::taskMessageId($errand, '1765300000'));
    }
}
