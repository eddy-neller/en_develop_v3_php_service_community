<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Query\DisplayListPartner;

use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListPartnerQuery implements CacheableQueryInterface
{
    /** Champs triables, repris de l'API en_develop_v2 (`nbClic` compris). */
    public const array SORT_FIELDS = ['title', 'nbClic', 'published', 'createdAt'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param bool|null                   $published          filtre appliqué à ce que le lecteur peut voir
     * @param string|null                 $viewerId           compte du lecteur : il voit aussi ses partenaires en attente
     * @param bool                        $includeUnpublished vrai pour un administrateur : il les voit tous
     * @param string|null                 $search             dans le titre, la description, l'url et, pour un administrateur, le pseudo du propriétaire, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?bool $published = null,
        public ?string $viewerId = null,
        public bool $includeUnpublished = false,
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'partner-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'published' => $this->published,
            'search' => $this->search,
            // Les administrateurs voient tous la même liste : ils partagent leur entrée.
            'viewerId' => $this->includeUnpublished ? null : $this->viewerId,
            'includeUnpublished' => $this->includeUnpublished,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplayPartnerQuery::CACHE_TAG];
    }
}
