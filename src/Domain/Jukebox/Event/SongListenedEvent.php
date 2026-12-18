<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Event;

use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Un visiteur a écouté un morceau. Rien sur le visiteur : ni compte, ni adresse.
 */
final readonly class SongListenedEvent implements SongDomainEventInterface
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
        return 'community.jukebox.song.listened';
    }
}
