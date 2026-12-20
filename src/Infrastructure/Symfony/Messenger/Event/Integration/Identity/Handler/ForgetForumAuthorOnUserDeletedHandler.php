<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Forum\UseCase\Command\ForgetForumAuthor\ForgetForumAuthorCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Efface l'auteur des sujets et des messages du forum que le compte supprimé avait écrits, et son
 * nombre de messages : sujets et messages restent, les compteurs des catégories et des sujets ne
 * changent pas.
 *
 * Un handler de plus sur le même message (`docs/integration_events.md`) : l'inbox retient le couple
 * (événement, handler), chacun est donc dédupliqué, et rejoué, indépendamment des autres.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class ForgetForumAuthorOnUserDeletedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserDeletedIntegrationEvent $event): void
    {
        $this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
            new ForgetForumAuthorCommand($event->userAccountId),
        ));
    }
}
