<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplayCategorySongs;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryId;

final readonly class DisplayCategorySongsQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private SongRepositoryInterface $songs,
    ) {
    }

    /**
     * @return list<SongItem>
     */
    public function handle(DisplayCategorySongsQuery $query): array
    {
        $categoryId = CategoryId::fromString($query->categoryId);

        if (!$this->categories->findById($categoryId) instanceof Category) {
            throw new CategoryNotFoundException();
        }

        return array_map(SongItem::fromSong(...), $this->songs->findByCategory($categoryId));
    }
}
