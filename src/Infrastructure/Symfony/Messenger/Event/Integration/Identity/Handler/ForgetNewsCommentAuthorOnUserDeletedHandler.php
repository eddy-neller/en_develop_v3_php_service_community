<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\News\UseCase\Command\ForgetCommentAuthor\ForgetCommentAuthorCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Efface l'auteur des commentaires d'actualité que le compte supprimé avait écrits : ils restent,
 * et le nombre de commentaires de chaque article ne change pas.
 *
 * Un handler de plus sur le même message (`docs/integration_events.md`) : l'inbox retient le couple
 * (événement, handler), chacun est donc dédupliqué, et rejoué, indépendamment des autres.
 */
#[AsMessageHandler(bus: 'event.bus')]
final readonly class ForgetNewsCommentAuthorOnUserDeletedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    public function __invoke(UserDeletedIntegrationEvent $event): void
    {
        $this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
            new ForgetCommentAuthorCommand($event->userAccountId),
        ));
    }
}
