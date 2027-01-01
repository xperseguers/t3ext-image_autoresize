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

namespace Causal\ImageAutoresize\Utility;

use TYPO3\CMS\Core\Resource\Driver\DriverRegistry;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\ExtractorRegistry;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * This is a generic image utility.
 *
 * @category    Utility
 * @author      Xavier Perseguers <xavier@causal.ch>
 * @license     https://www.gnu.org/licenses/gpl-3.0.html
 */
class ImageUtility
{
    /**
     * Returns the EXIF orientation of a given picture.
     *
     * @param string $fileName
     * @return int
     */
    public static function getOrientation(string $fileName): int
    {
        $orientation = 1; // Fallback to "straight"
        $metadata = static::getMetadata($fileName);
        if (isset($metadata['Orientation'])) {
            $orientation = $metadata['Orientation'];
        }
        return $orientation;
    }

    /**
     * Returns metadata from a given file.
     *
     * @param string $fileName
     * @param bool $fullExtract
     * @return array
     */
    public static function getMetadata(string $fileName, bool $fullExtract = false): array
    {
        $metadata = static::getBasicMetadata($fileName);

        if ($fullExtract && !empty($metadata)) {
            $virtualFileObject = static::getVirtualFileObject($fileName, $metadata);
            $extractorRegistry = GeneralUtility::makeInstance(ExtractorRegistry::class);
            $extractionServices = $extractorRegistry->getExtractorsWithDriverSupport('Local');

            $newMetadata = [
                0 => $metadata,
            ];

            foreach ($extractionServices as $priority => $services) {
                // Since TYPO3 v12, $services is not an array of $services anymore but the service itself
                if (!is_array($services)) {
                    $services = [$services];
                }
                foreach ($services as $service) {
                    if ($service->canProcess($virtualFileObject)) {
                        $newMetadata[$priority] = $service->extractMetaData($virtualFileObject, $newMetadata);
                    }
                }
            }

            ksort($newMetadata);
            foreach ($newMetadata as $data) {
                $metadata = array_merge($metadata, $data);
            }
        }

        return $metadata;
    }

    /**
     * Creates a virtual File object to be used transparently by external
     * metadata extraction services as if it would come from standard FAL.
     *
     * @param string $fileName
     * @param array $metadata
     * @return File
     */
    protected static function getVirtualFileObject(string $fileName, array $metadata): File
    {
        $recordData = [
            'uid' => 0,
            'pid' => 0,
            'name' => 'Temporary Upload Storage',
            'description' => 'Internal storage, mounting the temporary PHP upload directory.',
            'driver' => 'Local',
            'processingfolder' => '',
            // legacy code
            'configuration' => '',
            'is_online' => true,
            'is_browsable' => false,
            'is_public' => false,
            'is_writable' => false,
            'is_default' => false,
        ];
        $storageConfiguration = [
            'basePath' => PathUtility::dirname($fileName),
            'pathType' => 'absolute',
        ];

        // Borrow business logic from \TYPO3\CMS\Core\Utility\PathUtility::isAllowedAdditionalPath()
        // See https://typo3.org/security/advisory/typo3-core-sa-2024-001
        $allowedPaths = $GLOBALS['TYPO3_CONF_VARS']['BE']['lockRootPath'] ?? [];
        if (is_string($allowedPaths)) {
            // The setting was a string before and is now an array
            // For compatibility reasons, we cast a string to an array here for now
            $allowedPaths = [$allowedPaths];
        }
        $backupLockRootPath = $allowedPaths;
        $allowedPaths[] = $storageConfiguration['basePath'];
        $GLOBALS['TYPO3_CONF_VARS']['BE']['lockRootPath'] = $allowedPaths;
        $driverRegistry = GeneralUtility::makeInstance(DriverRegistry::class);
        $driverClass = $driverRegistry->getDriverClass($recordData['driver']);
        $driverObject = GeneralUtility::makeInstance($driverClass, (array)$storageConfiguration);
        $recordData['configuration'] = $storageConfiguration;
        $virtualStorage = GeneralUtility::makeInstance(ResourceStorage::class, $driverObject, $recordData);
        // Restore the original lockRootPath
        $GLOBALS['TYPO3_CONF_VARS']['BE']['lockRootPath'] = $backupLockRootPath;
        $name = PathUtility::basename($fileName);
        $extension = strtolower(substr($name, strrpos($name, '.') + 1));

        /** @var File $virtualFileObject */
        $virtualFileObject = GeneralUtility::makeInstance(
            File::class,
            [
                'identifier' => '/' . $name,
                'name' => $name,
                'extension' => $extension,
            ],
            $virtualStorage,
            $metadata
        );

        return $virtualFileObject;
    }

    /**
     * Returns metadata from a given file using basic, built-in, PHP-based extractor.
     *
     * @param string $fileName
     * @return array
     */
    protected static function getBasicMetadata(string $fileName): array
    {
        $extension = strtolower(substr($fileName, strrpos($fileName, '.') + 1));
        $metadata = [];
        if (GeneralUtility::inList('jpg,jpeg,tif,tiff', $extension) && function_exists('exif_read_data')) {
            $exif = @exif_read_data($fileName);
            if ($exif) {
                $metadata = $exif;
                // Fix description coming from EXIF
                $metadata['ImageDescription'] = static::safeUtf8Encode($metadata['ImageDescription'] ?? '');

                // Process the longitude/latitude/altitude
                if (isset($metadata['GPSLatitude']) && is_array($metadata['GPSLatitude'])) {
                    $reference = isset($metadata['GPSLatitudeRef']) ? $metadata['GPSLatitudeRef'] : 'N';
                    $decimal = static::rationalToDecimal($metadata['GPSLatitude']);
                    $decimal *= $reference === 'N' ? 1 : -1;
                    $metadata['GPSLatitudeDecimal'] = $decimal;
                }
                if (isset($metadata['GPSLongitude']) && is_array($metadata['GPSLongitude'])) {
                    $reference = isset($metadata['GPSLongitudeRef']) ? $metadata['GPSLongitudeRef'] : 'E';
                    $decimal = static::rationalToDecimal($metadata['GPSLongitude']);
                    $decimal *= $reference === 'E' ? 1 : -1;
                    $metadata['GPSLongitudeDecimal'] = $decimal;
                }
                if (isset($metadata['GPSAltitude'])) {
                    $rationalParts = explode('/', $metadata['GPSAltitude']);
                    if (!empty($rationalParts[1])) {
                        $metadata['GPSAltitudeDecimal'] = $rationalParts[0] / $rationalParts[1];
                    } else {
                        $metadata['GPSAltitudeDecimal'] = 0;
                    }
                }
            }
            // Try to extract IPTC data
            $imageinfo = [];
            if (function_exists('iptcparse') && getimagesize($fileName, $imageinfo)) {
                if (isset($imageinfo['APP13'])) {
                    $data = iptcparse($imageinfo['APP13']);
                    $mapping = [
                        '2#005' => 'Title',
                        '2#025' => 'Keywords',
                        '2#040' => 'Instructions',
                        '2#080' => 'Creator',
                        '2#085' => 'CreatorFunction',
                        '2#090' => 'City',
                        '2#092' => 'Location',
                        '2#095' => 'Region',
                        '2#100' => 'CountryCode',
                        '2#101' => 'Country',
                        '2#103' => 'IdentifierWork',
                        '2#105' => 'CreatorTitle',
                        '2#110' => 'Credit',
                        '2#115' => 'Source',
                        '2#116' => 'Copyright',
                        '2#120' => 'Description',
                        '2#122' => 'DescriptionAuthor',
                    ];
                    foreach ($mapping as $iptcKey => $metadataKey) {
                        if (isset($data[$iptcKey])) {
                            $metadata['IPTC' . $metadataKey] = static::safeUtf8Encode($data[$iptcKey][0]);
                        }
                    }
                }
            }
        }
        return $metadata;
    }

    /**
     * Safely converts some text to UTF-8.
     *
     * @param string|null $text
     * @return string|null
     */
    protected static function safeUtf8Encode(?string $text): ?string
    {
        if (function_exists('mb_detect_encoding')) {
            $sourceEncoding = mb_detect_encoding($text ?? '', mb_detect_order(), true);
            if ($sourceEncoding === false) {
                // The default detect order is ASCII + UTF-8 only, so strict detection
                // fails for legacy IPTC/EXIF values written in ISO-8859-1/Windows-1252
                // (e.g. "\xD6sterreich"). Such a value would otherwise be passed on
                // unchanged and rejected by a utf8mb4 column.
                $sourceEncoding = 'Windows-1252';
            }
            if ($sourceEncoding !== 'UTF-8' && $sourceEncoding !== 'ASCII') {
                $text = mb_convert_encoding($text ?? '', 'UTF-8', $sourceEncoding);
            }
        } else {
            // Fall back to hack
            $encodedText = utf8_encode($text);
            if (!str_contains($encodedText, 'Ã')) {
                $text = $encodedText;
            }
        }
        return $text;
    }

    /**
     * Converts an EXIF rational into its decimal representation.
     *
     * @param array $components
     * @return float
     */
    protected static function rationalToDecimal(array $components): float
    {
        foreach ($components as $key => $value) {
            $rationalParts = explode('/', $value);
            if (!empty($rationalParts[1])) {
                $components[$key] = $rationalParts[0] / $rationalParts[1];
            } else {
                $components[$key] = 0;
            }
        }
        [$hours, $minutes, $seconds] = $components;

        return $hours + ($minutes / 60) + ($seconds / 3600);
    }

    /**
     * Returns true if the given picture is rotated.
     *
     * @param int $orientation EXIF orientation
     * @return bool
     * @see http://www.impulseadventure.com/photo/exif-orientation.html
     */
    public static function isRotated(int $orientation): bool
    {
        $ret = false;
        switch ($orientation) {
            case 2: // horizontal flip
            case 3: // 180°
            case 4: // vertical flip
            case 5: // vertical flip + 90 rotate right
            case 6: // 90° rotate right
            case 7: // horizontal flip + 90 rotate right
            case 8: // 90° rotate left
                $ret = true;
                break;
        }
        return $ret;
    }

    /**
     * Resets the EXIF orientation flag of a picture.
     *
     * @param string $fileName
     * @see http://sylvana.net/jpegcrop/exif_orientation.html
     */
    public static function resetOrientation(string $fileName): void
    {
        JpegExifOrient::setOrientation($fileName, 1);
    }

    /**
     * Returns true if the given PNG file contains transparency information.
     *
     * @param string $fileName
     * @return bool
     */
    public static function isTransparentPng(string $fileName): bool
    {
        $bytes = file_get_contents($fileName, false, null, 24, 2);    // read 24th and 25th bytes
        $byte24 = ord(substr($bytes, 0, 1));
        $byte25 = ord(substr($bytes, 1, 1));
        if ($byte24 === 16 || $byte25 === 6 || $byte25 === 4) {
            return true;
        }
        $content = file_get_contents($fileName);
        return str_contains($content, 'tRNS');

    }

    /**
     * Returns true if the given PNG, JPEG, TIFF or WebP file carries a C2PA
     * manifest (Content Credentials). Only the presence of the manifest is
     * checked, it is neither parsed nor validated.
     *
     * @param string $fileName
     * @return bool
     * @see https://c2pa.org/specifications/
     */
    public static function hasC2paManifest(string $fileName): bool
    {
        if (($fh = @fopen($fileName, 'rb')) === false) {
            return false;
        }

        try {
            $signature = (string)fread($fh, 12);

            if (str_starts_with($signature, "\x89PNG\r\n\x1a\n")) {
                return static::pngHasC2paManifest($fh);
            }
            if (str_starts_with($signature, "\xFF\xD8")) {
                return static::jpegHasC2paManifest($fh);
            }
            if (in_array(substr($signature, 0, 4), ["II*\x00", "MM\x00*", "II+\x00", "MM\x00+"], true)) {
                return static::tiffHasC2paManifest($fh);
            }
            if (str_starts_with($signature, 'RIFF') && substr($signature, 8, 4) === 'WEBP') {
                return static::webpHasC2paManifest($fh);
            }

            return false;
        } finally {
            fclose($fh);
        }
    }

    /**
     * Looks for a caBX chunk before IEND.
     *
     * @param resource $fh
     * @return bool
     */
    protected static function pngHasC2paManifest($fh): bool
    {
        fseek($fh, 8);
        while (strlen($header = (string)fread($fh, 8)) === 8) {
            $length = unpack('N', substr($header, 0, 4))[1];
            $type = substr($header, 4, 4);
            if ($type === 'caBX') {
                return true;
            }
            if ($type === 'IEND' || fseek($fh, $length + 4, SEEK_CUR) !== 0) {
                break;
            }
        }
        return false;
    }

    /**
     * Looks for an APP11 segment holding a JUMBF box labelled c2pa before the
     * first SOS. Fill bytes (0xFF) before a marker are skipped.
     *
     * @param resource $fh
     * @return bool
     */
    protected static function jpegHasC2paManifest($fh): bool
    {
        fseek($fh, 2);
        while (($byte = fgetc($fh)) === "\xFF") {
            do {
                $byte = fgetc($fh);
            } while ($byte === "\xFF");
            if ($byte === false) {
                break;
            }
            $code = ord($byte);
            if ($code === 0x01 || ($code >= 0xD0 && $code <= 0xD7)) {
                continue;
            }
            if ($code === 0xDA || $code === 0xD9 || strlen($lengthBytes = (string)fread($fh, 2)) !== 2) {
                break;
            }
            $length = unpack('n', $lengthBytes)[1];
            if ($length < 2) {
                break;
            }
            if ($code === 0xEB) {
                $segment = (string)fread($fh, $length - 2);
                if (str_contains($segment, 'jumb') && str_contains($segment, 'c2pa')) {
                    return true;
                }
                continue;
            }
            if (fseek($fh, $length - 2, SEEK_CUR) !== 0) {
                break;
            }
        }
        return false;
    }

    /**
     * Looks for the C2PA tag 0xCD41 (52545) in the IFDs of a TIFF or BigTIFF.
     *
     * @param resource $fh
     * @return bool
     */
    protected static function tiffHasC2paManifest($fh): bool
    {
        fseek($fh, 0);
        $header = (string)fread($fh, 16);
        $littleEndian = str_starts_with($header, 'II');
        $short = $littleEndian ? 'v' : 'n';
        $long = $littleEndian ? 'V' : 'N';
        $bigTiff = unpack($short, substr($header, 2, 2))[1] === 43;

        $readOffset = static function (string $bytes) use ($littleEndian, $long): int {
            if (strlen($bytes) === 8) {
                $first = unpack($long, substr($bytes, 0, 4))[1];
                $second = unpack($long, substr($bytes, 4, 4))[1];
                return $littleEndian ? $first + ($second << 32) : ($first << 32) + $second;
            }
            return unpack($long, $bytes)[1];
        };

        if ($bigTiff) {
            if (strlen($header) < 16) {
                return false;
            }
            $offset = $readOffset(substr($header, 8, 8));
            $countSize = 8;
            $entrySize = 20;
        } else {
            if (strlen($header) < 8) {
                return false;
            }
            $offset = $readOffset(substr($header, 4, 4));
            $countSize = 2;
            $entrySize = 12;
        }

        $visited = [];
        while ($offset > 0 && !isset($visited[$offset]) && count($visited) < 100) {
            $visited[$offset] = true;
            if (fseek($fh, $offset) !== 0 || strlen($countBytes = (string)fread($fh, $countSize)) !== $countSize) {
                break;
            }
            $count = $bigTiff ? $readOffset($countBytes) : unpack($short, $countBytes)[1];
            if ($count > 4096) {
                break;
            }
            $entries = (string)fread($fh, $count * $entrySize);
            if (strlen($entries) !== $count * $entrySize) {
                break;
            }
            for ($i = 0; $i < $count; $i++) {
                if (unpack($short, substr($entries, $i * $entrySize, 2))[1] === 0xCD41) {
                    return true;
                }
            }
            $nextBytes = (string)fread($fh, $bigTiff ? 8 : 4);
            if (strlen($nextBytes) !== ($bigTiff ? 8 : 4)) {
                break;
            }
            $offset = $readOffset($nextBytes);
        }
        return false;
    }

    /**
     * Looks for a C2PA chunk in a WebP (RIFF) file.
     *
     * @param resource $fh
     * @return bool
     */
    protected static function webpHasC2paManifest($fh): bool
    {
        fseek($fh, 12);
        while (strlen($header = (string)fread($fh, 8)) === 8) {
            if (substr($header, 0, 4) === 'C2PA') {
                return true;
            }
            $size = unpack('V', substr($header, 4, 4))[1];
            if (fseek($fh, $size + ($size & 1), SEEK_CUR) !== 0) {
                break;
            }
        }
        return false;
    }

    /**
     * Returns true if the given GIF file is animated.
     *
     * @param string $fileName
     * @return bool
     * @throws \RuntimeException
     */
    public static function isAnimatedGif(string $fileName): bool
    {
        if (($fh = fopen($fileName, 'rb')) === false) {
            throw new \RuntimeException('Can\'t open ' . $fileName, 1454678600);
        }
        $count = 0;
        // An animated gif contains multiple "frames", with each frame having a
        // header made up of:
        // - a static 4-byte sequence (\x00\x21\xF9\x04)
        // - 4 variable bytes
        // - a static 2-byte sequence (\x00\x2C)

        // We read through the file til we reach the end of the file, or we've found
        // at least 2 frame headers
        while (!feof($fh) && $count < 2) {
            $chunk = fread($fh, 1024 * 100); // read 100kb at a time
            $count += preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $chunk, $matches);
        }

        fclose($fh);
        return $count > 1;
    }

}
