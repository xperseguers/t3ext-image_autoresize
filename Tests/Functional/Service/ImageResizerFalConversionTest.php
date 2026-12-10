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
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases for the conversion of images known to FAL by
 * \Causal\ImageAutoresize\Service\ImageResizer.
 */
class ImageResizerFalConversionTest extends FunctionalTestCase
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

    private ResourceStorage $storage;

    private string $storagePath = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_executable('/usr/bin/convert') && !is_executable('/usr/bin/magick')) {
            self::markTestSkipped('ImageMagick is not available.');
        }
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is not available.');
        }

        $this->storagePath = Environment::getPublicPath() . '/fileadmin_conversion_test';
        GeneralUtility::mkdir_deep($this->storagePath);

        $storageRepository = $this->get(StorageRepository::class);
        $storageUid = $storageRepository->createLocalStorage(
            'Conversion test',
            'fileadmin_conversion_test',
            'relative',
            '',
            false
        );
        $this->storage = $storageRepository->findByUid($storageUid);
    }

    protected function tearDown(): void
    {
        if ($this->storagePath !== '') {
            chmod($this->storagePath, 0777);
            GeneralUtility::rmdir($this->storagePath, true);
        }
        parent::tearDown();
    }

    #[Test]
    public function existingFalFileIsReusedWhenConvertingGivenFileObject(): void
    {
        $file = $this->createFalPng('big.png');
        $uid = $file->getUid();

        $result = $this->createSubject()->processFile(
            $this->storagePath . '/big.png',
            'big.png',
            $this->storagePath,
            $file
        );

        self::assertSame($this->storagePath . '/big.jpg', $result);
        self::assertFileExists($result);
        self::assertFileDoesNotExist($this->storagePath . '/big.png');
        self::assertSame(IMAGETYPE_JPEG, getimagesize($result)[2]);
        self::assertSame($uid, $file->getUid());
        $fileFromStorage = $this->storage->getFile('/big.jpg');
        self::assertSame($uid, $fileFromStorage->getUid());
        self::assertSame('image/jpeg', $fileFromStorage->getMimeType());
        self::assertSame(800, $fileFromStorage->getProperty('width'));
    }

    #[Test]
    public function existingFalFileIsReusedWhenConvertingFromFilePathOnly(): void
    {
        $file = $this->createFalPng('big.png');
        $uid = $file->getUid();

        $result = $this->createSubject()->processFile($this->storagePath . '/big.png');

        self::assertSame($this->storagePath . '/big.jpg', $result);
        self::assertFileDoesNotExist($this->storagePath . '/big.png');
        self::assertSame($uid, $this->storage->getFile('/big.jpg')->getUid());
    }

    #[Test]
    public function returnedFileNameIsInSyncWhenStorageResolvesNameConflict(): void
    {
        $this->createFalPng('big.png');
        copy($this->createJpeg('other.jpg'), $this->storagePath . '/big.jpg');
        $file = $this->storage->getFile('/big.png');

        $result = $this->createSubject()->processFile(
            $this->storagePath . '/big.png',
            'big.png',
            $this->storagePath,
            $file
        );

        self::assertNotSame($this->storagePath . '/big.jpg', $result);
        self::assertFileExists($result);
        self::assertSame(IMAGETYPE_JPEG, getimagesize($result)[2]);
        self::assertSame('/' . basename($result), $file->getIdentifier());
        self::assertFileExists($this->storagePath . '/big.jpg');
    }

    #[Test]
    public function originalStateIsRestoredWhenRenameFails(): void
    {
        $file = $this->createFalPng('big.png');
        $notifications = [];
        // The storage cannot rename the file anymore
        chmod($this->storagePath, 0555);

        $result = $this->createSubject()->processFile(
            $this->storagePath . '/big.png',
            'big.png',
            $this->storagePath,
            $file,
            null,
            static function (string $message, ContextualFeedbackSeverity|int $severity) use (&$notifications): void {
                $notifications[] = [$message, $severity];
            }
        );
        chmod($this->storagePath, 0777);

        self::assertSame($this->storagePath . '/big.png', $result);
        self::assertFileExists($this->storagePath . '/big.png');
        self::assertSame('big.png', $file->getName());
        self::assertSame('image/png', $file->getMimeType());
        self::assertCount(1, $notifications);
        self::assertSame(ContextualFeedbackSeverity::ERROR, $notifications[0][1]);
        self::assertSame([], $this->findTemporaryFiles());
    }

    #[Test]
    public function originalStateIsRestoredWhenReplacementFails(): void
    {
        $file = $this->createFalPng('big.png');
        $notifications = [];

        $failingStorage = self::createStub(ResourceStorage::class);
        $failingStorage->method('renameFile')->willReturnCallback(
            function (File $f, string $name): File {
                // Forward to the real storage, with the (updated) MIME type of the file we got
                $realFile = $this->storage->getFile($f->getIdentifier());
                $realFile->updateProperties(['mime_type' => $f->getMimeType()]);

                return $this->storage->renameFile($realFile, $name);
            }
        );
        $failingStorage->method('replaceFile')->willThrowException(new \RuntimeException('Replacement failed'));
        // Bind the file object to the failing storage
        $fileWithFailingStorage = new File($file->getProperties(), $failingStorage);

        $result = $this->createSubject()->processFile(
            $this->storagePath . '/big.png',
            'big.png',
            $this->storagePath,
            $fileWithFailingStorage,
            null,
            static function (string $message, ContextualFeedbackSeverity|int $severity) use (&$notifications): void {
                $notifications[] = [$message, $severity];
            }
        );

        self::assertSame($this->storagePath . '/big.png', $result);
        self::assertFileExists($this->storagePath . '/big.png');
        self::assertFileDoesNotExist($this->storagePath . '/big.jpg');
        self::assertSame(IMAGETYPE_PNG, getimagesize($this->storagePath . '/big.png')[2]);
        $restoredFile = $this->storage->getFile('/big.png');
        self::assertSame($file->getUid(), $restoredFile->getUid());
        self::assertSame('image/png', $restoredFile->getMimeType());
        self::assertSame([['Replacement failed', ContextualFeedbackSeverity::ERROR]], $notifications);
        self::assertSame([], $this->findTemporaryFiles());
    }

    #[Test]
    public function imageIsNotProcessedWhileConvertedFileIsBeingReplaced(): void
    {
        $fileName = $this->createJpeg('big.jpg');
        $originalSize = filesize($fileName);
        $flag = new \ReflectionProperty(ImageResizer::class, 'replacingConvertedFile');
        $flag->setValue(null, true);

        try {
            $result = $this->createSubject()->processFile($fileName);
        } finally {
            $flag->setValue(null, false);
        }

        self::assertSame($fileName, $result);
        self::assertSame($originalSize, filesize($fileName));
    }

    #[Test]
    public function reentrancyGuardIsReleasedAfterConversion(): void
    {
        $file = $this->createFalPng('big.png');

        $this->createSubject()->processFile($this->storagePath . '/big.png', 'big.png', $this->storagePath, $file);

        $flag = new \ReflectionProperty(ImageResizer::class, 'replacingConvertedFile');
        self::assertFalse($flag->getValue());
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
            'directories' => [['basePath' => $this->storagePath, 'directory' => '/', 'pattern' => '']],
            'file_types' => ['jpg', 'png'],
            'threshold' => 10 * 1024,
            'max_width' => 800,
            'max_height' => 600,
            'max_size' => 0,
            'auto_orient' => false,
            'keep_metadata' => false,
            'resize_png_with_alpha' => false,
            'conversion_mapping' => ['png' => 'jpg'],
        ], $overrides)]);

        return $subject;
    }

    private function createFalPng(string $name): File
    {
        $source = $this->createJpeg('source.jpg');
        imagepng(imagecreatefromjpeg($source), $this->storagePath . '/' . $name, 0);
        unlink($source);

        return $this->storage->getFile('/' . $name);
    }

    private function createJpeg(string $name): string
    {
        $width = 2400;
        $height = 1600;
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
        $fileName = $this->storagePath . '/' . $name;
        imagejpeg($im, $fileName, 95);

        return $fileName;
    }

    /**
     * @return list<string>
     */
    private function findTemporaryFiles(): array
    {
        return array_values(array_filter(
            scandir($this->storagePath) ?: [],
            static fn(string $name): bool => !in_array($name, ['.', '..', '_processed_', 'big.png', 'big.jpg', 'other.jpg'], true)
        ));
    }
}
