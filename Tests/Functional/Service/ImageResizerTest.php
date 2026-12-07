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

namespace Causal\ImageAutoresize\Tests\Functional\Service;

use Causal\ImageAutoresize\Service\ImageResizer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases for class \Causal\ImageAutoresize\Service\ImageResizer.
 */
class ImageResizerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['causal/image_autoresize'];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_enabled' => true,
            'processor' => 'ImageMagick',
            'processor_path' => '/usr/bin/',
            'processor_path_lzw' => '/usr/bin/',
        ],
    ];

    private string $workingDirectory = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_executable('/usr/bin/convert') && !is_executable('/usr/bin/magick')) {
            self::markTestSkipped('ImageMagick is not available.');
        }
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is not available.');
        }

        $this->workingDirectory = Environment::getVarPath() . '/image_autoresize_test';
        GeneralUtility::mkdir_deep($this->workingDirectory);
    }

    protected function tearDown(): void
    {
        if ($this->workingDirectory !== '') {
            GeneralUtility::rmdir($this->workingDirectory, true);
        }
        parent::tearDown();
    }

    #[Test]
    public function serviceCanBeInstantiatedFromContainer(): void
    {
        self::assertInstanceOf(ImageResizer::class, GeneralUtility::makeInstance(ImageResizer::class));
    }

    #[Test]
    public function imageBiggerThanThresholdIsResized(): void
    {
        $fileName = $this->createImage('big.jpg', 2400, 1600);
        $originalSize = filesize($fileName);

        $result = $this->createSubject()->processFile($fileName);

        self::assertSame($fileName, $result);
        [$width, $height] = getimagesize($fileName);
        self::assertLessThanOrEqual(800, $width);
        self::assertLessThanOrEqual(600, $height);
        self::assertLessThan($originalSize, filesize($fileName));
    }

    #[Test]
    public function imageSmallerThanThresholdIsLeftUntouched(): void
    {
        $fileName = $this->createImage('small.jpg', 100, 80);
        $hash = md5_file($fileName);

        $result = $this->createSubject(['threshold' => 10 * 1024 * 1024])->processFile($fileName);

        self::assertSame($fileName, $result);
        self::assertSame($hash, md5_file($fileName));
    }

    #[Test]
    public function imageIsConvertedAccordingToMapping(): void
    {
        $source = $this->createImage('big.jpg', 2400, 1600);
        $fileName = $this->workingDirectory . '/big.png';
        $im = imagecreatefromjpeg($source);
        imagepng($im, $fileName, 0);
        unlink($source);
        $expectedFileName = $this->workingDirectory . '/big.jpg';

        $result = $this->createSubject(['conversion_mapping' => ['png' => 'jpg']])->processFile($fileName);

        self::assertSame($expectedFileName, $result);
        self::assertFileDoesNotExist($fileName);
        self::assertSame(IMAGETYPE_JPEG, getimagesize($expectedFileName)[2]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createSubject(array $overrides = []): ImageResizer
    {
        $subject = new ImageResizer();
        $property = new \ReflectionProperty(ImageResizer::class, 'rulesets');
        $property->setValue($subject, [array_merge([
            'usergroup' => [],
            'directories' => [['basePath' => $this->workingDirectory, 'directory' => '/', 'pattern' => '']],
            'file_types' => ['jpg', 'png'],
            'threshold' => 10 * 1024,
            'max_width' => 800,
            'max_height' => 600,
            'max_size' => 0,
            'auto_orient' => false,
            'keep_metadata' => false,
            'resize_png_with_alpha' => false,
            'conversion_mapping' => [],
        ], $overrides)]);

        return $subject;
    }

    private function createImage(string $name, int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        mt_srand(42);
        for ($i = 0; $i < 400; $i++) {
            imagefilledrectangle(
                $im,
                mt_rand(0, $width),
                mt_rand(0, $height),
                mt_rand(0, $width),
                mt_rand(0, $height),
                imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255))
            );
        }
        $fileName = $this->workingDirectory . '/' . $name;
        imagejpeg($im, $fileName, 95);

        return $fileName;
    }
}
