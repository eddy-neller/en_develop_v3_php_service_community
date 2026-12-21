<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\Double;

use App\Application\Shared\Port\DomainEventBusInterface;
use App\Domain\SharedKernel\Event\DomainEventInterface;

final class RecordingEventBus implements DomainEventBusInterface
{
    /** @var list<DomainEventInterface> */
    public array $published = [];

    public function publishAll(array $events): void
    {
        foreach ($events as $event) {
            $this->published[] = $event;
        }
    }

    /**
     * @return list<class-string>
     */
    public function publishedClasses(): array
    {
        return array_map(static fn (DomainEventInterface $event): string => $event::class, $this->published);
    }
}
