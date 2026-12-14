<?php

declare(strict_types=1);

namespace App\Application\Portfolio\ReadModel;

use App\Domain\Portfolio\Model\Site;
use DateTimeImmutable;

/**
 * Le site avec **toutes** ses traductions : le choix de la langue revient à la Presentation, qui
 * connaît la requête. La query ne dépend ainsi d'aucune langue, et une même entrée de cache sert
 * tous les visiteurs.
 */
final readonly class SiteItem
{
    /**
     * @param array<string, string> $role
     * @param array<string, string> $description
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public string $url,
        public string $date,
        public array $role,
        public string $technology,
        public array $description,
        public int $clickCount,
        public bool $published,
        public ?string $imageUrl,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromSite(Site $site, ?string $imageUrl): self
    {
        return new self(
            id: $site->getId()->toString(),
            title: $site->getTitle()->toString(),
            slug: $site->getSlug()->toString(),
            url: $site->getUrl()->toString(),
            date: $site->getDate()->toString(),
            role: $site->getRole()->toArray(),
            technology: $site->getTechnology()->toString(),
            description: $site->getDescription()->toArray(),
            clickCount: $site->getClickCount(),
            published: $site->isPublished(),
            imageUrl: $imageUrl,
            createdAt: $site->getCreatedAt(),
            updatedAt: $site->getUpdatedAt(),
        );
    }
}
