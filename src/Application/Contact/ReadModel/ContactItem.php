<?php

declare(strict_types=1);

namespace App\Application\Contact\ReadModel;

use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\MemberId;
use DateTimeImmutable;

/**
 * La demande et ses deux membres, lus dans le module Member au moment de la query
 * (`ContactMemberDirectoryInterface`).
 */
final readonly class ContactItem
{
    /**
     * @param string             $status    `asked`, `accepted` ou `ignored`
     * @param ContactMember|null $requester `null` s'il n'est pas (ou plus) connu ici
     * @param ContactMember|null $recipient `null` s'il n'est pas (ou plus) connu ici
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $requesterId,
        public ?ContactMember $requester,
        public string $recipientId,
        public ?ContactMember $recipient,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * La demande telle que la voit ce lecteur (`Contact::statusSeenBy()`).
     *
     * @param array<string, ContactMember> $members les membres de la page, indexés par compte
     */
    public static function fromContact(Contact $contact, array $members, MemberId $viewer): self
    {
        $requesterId = $contact->getRequesterId()->toString();
        $recipientId = $contact->getRecipientId()->toString();

        return new self(
            id: $contact->getId()->toString(),
            status: $contact->statusSeenBy($viewer)->value,
            requesterId: $requesterId,
            requester: $members[$requesterId] ?? null,
            recipientId: $recipientId,
            recipient: $members[$recipientId] ?? null,
            createdAt: $contact->getCreatedAt(),
            updatedAt: $contact->updatedAtSeenBy($viewer),
        );
    }
}
