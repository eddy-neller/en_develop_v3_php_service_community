<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Portfolio;

use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use LogicException;
use Ramsey\Uuid\Uuid;

final class SiteMapper
{
    public function toDomain(SiteEntity $entity): Site
    {
        return Site::reconstitute(
            id: SiteId::fromString($entity->getId()->toString()),
            title: SiteTitle::fromString($entity->getTitle()),
            slug: Slug::fromString($entity->getSlug()),
            url: SiteUrl::fromString($entity->getUrl()),
            date: SiteDate::fromDateTime($entity->getDate() ?? throw new LogicException('A persisted site always has a date.')),
            role: SiteRole::fromTranslations($entity->getRole()),
            technology: SiteTechnology::fromString($entity->getTechnology()),
            description: SiteDescription::fromTranslations($entity->getDescription()),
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
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »). La date l'est aussi tant que le jour
     * ne change pas, pour la même raison : un nouvel objet `DateTimeImmutable` à chaque mapping.
     *
     * Le compteur de clics n'est **jamais** recopié : il n'est écrit que par
     * `DoctrineSiteRepository::incrementClickCount()`, et la valeur lue avec l'agrégat effacerait
     * les clics comptés entre-temps.
     */
    public function toDoctrine(Site $site, ?SiteEntity $entity = null): SiteEntity
    {
        if (!$entity instanceof SiteEntity) {
            $entity = new SiteEntity();
            $entity->setId(Uuid::fromString($site->getId()->toString()));
            $entity->setClickCount($site->getClickCount());
            $entity->setCreatedAt($site->getCreatedAt());
        }

        if ($entity->getDate()?->format(SiteDate::FORMAT) !== $site->getDate()->toString()) {
            $entity->setDate($site->getDate()->toDateTime());
        }

        $entity->setTitle($site->getTitle()->toString());
        $entity->setSlug($site->getSlug()->toString());
        $entity->setUrl($site->getUrl()->toString());
        $entity->setRole($site->getRole()->toArray());
        $entity->setTechnology($site->getTechnology()->toString());
        $entity->setDescription($site->getDescription()->toArray());
        $entity->setPublished($site->isPublished());
        $entity->setImageName($site->getImageName());
        $entity->setUpdatedAt($site->getUpdatedAt());

        return $entity;
    }
}
