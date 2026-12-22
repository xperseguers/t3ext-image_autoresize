<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with TYPO3 source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\ImageAutoresize\Tests\Unit\Service;

use Causal\ImageAutoresize\Service\ImageResizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\ImageAutoresize\Service\ImageResizer.
 */
class ImageResizerTest extends UnitTestCase
{
    private const FIXTURES = __DIR__ . '/../../Fixtures/';

    private ImageResizer $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ImageResizer();
    }

    #[Test]
    public function fileWithoutExtensionIsNotProcessed(): void
    {
        self::assertNull($this->subject->getProcessedFileName('/tmp/no-extension', null, $this->ruleset()));
    }

    #[Test]
    public function fileKeepsItsNameWhenNoConversionIsConfigured(): void
    {
        self::assertSame(
            '/tmp/picture.jpg',
            $this->subject->getProcessedFileName('/tmp/picture.jpg', null, $this->ruleset())
        );
    }

    #[Test]
    public function fileExtensionIsConvertedAccordingToMapping(): void
    {
        $ruleset = $this->ruleset(['conversion_mapping' => ['bmp' => 'jpg', 'tif' => 'png']]);

        self::assertSame('/tmp/picture.jpg', $this->subject->getProcessedFileName('/tmp/picture.bmp', null, $ruleset));
        self::assertSame('/tmp/picture.png', $this->subject->getProcessedFileName('/tmp/picture.TIF', null, $ruleset));
        self::assertSame('/tmp/picture.png', $this->subject->getProcessedFileName('/tmp/picture.png', null, $ruleset));
    }

    #[Test]
    public function rulesetTargetingUserGroupsIsSkippedWithoutBackendUser(): void
    {
        $ruleset = $this->ruleset(['usergroup' => [1, 2]]);

        self::assertNull($this->subject->getProcessedFileName('/tmp/picture.jpg', null, $ruleset));
    }

    #[Test]
    public function animatedGifIsNotProcessed(): void
    {
        self::assertNull($this->subject->getProcessedFileName(self::FIXTURES . 'animated.gif', null, $this->ruleset()));
        self::assertSame(
            self::FIXTURES . 'static.gif',
            $this->subject->getProcessedFileName(self::FIXTURES . 'static.gif', null, $this->ruleset())
        );
    }

    #[Test]
    public function transparentPngIsProcessedOnlyIfExplicitlyAllowed(): void
    {
        $fileName = self::FIXTURES . 'transparent.png';

        self::assertNull($this->subject->getProcessedFileName($fileName, null, $this->ruleset()));
        self::assertSame(
            $fileName,
            $this->subject->getProcessedFileName($fileName, null, $this->ruleset(['resize_png_with_alpha' => true]))
        );
        self::assertSame(
            self::FIXTURES . 'opaque.png',
            $this->subject->getProcessedFileName(self::FIXTURES . 'opaque.png', null, $this->ruleset())
        );
    }

    #[Test]
    #[DataProvider('c2paFixtureProvider')]
    public function imageWithC2paManifestIsNotProcessedIfSkipIsEnabled(string $fixture): void
    {
        $fileName = self::FIXTURES . $fixture;

        self::assertNull($this->subject->getProcessedFileName($fileName, null, $this->ruleset(['skip_c2pa' => true])));
        self::assertSame(
            $fileName,
            $this->subject->getProcessedFileName($fileName, null, $this->ruleset(['skip_c2pa' => false]))
        );
        self::assertSame($fileName, $this->subject->getProcessedFileName($fileName, null, $this->ruleset()));
    }

    public static function c2paFixtureProvider(): array
    {
        return [
            'PNG' => ['c2pa.png'],
            'JPEG' => ['c2pa.jpg'],
            'TIFF' => ['c2pa.tif'],
            'WebP' => ['c2pa.webp'],
        ];
    }

    #[Test]
    public function tiffWithC2paManifestIsNotConvertedIfSkipIsEnabled(): void
    {
        $fileName = self::FIXTURES . 'c2pa.tif';
        $ruleset = $this->ruleset(['conversion_mapping' => ['tif' => 'jpg']]);

        self::assertNull($this->subject->getProcessedFileName($fileName, null, $ruleset + ['skip_c2pa' => true]));
        self::assertSame(
            self::FIXTURES . 'c2pa.jpg',
            $this->subject->getProcessedFileName($fileName, null, $ruleset)
        );
    }

    #[Test]
    public function imageWithoutC2paManifestIsProcessedIfSkipIsEnabled(): void
    {
        $fileName = self::FIXTURES . 'plain.jpg';

        self::assertSame(
            $fileName,
            $this->subject->getProcessedFileName($fileName, null, $this->ruleset(['skip_c2pa' => true]))
        );
    }

    #[Test]
    #[DataProvider('expandValuesProvider')]
    public function rulesetValuesAreExpanded(string $key, mixed $value, mixed $expected): void
    {
        $method = new \ReflectionMethod(ImageResizer::class, 'expandValuesInRuleset');

        $result = $method->invoke($this->subject, [$key => $value]);

        self::assertSame($expected, $result[$key]);
    }

    public static function expandValuesProvider(): array
    {
        return [
            'threshold in bytes' => ['threshold', '1024', '1024'],
            'threshold in KB' => ['threshold', '500K', 500 * 1024],
            'threshold in MB' => ['threshold', '2M', 2 * 1024 * 1024],
            'threshold not set inherits' => ['threshold', 0, ''],
            'max_width' => ['max_width', 1280, 1280],
            'max_width not set inherits' => ['max_width', 0, ''],
            'max_size in megapixels' => ['max_size', '2M', 2000000],
            'file types' => ['file_types', 'jpg, png ,gif', ['jpg', 'png', 'gif']],
            'file types not set inherits' => ['file_types', '', ''],
            'user groups' => ['usergroup', '1,2, 3', ['1', '2', '3']],
            'conversion mapping (comma)' => ['conversion_mapping', 'bmp => jpg,tif=>png', ['bmp' => 'jpg', 'tif' => 'png']],
            'conversion mapping (CRLF)' => ['conversion_mapping', "bmp => jpg\r\ntif => png", ['bmp' => 'jpg', 'tif' => 'png']],
            'conversion mapping not set inherits' => ['conversion_mapping', '', ''],
        ];
    }

    private function ruleset(array $overrides = []): array
    {
        return array_merge([
            'usergroup' => [],
            'conversion_mapping' => [],
            'resize_png_with_alpha' => false,
        ], $overrides);
    }
}
