<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\ValueObject;

use App\Domain\Jukebox\ValueObject\SongFile;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SongFileTest extends TestCase
{
    public function testOfKeepsEveryValue(): void
    {
        $file = SongFile::of('abc.mp3', 245000, 4738643);

        $this->assertSame('abc.mp3', $file->getName());
        $this->assertSame(245000, $file->getMsDuration());
        $this->assertSame(4738643, $file->getWeight());
        $this->assertSame('abc.mp3', $file->toString());
        $this->assertSame('abc.mp3', (string) $file);
    }

    /**
     * @return iterable<string, array{string, int, int, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'no name' => ['', 10, 10, 'A song file must have a name.'];
        yield 'no duration' => ['abc.mp3', 0, 10, 'A song file cannot last 0 ms for 10 bytes.'];
        yield 'no weight' => ['abc.mp3', 10, 0, 'A song file cannot last 10 ms for 0 bytes.'];
    }

    #[DataProvider('invalidFiles')]
    public function testOfRejectsAnAbsurdFile(string $name, int $msDuration, int $weight, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        SongFile::of($name, $msDuration, $weight);
    }

    public function testEqualsComparesEveryValue(): void
    {
        $file = SongFile::of('abc.mp3', 245000, 4738643);

        $this->assertTrue($file->equals(SongFile::of('abc.mp3', 245000, 4738643)));
        $this->assertFalse($file->equals(SongFile::of('def.mp3', 245000, 4738643)));
        $this->assertFalse($file->equals(SongFile::of('abc.mp3', 180000, 4738643)));
        $this->assertFalse($file->equals(SongFile::of('abc.mp3', 245000, 1)));
    }
}
