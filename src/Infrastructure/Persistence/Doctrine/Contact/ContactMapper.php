<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Contact;

use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use Ramsey\Uuid\Uuid;

final readonly class ContactMapper
{
    public function toDomain(ContactEntity $entity): Contact
    {
        return Contact::reconstitute(
            id: ContactId::fromString($entity->getId()->toString()),
            requesterId: MemberId::fromString($entity->getRequesterId()->toString()),
            recipientId: MemberId::fromString($entity->getRecipientId()->toString()),
            status: ContactStatus::from($entity->getStatus()),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, membres et `createdAt` ne sont écrits qu'à la création : une demande ne change
     * jamais de membres.
     */
    public function toDoctrine(Contact $contact, ?ContactEntity $entity = null): ContactEntity
    {
        if (!$entity instanceof ContactEntity) {
            $entity = new ContactEntity();
            $entity->setId(Uuid::fromString($contact->getId()->toString()));
            $entity->setRequesterId(Uuid::fromString($contact->getRequesterId()->toString()));
            $entity->setRecipientId(Uuid::fromString($contact->getRecipientId()->toString()));
            $entity->setCreatedAt($contact->getCreatedAt());
        }

        $entity->setStatus($contact->getStatus()->value);
        $entity->setUpdatedAt($contact->getUpdatedAt());

        return $entity;
    }
}
