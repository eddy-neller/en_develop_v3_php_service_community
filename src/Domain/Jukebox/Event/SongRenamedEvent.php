<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Event;

use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Morceau renommé.
 */
final readonly class SongRenamedEvent implements SongDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private SongId $songId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getSongId(): SongId
    {
        return $this->songId;
    }

    public function aggregateId(): string
    {
        return $this->songId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.jukebox.song.renamed';
    }
}
