<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Storage\Partner;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Partner\Exception\InvalidPartnerImageException;
use App\Infrastructure\Adapter\Storage\Partner\NativePartnerImageValidator;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativePartnerImageValidatorTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testValidateAcceptsPngAndJpegImages(): void
    {
        $png = $this->createFile($this->createPng(1, 1), 'image/png');
        // JPEG 1x1 minimal : SOI, SOF0 (1x1, une composante), EOI — `getimagesize()` ne lit que l'en-tête.
        $jpeg = $this->createFile($this->createTempFile(
            "\xFF\xD8\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xD9",
        ), 'image/jpeg');

        $this->validator()->validate($png);
        $this->validator()->validate($jpeg);

        $this->addToAssertionCount(1);
    }

    public function testValidateAcceptsAProgressiveJpegMimeType(): void
    {
        $jpeg = $this->createFile($this->createTempFile(
            "\xFF\xD8\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xD9",
        ), 'image/pjpeg');

        $this->validator()->validate($jpeg);

        $this->addToAssertionCount(1);
    }

    public function testValidateRejectsWebpImages(): void
    {
        $webp = $this->createFile(
            $this->createTempFile(base64_decode('UklGRiIAAABXRUJQVlA4IBYAAADQAQCdASoBAAEAAUAmJaQAA3AA/vuUAAA=', true)),
            'image/webp',
        );

        $this->expectException(InvalidPartnerImageException::class);
        $this->expectExceptionMessage('Please upload a valid image (PNG or JPEG), "image/webp" given.');

        $this->validator()->validate($webp);
    }

    public function testValidateRejectsMimeTypeThatDoesNotMatchTheImageContent(): void
    {
        $file = $this->createFile($this->createPng(1, 1), 'image/jpeg');

        $this->expectException(InvalidPartnerImageException::class);
        $this->expectExceptionMessage('Please upload a valid image (PNG or JPEG), "image/jpeg" given.');

        $this->validator()->validate($file);
    }

    public function testValidateRejectsAnEmptyUpload(): void
    {
        $empty = $this->createFile($this->createTempFile(''), 'image/png', 0);

        $this->expectException(InvalidPartnerImageException::class);
        $this->expectExceptionMessage('Please upload an image.');

        $this->validator()->validate($empty);
    }

    public function testValidateRejectsATooLargeFile(): void
    {
        $png = $this->createFile($this->createPng(1, 1), 'image/png', 101);

        $this->expectException(InvalidPartnerImageException::class);
        $this->expectExceptionMessage('The image must be at most 100 bytes.');

        $this->validator(maxSize: 100)->validate($png);
    }

    public function testValidateRejectsUnreadableImages(): void
    {
        $file = $this->createFile($this->createTempFile('not-an-image'), 'image/png');

        $this->expectException(InvalidPartnerImageException::class);
        $this->expectExceptionMessage('The image cannot be read.');

        $this->validator()->validate($file);
    }

    public static function provideAcceptedDimensions(): Generator
    {
        yield 'At the maximum' => [4, 3];
        yield 'Below the maximum' => [1, 1];
    }

    #[DataProvider('provideAcceptedDimensions')]
    public function testValidateAcceptsDimensionsWithinBounds(int $width, int $height): void
    {
        $this->validator(maxWidth: 4, maxHeight: 3)->validate($this->createFile($this->createPng($width, $height), 'image/png'));

        $this->addToAssertionCount(1);
    }

    public static function provideRejectedDimensions(): Generator
    {
        yield 'Too wide' => [5, 3];
        yield 'Too high' => [4, 4];
    }

    #[DataProvider('provideRejectedDimensions')]
    public function testValidateRejectsDimensionsAboveTheMaximum(int $width, int $height): void
    {
        $file = $this->createFile($this->createPng($width, $height), 'image/png');

        $this->expectException(InvalidPartnerImageException::class);
        $this->expectExceptionMessage('The image must be at most 4x3 pixels.');

        $this->validator(maxWidth: 4, maxHeight: 3)->validate($file);
    }

    /**
     * PNG niveaux de gris de la taille demandée, construit octet par octet : l'image `ci`
     * n'embarque pas GD, et `getimagesize()` n'a besoin que d'un en-tête valide.
     */
    private function createPng(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data))
            . $type . $data . pack('N', crc32($type . $data));

        $rows = str_repeat("\x00" . str_repeat("\x80", $width), $height);

        return $this->createTempFile(
            "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress($rows))
            . $chunk('IEND', ''),
        );
    }

    private function createTempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'partner-image-validator-');
        if (false === $path) {
            self::fail('Unable to create temporary partner image file.');
        }

        file_put_contents($path, $contents);
        $this->paths[] = $path;

        return $path;
    }

    private function createFile(string $path, string $mimeType, ?int $size = null): FileInterface
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('isValid')->willReturn(true);
        $file->method('getPathname')->willReturn($path);
        $file->method('getMimeType')->willReturn($mimeType);
        $file->method('getSize')->willReturn($size ?? (int) filesize($path));

        return $file;
    }

    private function validator(int $maxSize = 2097152, int $maxWidth = 1280, int $maxHeight = 960): NativePartnerImageValidator
    {
        return new NativePartnerImageValidator($maxSize, $maxWidth, $maxHeight);
    }
}
