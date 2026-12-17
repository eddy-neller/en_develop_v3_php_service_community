<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Query\DisplayPartner;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayPartnerQuery implements CacheableQueryInterface
{
    public const string CACHE_TAG = 'partners';

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param string|null $viewerId           compte du lecteur : il voit aussi le partenaire en attente qu'il a proposé
     * @param bool        $includeUnpublished vrai pour un administrateur : il les voit tous
     */
    public function __construct(
        public string $partnerId,
        public ?string $viewerId = null,
        public bool $includeUnpublished = false,
    ) {
    }

    /**
     * Le lecteur fait partie de la clé : sans lui, un partenaire en attente lu par un administrateur
     * ou par son propriétaire serait servi depuis le cache au visiteur suivant. Les administrateurs
     * voient tous la même chose, ils partagent donc leur entrée.
     */
    public function cacheKey(): string
    {
        $reader = match (true) {
            $this->includeUnpublished => 'all',
            null !== $this->viewerId => 'viewer-' . $this->viewerId,
            default => 'published',
        };

        return 'partner-item-' . $this->partnerId . '-' . $reader;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::CACHE_TAG];
    }
}
