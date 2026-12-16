<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Member\Storage;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Member\Exception\InvalidMemberUserbarException;
use App\Infrastructure\Adapter\Member\Storage\NativeMemberUserbarValidator;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativeMemberUserbarValidatorTest extends TestCase
{
    /** GIF 1x1 (GIF89a), le plus petit qui soit lisible par `getimagesize()`. */
    private const string GIF_1X1 = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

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

    public function testValidateAcceptsPngGifAndJpegOfTheExactSize(): void
    {
        $this->validator()->validate($this->createFile($this->createPng(350, 19), 'image/png'));
        $this->validator(width: 1, height: 1)->validate($this->createFile($this->createTempFile(base64_decode(self::GIF_1X1, true)), 'image/gif'));
        $this->validator(width: 1, height: 1)->validate($this->createFile($this->createTempFile(
            "\xFF\xD8\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00\xFF\xD9",
        ), 'image/pjpeg'));

        $this->addToAssertionCount(1);
    }

    public static function provideWrongDimensions(): Generator
    {
        yield 'smaller' => [349, 19];
        yield 'wider' => [351, 19];
        yield 'taller' => [350, 20];
    }

    /**
     * Dimensions **exactes**, pas bornées : c'est le format d'une userbar, partout où elle s'affiche.
     */
    #[DataProvider('provideWrongDimensions')]
    public function testValidateRejectsAnyOtherSize(int $width, int $height): void
    {
        $file = $this->createFile($this->createPng($width, $height), 'image/png');

        $this->expectException(InvalidMemberUserbarException::class);
        $this->expectExceptionMessage('The userbar must be exactly 350x19 pixels.');

        $this->validator()->validate($file);
    }

    public function testValidateRejectsAMimeTypeThatDoesNotMatchTheContent(): void
    {
        $file = $this->createFile($this->createPng(350, 19), 'image/gif');

        $this->expectException(InvalidMemberUserbarException::class);
        $this->expectExceptionMessage('Please upload a valid userbar (PNG, GIF or JPEG), "image/gif" given.');

        $this->validator()->validate($file);
    }

    public function testValidateRejectsWebp(): void
    {
        $this->expectException(InvalidMemberUserbarException::class);

        $this->validator()->validate($this->createFile($this->createPng(350, 19), 'image/webp'));
    }

    public function testValidateRejectsAFailedUploadEvenWithContent(): void
    {
        // Un envoi interrompu ou coupé par PHP (`upload_max_filesize`) : la taille n'est pas nulle,
        // c'est `isValid()` seul qui doit le refuser.
        $file = $this->createStub(FileInterface::class);
        $file->method('isValid')->willReturn(false);
        $file->method('getSize')->willReturn(100);

        $this->expectException(InvalidMemberUserbarException::class);
        $this->expectExceptionMessage('Please upload a userbar.');

        $this->validator()->validate($file);
    }

    public function testValidateRejectsAnEmptyUpload(): void
    {
        $this->expectException(InvalidMemberUserbarException::class);
        $this->expectExceptionMessage('Please upload a userbar.');

        $this->validator()->validate($this->createFile($this->createTempFile(''), 'image/png', 0));
    }

    public function testValidateRejectsATooLargeFile(): void
    {
        $this->expectException(InvalidMemberUserbarException::class);
        $this->expectExceptionMessage('The userbar must be at most 100 bytes.');

        $this->validator(maxSize: 100)->validate($this->createFile($this->createPng(350, 19), 'image/png', 101));
    }

    public function testValidateRejectsAnUnreadableImage(): void
    {
        $this->expectException(InvalidMemberUserbarException::class);
        $this->expectExceptionMessage('The userbar cannot be read.');

        $this->validator()->validate($this->createFile($this->createTempFile('not-an-image'), 'image/png'));
    }

    /**
     * PNG construit octet par octet : l'image `ci` n'embarque pas GD.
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
        $path = tempnam(sys_get_temp_dir(), 'userbar-validator-');
        if (false === $path) {
            self::fail('Unable to create temporary userbar file.');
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

    private function validator(int $maxSize = 204800, int $width = 350, int $height = 19): NativeMemberUserbarValidator
    {
        return new NativeMemberUserbarValidator($maxSize, $width, $height);
    }
}
