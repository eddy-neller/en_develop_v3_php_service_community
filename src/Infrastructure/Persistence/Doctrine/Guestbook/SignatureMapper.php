<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Guestbook;

use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use Ramsey\Uuid\Uuid;

final class SignatureMapper
{
    public function toDomain(SignatureEntity $entity): Signature
    {
        return Signature::reconstitute(
            id: SignatureId::fromString($entity->getId()->toString()),
            author: SignatureAuthor::fromString($entity->getAuthor()),
            message: SignatureMessage::fromString($entity->getMessage()),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant et `createdAt` ne sont écrits que sur la branche de création : réaffectés à
     * chaque `save()`, ils rendraient l'entité sale sans que rien n'ait changé
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     */
    public function toDoctrine(Signature $signature, ?SignatureEntity $entity = null): SignatureEntity
    {
        if (!$entity instanceof SignatureEntity) {
            $entity = new SignatureEntity();
            $entity->setId(Uuid::fromString($signature->getId()->toString()));
            $entity->setCreatedAt($signature->getCreatedAt());
        }

        $entity->setAuthor($signature->getAuthor()->toString());
        $entity->setMessage($signature->getMessage()->toString());
        $entity->setUpdatedAt($signature->getUpdatedAt());

        return $entity;
    }
}
