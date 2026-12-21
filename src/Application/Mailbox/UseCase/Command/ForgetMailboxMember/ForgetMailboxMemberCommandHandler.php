<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\ForgetMailboxMember;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Mailbox\ValueObject\MemberId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus. Sa boîte est vidée ; les
 * messages qu'il a envoyés restent dans celles de leurs destinataires, sans auteur, comme une lettre
 * dont on a perdu l'expéditeur. Ce que plus personne ne peut lire part : ses messages sans copie, et
 * ceux qu'il était le dernier à garder d'un auteur déjà parti.
 *
 * Tout, ou rien : une seule transaction. Rejouée, elle ne trouve plus rien à ce compte et ne change
 * rien.
 */
final readonly class ForgetMailboxMemberCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
        private MessageRepositoryInterface $messages,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetMailboxMemberCommand $command): void
    {
        $memberId = MemberId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($memberId): void {
            $now = $this->clock->now();
            $readMessages = [];

            foreach ($this->copies->findAllIn($memberId) as $copy) {
                $copy->delete($now);
                $this->copies->delete($copy);
                $this->eventBus->publishAll($copy->releaseEvents());
                $readMessages[$copy->getMessageId()->toString()] = $copy->getMessageId();
            }

            $this->messages->forgetSender($memberId);

            foreach ($readMessages as $messageId) {
                $this->messages->deleteIfOrphan($messageId);
            }
        });
    }
}
