<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\Model;

use App\Domain\Jukebox\Event\SongDeletedEvent;
use App\Domain\Jukebox\Event\SongFileReplacedEvent;
use App\Domain\Jukebox\Event\SongListenedEvent;
use App\Domain\Jukebox\Event\SongMovedEvent;
use App\Domain\Jukebox\Event\SongOwnerForgottenEvent;
use App\Domain\Jukebox\Event\SongRenamedEvent;
use App\Domain\Jukebox\Event\SongUploadedEvent;
use App\Domain\Jukebox\Exception\JukeboxSongEditDeniedException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SongTest extends TestCase
{
    private const string SONG_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string OTHER_CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440002';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $this->now = new DateTimeImmutable('2026-12-18 10:00:00');
    }

    public function testUploadStartsWithoutListens(): void
    {
        $song = Song::upload(
            id: SongId::fromString(self::SONG_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            ownerId: SongOwnerId::fromString(self::OWNER_ID),
            title: SongTitle::fromString('City Hunter - Without You'),
            file: SongFile::of('abc.mp3', 245000, 4738643),
            now: $this->now,
        );

        $this->assertSame(self::SONG_ID, $song->getId()->toString());
        $this->assertSame(self::CATEGORY_ID, $song->getCategoryId()->toString());
        $this->assertSame(self::OWNER_ID, $song->getOwnerId()?->toString());
        $this->assertSame('City Hunter - Without You', $song->getTitle()->toString());
        $this->assertSame('abc.mp3', $song->getFile()->getName());
        $this->assertSame(0, $song->getListenCount());
        $this->assertSame($this->now, $song->getCreatedAt());
        $this->assertSame($this->now, $song->getUpdatedAt());
        $this->assertInstanceOf(SongUploadedEvent::class, $song->releaseEvents()[0]);
    }

    public function testReconstituteRecordsNothing(): void
    {
        $song = $this->song();

        $this->assertSame(42, $song->getListenCount());
        $this->assertSame('Get Wild', $song->getTitle()->toString());
        $this->assertSame($this->createdAt, $song->getCreatedAt());
        $this->assertSame([], $song->getDomainEvents());
    }

    public function testReconstituteRefusesNegativeListens(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A song cannot have -1 listens.');

        Song::reconstitute(
            SongId::fromString(self::SONG_ID),
            CategoryId::fromString(self::CATEGORY_ID),
            null,
            SongTitle::fromString('Get Wild'),
            SongFile::of('abc.mp3', 1, 1),
            -1,
            $this->createdAt,
            $this->createdAt,
        );
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function allowedEditors(): iterable
    {
        yield 'administrator' => [self::OTHER_ID, true];
        yield 'administrator without account' => [null, true];
        yield 'its owner' => [self::OWNER_ID, false];
    }

    #[DataProvider('allowedEditors')]
    public function testAssertEditableByLetsTheAdministratorAndTheOwnerThrough(?string $editor, bool $isAdministrator): void
    {
        $this->song()->assertEditableBy(null === $editor ? null : SongOwnerId::fromString($editor), $isAdministrator);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function refusedEditors(): iterable
    {
        yield 'another moderator' => [self::OTHER_ID, self::OWNER_ID];
        yield 'nobody' => [null, self::OWNER_ID];
        yield 'anyone, once the owner is gone' => [self::OWNER_ID, null];
    }

    #[DataProvider('refusedEditors')]
    public function testAssertEditableByRefusesTheOthers(?string $editor, ?string $owner): void
    {
        $this->expectException(JukeboxSongEditDeniedException::class);
        $this->expectExceptionMessage('Only the administrator or the moderator who uploaded this song can change it.');

        $this->song($owner)->assertEditableBy(null === $editor ? null : SongOwnerId::fromString($editor), false);
    }

    public function testRename(): void
    {
        $song = $this->song();

        $song->rename(SongTitle::fromString('Get Wild (Second Version)'), $this->now);

        $this->assertSame('Get Wild (Second Version)', $song->getTitle()->toString());
        $this->assertSame($this->now, $song->getUpdatedAt());
        $this->assertInstanceOf(SongRenamedEvent::class, $song->releaseEvents()[0]);
    }

    public function testRenameToTheSameTitleRecordsNothing(): void
    {
        $song = $this->song();

        $song->rename(SongTitle::fromString(' Get Wild '), $this->now);

        $this->assertSame($this->createdAt, $song->getUpdatedAt());
        $this->assertSame([], $song->releaseEvents());
    }

    public function testMoveToAnotherCategory(): void
    {
        $song = $this->song();

        $song->moveTo(CategoryId::fromString(self::OTHER_CATEGORY_ID), $this->now);

        $this->assertSame(self::OTHER_CATEGORY_ID, $song->getCategoryId()->toString());
        $this->assertSame($this->now, $song->getUpdatedAt());
        $event = $song->releaseEvents()[0];
        $this->assertInstanceOf(SongMovedEvent::class, $event);
        $this->assertSame(self::CATEGORY_ID, $event->getPreviousCategoryId()->toString());
        $this->assertSame(self::OTHER_CATEGORY_ID, $event->getCategoryId()->toString());
    }

    public function testMoveToTheSameCategoryRecordsNothing(): void
    {
        $song = $this->song();

        $song->moveTo(CategoryId::fromString(self::CATEGORY_ID), $this->now);

        $this->assertSame($this->createdAt, $song->getUpdatedAt());
        $this->assertSame([], $song->releaseEvents());
    }

    public function testReplaceFile(): void
    {
        $song = $this->song();

        $song->replaceFile(SongFile::of('def.mp3', 180000, 1934944), $this->now);

        $this->assertSame('def.mp3', $song->getFile()->getName());
        $this->assertSame('Get Wild', $song->getTitle()->toString());
        $this->assertSame($this->now, $song->getUpdatedAt());
        $this->assertInstanceOf(SongFileReplacedEvent::class, $song->releaseEvents()[0]);
    }

    public function testForgetOwnerOnlyOnce(): void
    {
        $song = $this->song();

        $song->forgetOwner($this->now);
        $song->forgetOwner($this->now);

        $this->assertNull($song->getOwnerId());
        $events = $song->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SongOwnerForgottenEvent::class, $events[0]);
    }

    public function testRecordListenRecordsTheFactWithoutRevisingTheSong(): void
    {
        $song = $this->song();

        $song->recordListen($this->now);

        $events = $song->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SongListenedEvent::class, $events[0]);
        $this->assertSame($this->now, $events[0]->occurredOn());
        $this->assertSame(42, $song->getListenCount(), 'Le compteur est écrit par le repository.');
        $this->assertSame($this->createdAt, $song->getUpdatedAt());
    }

    public function testDelete(): void
    {
        $song = $this->song();

        $song->delete($this->now);

        $this->assertInstanceOf(SongDeletedEvent::class, $song->releaseEvents()[0]);
    }

    private function song(?string $owner = self::OWNER_ID): Song
    {
        return Song::reconstitute(
            id: SongId::fromString(self::SONG_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            ownerId: null === $owner ? null : SongOwnerId::fromString($owner),
            title: SongTitle::fromString('Get Wild'),
            file: SongFile::of('abc.mp3', 245000, 4738643),
            listenCount: 42,
            createdAt: $this->createdAt,
            updatedAt: $this->createdAt,
        );
    }
}
