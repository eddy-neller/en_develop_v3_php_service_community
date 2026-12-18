<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayImage;

use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayImageQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $imageId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'gallery-image-item-' . $this->imageId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplayCategoryQuery::CACHE_TAG];
    }
}
