<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Partner\UseCase\Command\ForgetPartnerOwner\ForgetPartnerOwnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Efface le propriétaire des partenaires que le compte supprimé avait proposés.
 *
 * Second handler du même message, à côté de `DeleteMemberOnUserDeletedHandler` : l'inbox retient le
 * couple (événement, handler), chacun est donc dédupliqué, et rejoué, indépendamment de l'autre.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class ForgetPartnerOwnerOnUserDeletedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserDeletedIntegrationEvent $event): void
    {
        $this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
            new ForgetPartnerOwnerCommand($event->userAccountId),
        ));
    }
}
