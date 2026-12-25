<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Query\DisplayListSignature;

use App\Application\Guestbook\UseCase\Query\DisplaySignature\DisplaySignatureQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListSignatureQuery implements CacheableQueryInterface
{
    /** Seul champ triable, comme dans l'API en_develop_v2. */
    public const array SORT_FIELDS = ['createdAt'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param string|null                 $search  dans l'auteur et le message, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'guestbook-signature-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'search' => $this->search,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplaySignatureQuery::CACHE_TAG];
    }
}
