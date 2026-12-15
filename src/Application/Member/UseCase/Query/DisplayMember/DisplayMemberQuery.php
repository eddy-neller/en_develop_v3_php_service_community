<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Query\DisplayMember;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayMemberQuery implements CacheableQueryInterface
{
    private const string CACHE_TAG_PREFIX = 'community-member-';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $userAccountId,
    ) {
    }

    /**
     * Un tag par membre : un fait sur l'un ne purge pas la fiche des autres. Le préfixe est
     * recopié dans `DomainEventCacheTags`, que la règle de dépendance tient à l'écart des use
     * cases : `DomainEventCacheTagsTest` vérifie que les deux s'accordent.
     */
    public static function cacheTagFor(string $userAccountId): string
    {
        return self::CACHE_TAG_PREFIX . $userAccountId;
    }

    public function cacheKey(): string
    {
        return 'community-member-item-' . $this->userAccountId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::cacheTagFor($this->userAccountId)];
    }
}
