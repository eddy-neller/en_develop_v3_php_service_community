<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Query\DisplaySite;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplaySiteQuery implements CacheableQueryInterface
{
    public const string CACHE_TAG = 'portfolio-sites';

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param bool $includeUnpublished vrai pour un administrateur : un site non publié n'existe pas pour les autres
     */
    public function __construct(
        public string $siteId,
        public bool $includeUnpublished = false,
    ) {
    }

    /**
     * La visibilité fait partie de la clé : sans elle, la fiche d'un site non publié lue par un
     * administrateur serait servie depuis le cache au visiteur suivant.
     */
    public function cacheKey(): string
    {
        return 'portfolio-site-item-' . $this->siteId . ($this->includeUnpublished ? '-all' : '-published');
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
