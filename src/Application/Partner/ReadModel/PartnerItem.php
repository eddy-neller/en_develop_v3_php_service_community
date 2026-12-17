<?php

declare(strict_types=1);

namespace App\Application\Partner\ReadModel;

use App\Domain\Partner\Model\Partner;
use DateTimeImmutable;

/**
 * Le partenaire avec **toutes** ses traductions : le choix de la langue revient à la Presentation,
 * qui connaît la requête. La query ne dépend ainsi d'aucune langue, et une même entrée de cache les
 * sert toutes. `ownerId` n'est montré qu'à l'administrateur, par la Presentation lui aussi.
 *
 * Même raison pour l'image : le read model porte son **nom** dans le bucket, et la Presentation en
 * construit l'URL publique. Une URL absolue dépend du déploiement ; mise en cache, elle survivrait
 * à un changement d'hôte public.
 */
final readonly class PartnerItem
{
    /**
     * @param string|null           $ownerId     compte du propriétaire, `null` s'il a été supprimé
     * @param array<string, string> $description
     */
    public function __construct(
        public string $id,
        public ?string $ownerId,
        public string $title,
        public string $slug,
        public string $url,
        public array $description,
        public int $clickCount,
        public bool $published,
        public ?string $imageName,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromPartner(Partner $partner): self
    {
        return new self(
            id: $partner->getId()->toString(),
            ownerId: $partner->getOwnerId()?->toString(),
            title: $partner->getTitle()->toString(),
            slug: $partner->getSlug()->toString(),
            url: $partner->getUrl()->toString(),
            description: $partner->getDescription()->toArray(),
            clickCount: $partner->getClickCount(),
            published: $partner->isPublished(),
            imageName: $partner->getImageName(),
            createdAt: $partner->getCreatedAt(),
            updatedAt: $partner->getUpdatedAt(),
        );
    }
}
