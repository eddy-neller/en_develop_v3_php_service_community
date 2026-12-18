<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Jukebox\UseCase\Command\ForgetJukeboxSongOwner\ForgetJukeboxSongOwnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Efface l'auteur des morceaux que le compte supprimé avait déposés dans le jukebox.
 *
 * Un handler de plus sur le même message, à côté de `DeleteMemberOnUserDeletedHandler`, de
 * `ForgetPartnerOwnerOnUserDeletedHandler` et de `ForgetGalleryImageOwnerOnUserDeletedHandler` : l'inbox retient le couple (événement, handler), chacun
 * est donc dédupliqué, et rejoué, indépendamment des autres.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class ForgetJukeboxSongOwnerOnUserDeletedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserDeletedIntegrationEvent $event): void
    {
        $this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
            new ForgetJukeboxSongOwnerCommand($event->userAccountId),
        ));
    }
}
