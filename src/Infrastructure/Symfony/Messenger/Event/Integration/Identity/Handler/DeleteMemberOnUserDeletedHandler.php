<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Member\UseCase\Command\DeleteMember\DeleteMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Fait du membre du compte supprimé une pierre tombale.
 *
 * Même contrat que `ProvisionMemberOnUserCreatedHandler`. Ce message peut arriver **avant** celui
 * qui annonce la création du compte : le cas d'usage pose alors la pierre tombale, que le
 * provisionnement tardif respectera.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class DeleteMemberOnUserDeletedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserDeletedIntegrationEvent $event): void
    {
        if ($this->ledger->hasProcessed($event->eventId, self::class)) {
            return;
        }

        $this->commandBus->dispatch(new DeleteMemberCommand($event->userAccountId));

        $this->ledger->markProcessed($event->eventId, self::class);
    }
}
