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

namespace Causal\ImageAutoresize\Tests\Unit\Utility;

use Causal\ImageAutoresize\Utility\ImageUtility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\ImageAutoresize\Utility\ImageUtility.
 */
class ImageUtilityTest extends UnitTestCase
{
    private const FIXTURES = __DIR__ . '/../../Fixtures/';

    #[Test]
    #[DataProvider('orientationProvider')]
    public function isRotatedDetectsOrientationsRequiringRotation(int $orientation, bool $expected): void
    {
        self::assertSame($expected, ImageUtility::isRotated($orientation));
    }

    public static function orientationProvider(): array
    {
        return [
            'unknown (0)' => [0, false],
            'straight (1)' => [1, false],
            'horizontal flip (2)' => [2, true],
            '180° (3)' => [3, true],
            'vertical flip (4)' => [4, true],
            'transpose (5)' => [5, true],
            '90° right (6)' => [6, true],
            'transverse (7)' => [7, true],
            '90° left (8)' => [8, true],
            'invalid (9)' => [9, false],
        ];
    }

    #[Test]
    public function animatedGifIsDetected(): void
    {
        self::assertTrue(ImageUtility::isAnimatedGif(self::FIXTURES . 'animated.gif'));
    }

    #[Test]
    public function staticGifIsNotConsideredAnimated(): void
    {
        self::assertFalse(ImageUtility::isAnimatedGif(self::FIXTURES . 'static.gif'));
    }

    #[Test]
    public function transparentPngIsDetected(): void
    {
        self::assertTrue(ImageUtility::isTransparentPng(self::FIXTURES . 'transparent.png'));
    }

    #[Test]
    public function opaquePngIsNotConsideredTransparent(): void
    {
        self::assertFalse(ImageUtility::isTransparentPng(self::FIXTURES . 'opaque.png'));
    }

    #[Test]
    #[DataProvider('c2paManifestProvider')]
    public function c2paManifestIsDetected(string $fixture, bool $expected): void
    {
        self::assertSame($expected, ImageUtility::hasC2paManifest(self::FIXTURES . $fixture));
    }

    public static function c2paManifestProvider(): array
    {
        return [
            'PNG with manifest' => ['c2pa.png', true],
            'PNG without manifest' => ['opaque.png', false],
            'JPEG with manifest' => ['c2pa.jpg', true],
            'JPEG with manifest after fill bytes' => ['c2pa-fill-bytes.jpg', true],
            'JPEG without manifest' => ['plain.jpg', false],
            'TIFF with manifest' => ['c2pa.tif', true],
            'TIFF (big-endian) with C2PA tag' => ['c2pa-big-endian.tif', true],
            'BigTIFF with C2PA tag' => ['c2pa-bigtiff.tif', true],
            'TIFF without manifest' => ['plain.tif', false],
            'BigTIFF without C2PA tag' => ['plain-bigtiff.tif', false],
            'WebP with manifest' => ['c2pa.webp', true],
            'WebP without manifest' => ['plain.webp', false],
            'GIF' => ['static.gif', false],
        ];
    }

    #[Test]
    public function c2paManifestIsNotDetectedForMissingFile(): void
    {
        self::assertFalse(ImageUtility::hasC2paManifest(self::FIXTURES . 'does-not-exist.png'));
    }

    #[Test]
    public function orientationIsReadFromExif(): void
    {
        self::assertSame(6, ImageUtility::getOrientation(self::FIXTURES . 'orientation-6.jpg'));
    }

    #[Test]
    public function orientationFallsBackToStraightWithoutExif(): void
    {
        self::assertSame(1, ImageUtility::getOrientation(self::FIXTURES . 'plain.jpg'));
    }

    #[Test]
    public function resetOrientationRestoresStraightOrientation(): void
    {
        $fileName = $this->copyFixture('orientation-6.jpg');
        try {
            ImageUtility::resetOrientation($fileName);
            self::assertSame(1, ImageUtility::getOrientation($fileName));
        } finally {
            unlink($fileName);
        }
    }

    #[Test]
    public function metadataContainsExifOrientation(): void
    {
        $metadata = ImageUtility::getMetadata(self::FIXTURES . 'orientation-6.jpg');

        self::assertSame(6, $metadata['Orientation']);
    }

    #[Test]
    #[DataProvider('safeUtf8EncodeProvider')]
    public function safeUtf8EncodeConvertsLegacyEncodingsToUtf8(?string $input, ?string $expected): void
    {
        $detectOrder = mb_detect_order();
        mb_detect_order(['ASCII', 'UTF-8']);
        try {
            self::assertSame($expected, $this->safeUtf8Encode($input));
        } finally {
            mb_detect_order($detectOrder);
        }
    }

    public static function safeUtf8EncodeProvider(): array
    {
        return [
            'null' => [null, null],
            'empty' => ['', ''],
            'ASCII' => ['Austria', 'Austria'],
            'UTF-8' => ['Österreich', 'Österreich'],
            'ISO-8859-1' => ["\xD6sterreich", 'Österreich'],
            'Windows-1252 with euro sign' => ["Caf\xE9 \x80", 'Café €'],
        ];
    }

    #[Test]
    public function safeUtf8EncodeHonorsCustomizedDetectOrder(): void
    {
        $detectOrder = mb_detect_order();
        mb_detect_order(['ASCII', 'UTF-8', 'ISO-8859-2']);
        try {
            // 0xA3 is "Ł" in ISO-8859-2 but "£" in Windows-1252
            self::assertSame('Łódź', $this->safeUtf8Encode("\xA3\xF3d\xBC"));
        } finally {
            mb_detect_order($detectOrder);
        }
    }

    #[Test]
    public function metadataContainsLatin1IptcValuesConvertedToUtf8(): void
    {
        $fileName = $this->copyFixture('plain.jpg');
        try {
            $value = "\xD6sterreich";
            $iptc = chr(0x1C) . chr(2) . chr(101) . pack('n', strlen($value)) . $value;
            $contents = iptcembed($iptc, $fileName);
            self::assertIsString($contents);
            file_put_contents($fileName, $contents);

            $metadata = ImageUtility::getMetadata($fileName);

            self::assertSame('Österreich', $metadata['IPTCCountry']);
        } finally {
            unlink($fileName);
        }
    }

    private function safeUtf8Encode(?string $text): ?string
    {
        $method = new \ReflectionMethod(ImageUtility::class, 'safeUtf8Encode');
        return $method->invoke(null, $text);
    }

    private function copyFixture(string $name): string
    {
        $target = tempnam(sys_get_temp_dir(), 'iar') . '.jpg';
        copy(self::FIXTURES . $name, $target);
        return $target;
    }
}
