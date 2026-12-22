<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Query\DisplayListMember;

use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListMemberQuery implements CacheableQueryInterface
{
    /**
     * Toutes les pages de la liste, purgées par tout fait sur un membre : un renommage peut
     * déplacer un membre d'une page à l'autre. Recopié dans `DomainEventCacheTags`, que la règle
     * de dépendance tient à l'écart des use cases : `DomainEventCacheTagsTest` les tient ensemble.
     */
    public const string CACHE_TAG = 'community-members';

    public const array SORT_FIELDS = ['username', 'createdAt'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param string|null                 $excludedUserAccountId le membre qui consulte l'annuaire,
     *                                                           qui ne s'y voit pas ; null pour la
     *                                                           liste de l'administrateur
     */
    public function __construct(
        public ?string $search = null,
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?string $excludedUserAccountId = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'community-member-list-' . hash('sha256', serialize([
            'search' => $this->search,
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'excluded' => $this->excludedUserAccountId,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::CACHE_TAG, DisplayMemberQuery::FORUM_POST_COUNT_CACHE_TAG];
    }
}
