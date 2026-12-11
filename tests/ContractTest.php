<?php

declare(strict_types=1);

namespace Survos\ErrandContracts\Tests;

use PHPUnit\Framework\TestCase;
use Survos\ErrandContracts\Asr\TranscribeAudio;
use Survos\ErrandContracts\Errands;
use Survos\ErrandContracts\Reply;
use Survos\ErrandContracts\Wire\ContractExporter;
use Survos\ErrandContracts\WireShape;

/**
 * Pins every wire shape. If this fails you changed a shape: decide whether it is compatible (an
 * optional field: re-pin) or breaking (a new #[WireShape] version and class), then run bin/export
 * and re-pin. Generated files must be committed with the change.
 */
final class ContractTest extends TestCase
{
    private const array PINNED = [
        TranscribeAudio::class => ['errand.asr.transcribe', 1, '67f0fab5aae3ef065a40e9c0ecafb4e944671d3df66a177478e5816a61e8fa94'],
        Reply::class => ['errand.reply', 1, 'a1da82e718d6fed461847f24602c50a8d722e47119c087e1b23aec5eafe50dd7'],
    ];

    public function testEveryShapeIsPinned(): void
    {
        $exporter = new ContractExporter();
        self::assertSame(array_keys(self::PINNED), Errands::SHAPES);
        foreach (self::PINNED as $class => [$type, $version, $fingerprint]) {
            $shape = WireShape::of($class);
            self::assertSame([$type, $version], [$shape->type, $shape->version], $class);
            self::assertSame($fingerprint, $exporter->fingerprint($class), $class.' changed shape: see this test\'s docblock.');
        }
    }

    public function testGeneratedFilesAreCurrent(): void
    {
        $exporter = new ContractExporter();
        $root = \dirname(__DIR__);
        self::assertSame(
            json_encode($exporter->jsonSchema(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n",
            file_get_contents($root.'/schema/errand-contracts.schema.json'),
            'Run bin/export.',
        );
        self::assertSame($exporter->python(), file_get_contents($root.'/python/errand_contracts.py'), 'Run bin/export.');
    }
}
