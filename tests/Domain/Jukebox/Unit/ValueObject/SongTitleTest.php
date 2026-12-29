<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\ValueObject;

use App\Domain\Jukebox\Exception\InvalidSongTitleException;
use App\Domain\Jukebox\ValueObject\SongTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SongTitleTest extends TestCase
{
    public function testFromStringTrimsTheTitle(): void
    {
        $this->assertSame('Get Wild', SongTitle::fromString('  Get Wild ')->toString());
        $this->assertSame('Get Wild', (string) SongTitle::fromString('Get Wild'));
    }

    public function testFromFileNameDropsTheExtension(): void
    {
        $this->assertSame('City Hunter - Without You', SongTitle::fromFileName('City Hunter - Without You.mp3')->toString());
        $this->assertSame('Get Wild (Second Version)', SongTitle::fromFileName(' Get Wild (Second Version).MP3')->toString());
    }

    public function testFromFileNameStillValidatesTheTitle(): void
    {
        $this->expectException(InvalidSongTitleException::class);
        $this->expectExceptionMessage('The file gives no usable title: please enter one.');

        SongTitle::fromFileName('.mp3');
    }

    public function testTryFromIgnoresATitleThatCannotBeUsed(): void
    {
        $this->assertSame('Été', SongTitle::tryFrom(' Été ')?->toString());
        $this->assertNull(SongTitle::tryFrom('X'));
        $this->assertNull(SongTitle::tryFrom(str_repeat('a', 256)));
        $this->assertNull(SongTitle::tryFrom("Get\x07Wild"));
        $this->assertNull(SongTitle::tryFrom("Caf\xE9"));
    }

    public function testBoundsAreAccepted(): void
    {
        $this->assertSame('Ab', SongTitle::fromString('Ab')->toString());
        $this->assertSame(255, mb_strlen(SongTitle::fromString(str_repeat('é', 255))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidTitles(): iterable
    {
        yield 'empty' => ['  ', 'The song title cannot be empty.'];
        yield 'too short' => ['A', 'The song title must be at least 2 characters long.'];
        yield 'too long' => [str_repeat('a', 256), 'The song title must be at most 255 characters long.'];
    }

    #[DataProvider('invalidTitles')]
    public function testFromStringRejectsAnInvalidTitle(string $title, string $message): void
    {
        $this->expectException(InvalidSongTitleException::class);
        $this->expectExceptionMessage($message);

        SongTitle::fromString($title);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(SongTitle::fromString('Get Wild')->equals(SongTitle::fromString(' Get Wild')));
        $this->assertFalse(SongTitle::fromString('Get Wild')->equals(SongTitle::fromString('Without You')));
    }
}
