<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\ValueObject\MemberId;
use DateTimeImmutable;

/**
 * Un message tel que son auteur le retrouve dans ses envois. Rien n'y dit si un destinataire l'a lu :
 * c'est son affaire.
 */
final readonly class SentMessageItem
{
    /**
     * @param list<MailboxMember> $recipients
     */
    public function __construct(
        public string $id,
        public string $subject,
        public string $body,
        public array $recipients,
        public DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<string, MailboxMember> $members l'annuaire de la page, indexé par compte
     */
    public static function fromMessage(Message $message, array $members): self
    {
        return new self(
            id: $message->getId()->toString(),
            subject: $message->getSubject()->toString(),
            body: $message->getBody()->toString(),
            recipients: array_map(
                static fn (MemberId $id): MailboxMember => MailboxMember::in($id, $members),
                $message->getRecipientIds(),
            ),
            createdAt: $message->getCreatedAt(),
        );
    }
}
