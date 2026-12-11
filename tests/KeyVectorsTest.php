<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Tests;

use PHPUnit\Framework\TestCase;
use Survos\ErrandContracts\Asr\TranscribeAudio;
use Survos\ErrandContracts\Asr\TranscribeParams;
use Survos\ErrandContracts\ErrandKey;
use Survos\ErrandContracts\InputRef;
use Survos\ErrandContracts\Wire\WireCodec;

/**
 * tests/fixtures/key-vectors.json is shared with clients in other languages (Jardinado's errand.mjs, the
 * Python models): each computes these keys from the same inputs and must get the same answer.
 */
final class KeyVectorsTest extends TestCase
{
    public function testTheSharedKeyVectorsHold(): void
    {
        $vectors = json_decode((string) file_get_contents(__DIR__.'/fixtures/key-vectors.json'), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($vectors['cases'] as $case) {
            $input = new InputRef($case['input']['url'], $case['input']['hash'] ?? null);
            $params = new WireCodec()->denormalize($case['params'], TranscribeParams::class);
            self::assertSame($case['params'], new WireCodec()->normalize($params), $case['name']);
            self::assertSame($case['canonical'], ErrandKey::canonicalJson(['inputs' => [null !== $input->hash ? strtolower($input->hash) : 'url:'.$input->url], 'params' => $case['params'], 'type' => $vectors['type'], 'version' => $vectors['version']]), $case['name']);
            self::assertSame($case['key'], TranscribeAudio::keyFor([$input], $params), $case['name']);
        }
    }
}
