<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\ValueObject;

use App\Domain\Gallery\ValueObject\ImageFile;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageFileTest extends TestCase
{
    public function testOfKeepsWhatTheStorageReceived(): void
    {
        $file = ImageFile::of('abc.jpg', 1280, 960, 204800);

        $this->assertSame('abc.jpg', $file->getName());
        $this->assertSame(1280, $file->getWidth());
        $this->assertSame(960, $file->getHeight());
        $this->assertSame(204800, $file->getWeight());
        $this->assertSame('abc.jpg', $file->toString());
        $this->assertSame('abc.jpg', (string) $file);
    }

    /**
     * @return iterable<string, array{string, int, int, int, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'no name' => ['', 10, 10, 10, 'An image file must have a name.'];
        yield 'no width' => ['abc.jpg', 0, 10, 10, 'An image file cannot measure 0x10 pixels for 10 bytes.'];
        yield 'no height' => ['abc.jpg', 10, 0, 10, 'An image file cannot measure 10x0 pixels for 10 bytes.'];
        yield 'no weight' => ['abc.jpg', 10, 10, 0, 'An image file cannot measure 10x10 pixels for 0 bytes.'];
    }

    #[DataProvider('invalidFiles')]
    public function testOfRejectsAnAbsurdFile(string $name, int $width, int $height, int $weight, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        ImageFile::of($name, $width, $height, $weight);
    }

    public function testEqualsComparesEveryValue(): void
    {
        $file = ImageFile::of('abc.jpg', 1280, 960, 204800);

        $this->assertTrue($file->equals(ImageFile::of('abc.jpg', 1280, 960, 204800)));
        $this->assertFalse($file->equals(ImageFile::of('def.jpg', 1280, 960, 204800)));
        $this->assertFalse($file->equals(ImageFile::of('abc.jpg', 1024, 960, 204800)));
        $this->assertFalse($file->equals(ImageFile::of('abc.jpg', 1280, 768, 204800)));
        $this->assertFalse($file->equals(ImageFile::of('abc.jpg', 1280, 960, 1)));
    }
}
