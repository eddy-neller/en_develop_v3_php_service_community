<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\SendMessage;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Mailbox\Exception\DeletedSenderException;
use App\Domain\Mailbox\Exception\UnknownMailboxMemberException;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;

/**
 * Le message et une copie par destinataire, dans une seule transaction : il part chez tous, ou chez
 * personne. Les boîtes des destinataires sont verrouillées avant d'être comptées, et
 * `ReceivedMessage::deliver()` décide si chacune accepte encore.
 *
 * Chaque destinataire doit être un membre connu ici, l'auteur non : il vit chez `service_identity`, et
 * le membre qui vient de s'inscrire peut écrire avant que son inscription soit arrivée par le bus. Un
 * auteur supprimé, lui, est refusé : son jeton survit quelques minutes à son compte.
 */
final readonly class SendMessageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private ReceivedMessageRepositoryInterface $copies,
        private MailboxMemberDirectoryInterface $members,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(SendMessageCommand $command): SentMessageItem
    {
        $recipientIds = array_map(MemberId::fromString(...), array_values($command->recipientIds));
        $senderId = MemberId::fromString($command->senderId);

        $message = Message::send(
            id: $this->messages->nextIdentity(),
            senderId: $senderId,
            recipientIds: $recipientIds,
            subject: MessageSubject::fromString($command->subject),
            body: MessageBody::fromString($command->body),
            now: $this->clock->now(),
        );

        if ($this->members->isDeleted($senderId)) {
            throw DeletedSenderException::create();
        }

        $members = $this->members->findByIds($recipientIds);

        foreach ($recipientIds as $recipientId) {
            if (!isset($members[$recipientId->toString()])) {
                throw UnknownMailboxMemberException::forAccount($recipientId->toString());
            }
        }

        $this->transactional->transactional(function () use ($message, $recipientIds, $members): void {
            $this->copies->lockMailboxes($recipientIds);
            $this->messages->add($message);
            $this->eventBus->publishAll($message->releaseEvents());

            foreach ($recipientIds as $recipientId) {
                $copy = ReceivedMessage::deliver(
                    id: $this->copies->nextIdentity(),
                    messageId: $message->getId(),
                    recipientId: $recipientId,
                    unread: $this->copies->countIn($recipientId, [ReceivedMessageState::Unread]),
                    stored: $this->copies->countIn($recipientId),
                    recipientName: $members[$recipientId->toString()]->username ?? $recipientId->toString(),
                    now: $message->getCreatedAt(),
                );

                $this->copies->add($copy);
                $this->eventBus->publishAll($copy->releaseEvents());
            }
        });

        return SentMessageItem::fromMessage($message, $members);
    }
}
