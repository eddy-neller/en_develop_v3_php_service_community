<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\Double;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongId;

/**
 * Morceaux en mémoire, pour les cas d'usage. Le filtre de branche et le tri appartiennent à la
 * persistance, testée contre PostgreSQL : ici, `list()` rend les arguments reçus pour qu'on les vérifie.
 */
final class InMemorySongRepository implements SongRepositoryInterface
{
    /** @var list<string> les lignes relues verrouillées */
    public array $readForUpdate = [];

    /** @var array<string, Song> */
    public array $songs = [];

    /** @var array<string, mixed>|null */
    public ?array $lastListArguments = null;

    public string $nextId = '660e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): SongId
    {
        return SongId::fromString($this->nextId);
    }

    public function list(?CategoryId $category, bool $includeSubcategories, ?string $search, array $orderBy, int $page, int $itemsPerPage): array
    {
        $this->lastListArguments = [
            'category' => $category?->toString(),
            'includeSubcategories' => $includeSubcategories,
            'search' => $search,
            'orderBy' => $orderBy,
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
        ];

        return ['items' => array_values($this->songs), 'totalItems' => count($this->songs), 'totalPages' => 1];
    }

    public function findByCategory(CategoryId $category): array
    {
        return array_values(array_filter($this->songs, static fn (Song $song): bool => $song->getCategoryId()->equals($category)));
    }

    public function add(Song $song): void
    {
        $this->songs[$song->getId()->toString()] = $song;
    }

    public function save(Song $song): void
    {
        $this->songs[$song->getId()->toString()] = $song;
    }

    public function delete(Song $song): void
    {
        unset($this->songs[$song->getId()->toString()]);
    }

    public function findById(SongId $id): ?Song
    {
        return $this->songs[$id->toString()] ?? null;
    }

    public function findByIdForUpdate(SongId $id): ?Song
    {
        $this->readForUpdate[] = $id->toString();

        return $this->findById($id);
    }

    public function incrementListenCount(SongId $id): bool
    {
        return isset($this->songs[$id->toString()]);
    }
}
