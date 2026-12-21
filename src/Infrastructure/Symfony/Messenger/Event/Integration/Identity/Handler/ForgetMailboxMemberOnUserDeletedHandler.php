<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Mailbox\UseCase\Command\ForgetMailboxMember\ForgetMailboxMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Vide la messagerie du compte supprimé, et laisse ses messages chez leurs destinataires, sans
 * auteur : un message reste lisible sans lui. Un message que plus personne ne peut lire disparaît.
 *
 * Un handler de plus sur le même message (`docs/integration_events.md`) : l'inbox retient le couple
 * (événement, handler), chacun est donc dédupliqué, et rejoué, indépendamment des autres.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class ForgetMailboxMemberOnUserDeletedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserDeletedIntegrationEvent $event): void
    {
        $this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
            new ForgetMailboxMemberCommand($event->userAccountId),
        ));
    }
}
