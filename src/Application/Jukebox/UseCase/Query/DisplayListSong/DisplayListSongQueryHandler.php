<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplayListSong;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Jukebox\ReadModel\SongList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Jukebox\ValueObject\CategoryId;

final readonly class DisplayListSongQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
    ) {
    }

    public function handle(DisplayListSongQuery $query): SongList
    {
        // Les plus récentes d'abord, comme dans l'API en_develop_v2.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['createdAt' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $search = trim($query->search ?? '');

        $result = $this->songs->list(
            category: null !== $query->categoryId ? CategoryId::fromString($query->categoryId) : null,
            includeSubcategories: $query->includeSubcategories,
            search: '' !== $search ? $search : null,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new SongList(
            items: array_map(SongItem::fromSong(...), $result['items']),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
