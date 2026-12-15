<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Member\UseCase\Command\RenameMember\RenameMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserRenamedIntegrationEvent;
use DateTimeInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reporte sur le membre le pseudo changé chez `service_identity`.
 *
 * Même contrat que `ProvisionMemberOnUserCreatedHandler` : traduction en commande, aucune
 * transaction ici, inbox marquée **après** l'effet, pas de `sign: true`. `occurredAt` est transmis
 * tel quel : c'est lui, et non l'ordre d'arrivée, qui décide quel pseudo l'emporte.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class RenameMemberOnUserRenamedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserRenamedIntegrationEvent $event): void
    {
        if ($this->ledger->hasProcessed($event->eventId, self::class)) {
            return;
        }

        $this->commandBus->dispatch(new RenameMemberCommand(
            $event->userAccountId,
            $event->username,
            $event->occurredAt->format(DateTimeInterface::ATOM),
        ));

        $this->ledger->markProcessed($event->eventId, self::class);
    }
}
