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

use Causal\ImageAutoresize\Utility\JpegExifOrient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Unit test cases for class \Causal\ImageAutoresize\Utility\JpegExifOrient.
 */
class JpegExifOrientTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('orientationProvider')]
    public function orientationCanBeChanged(int $orientation): void
    {
        $fileName = tempnam(sys_get_temp_dir(), 'iar') . '.jpg';
        copy(__DIR__ . '/../../Fixtures/orientation-6.jpg', $fileName);
        try {
            JpegExifOrient::setOrientation($fileName, $orientation);

            $exif = exif_read_data($fileName);
            self::assertSame($orientation, $exif['Orientation']);
        } finally {
            unlink($fileName);
        }
    }

    public static function orientationProvider(): array
    {
        return [
            'straight' => [1],
            '180°' => [3],
            '90° left' => [8],
        ];
    }

    #[Test]
    public function fileWithoutExifIsLeftUntouched(): void
    {
        $fileName = tempnam(sys_get_temp_dir(), 'iar') . '.jpg';
        copy(__DIR__ . '/../../Fixtures/plain.jpg', $fileName);
        try {
            JpegExifOrient::setOrientation($fileName, 6);

            self::assertFileEquals(__DIR__ . '/../../Fixtures/plain.jpg', $fileName);
        } finally {
            unlink($fileName);
        }
    }
}
