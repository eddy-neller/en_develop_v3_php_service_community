<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use DateTimeImmutable;

/**
 * Une copie reçue et ce qu'elle lit : le message de son auteur.
 */
final readonly class ReceivedMessageItem
{
    /**
     * @param MailboxMember|null $sender `null` quand son compte a été supprimé
     */
    public function __construct(
        public string $id,
        public string $state,
        public string $subject,
        public string $body,
        public ?MailboxMember $sender,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, MailboxMember> $members l'annuaire de la page, indexé par compte
     */
    public static function fromCopy(ReceivedMessage $copy, Message $message, array $members): self
    {
        $senderId = $message->getSenderId();

        return new self(
            id: $copy->getId()->toString(),
            state: $copy->getState()->value,
            subject: $message->getSubject()->toString(),
            body: $message->getBody()->toString(),
            sender: $senderId instanceof MemberId ? MailboxMember::in($senderId, $members) : null,
            createdAt: $copy->getCreatedAt(),
            updatedAt: $copy->getUpdatedAt(),
        );
    }
}
