<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\UseCase\Command\RecordSongListen\RecordSongListenCommand;
use App\Application\Jukebox\UseCase\Command\RecordSongListen\RecordSongListenCommandHandler;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Event\SongListenedEvent;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class RecordSongListenTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    /**
     * Le fait part dans la même transaction que l'incrément : l'outbox ne garde une écoute que si
     * elle a été comptée, et le `CacheInvalidationMiddleware` purge le jukebox.
     */
    public function testAListenToAKnownSongIsCountedAndPublishedInTheTransaction(): void
    {
        $song = $this->storeSong();
        $published = [];
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(function (callable $operation) use (&$published): mixed {
            $result = $operation();
            $published = $this->eventBus->published;

            return $result;
        });

        new RecordSongListenCommandHandler($this->songs, $this->clock(), $transactional, $this->eventBus)
            ->handle(new RecordSongListenCommand(JukeboxIds::SONG));

        $this->assertCount(1, $published, 'Le fait doit être publié dans la transaction.');
        $this->assertInstanceOf(SongListenedEvent::class, $published[0]);
        $this->assertSame(JukeboxIds::SONG, $published[0]->aggregateId());
        $this->assertEquals($this->now(), $published[0]->occurredOn());
        $this->assertSame([], $song->getDomainEvents());
    }

    public function testAListenToAnUnknownSongIsRefused(): void
    {
        try {
            $this->handler()->handle(new RecordSongListenCommand(JukeboxIds::SONG));
            self::fail('An unknown song should not be listened to.');
        } catch (SongNotFoundException) {
            $this->assertSame([], $this->eventBus->published);
        }
    }

    /**
     * Supprimé entre la lecture et l'UPDATE : rien n'est compté, et le fait ne part pas.
     */
    public function testAListenToASongDeletedMeanwhileIsRefused(): void
    {
        $songs = $this->createStub(SongRepositoryInterface::class);
        $songs->method('findById')->willReturn($this->storeSong());
        $songs->method('incrementListenCount')->willReturn(false);

        try {
            new RecordSongListenCommandHandler($songs, $this->clock(), $this->transactional(), $this->eventBus)
                ->handle(new RecordSongListenCommand(JukeboxIds::SONG));
            self::fail('A song deleted meanwhile should not be counted.');
        } catch (SongNotFoundException) {
            $this->assertSame([], $this->eventBus->published);
        }
    }

    public function testAnInvalidIdentifierIsRejected(): void
    {
        $this->expectException(InvalidUuidException::class);

        $this->handler()->handle(new RecordSongListenCommand('not-a-uuid'));
    }

    private function handler(): RecordSongListenCommandHandler
    {
        return new RecordSongListenCommandHandler($this->songs, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
