<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Partner;

use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use Ramsey\Uuid\Uuid;

final class PartnerMapper
{
    public function toDomain(PartnerEntity $entity): Partner
    {
        $ownerId = $entity->getOwnerId()?->toString();

        return Partner::reconstitute(
            id: PartnerId::fromString($entity->getId()->toString()),
            ownerId: null !== $ownerId ? PartnerOwnerId::fromString($ownerId) : null,
            title: PartnerTitle::fromString($entity->getTitle()),
            slug: Slug::fromString($entity->getSlug()),
            url: PartnerUrl::fromString($entity->getUrl()),
            description: PartnerDescription::fromTranslations($entity->getDescription()),
            published: $entity->isPublished(),
            clickCount: $entity->getClickCount(),
            imageName: $entity->getImageName(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant et `createdAt` ne sont écrits que sur la branche de création : réaffectés à
     * chaque `save()`, ils rendraient l'entité sale sans que rien n'ait changé
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »). Le propriétaire n'est réécrit que
     * s'il change, pour la même raison : un nouvel objet UUID à chaque mapping.
     *
     * Le compteur de clics n'est **jamais** recopié : il n'est écrit que par
     * `DoctrinePartnerRepository::incrementClickCount()`, et la valeur lue avec l'agrégat effacerait
     * les clics comptés entre-temps.
     */
    public function toDoctrine(Partner $partner, ?PartnerEntity $entity = null): PartnerEntity
    {
        if (!$entity instanceof PartnerEntity) {
            $entity = new PartnerEntity();
            $entity->setId(Uuid::fromString($partner->getId()->toString()));
            $entity->setClickCount($partner->getClickCount());
            $entity->setCreatedAt($partner->getCreatedAt());
        }

        $ownerId = $partner->getOwnerId()?->toString();

        if ($entity->getOwnerId()?->toString() !== $ownerId) {
            $entity->setOwnerId(null !== $ownerId ? Uuid::fromString($ownerId) : null);
        }

        $entity->setTitle($partner->getTitle()->toString());
        $entity->setSlug($partner->getSlug()->toString());
        $entity->setUrl($partner->getUrl()->toString());
        $entity->setDescription($partner->getDescription()->toArray());
        $entity->setPublished($partner->isPublished());
        $entity->setImageName($partner->getImageName());
        $entity->setUpdatedAt($partner->getUpdatedAt());

        return $entity;
    }
}
