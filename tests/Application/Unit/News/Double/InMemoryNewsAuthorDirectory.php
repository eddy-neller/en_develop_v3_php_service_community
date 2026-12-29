<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\Double;

use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\NewsAuthor;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Annuaire en mémoire : il compte ses appels, pour vérifier qu'une page n'en fait qu'un.
 */
final class InMemoryNewsAuthorDirectory implements NewsAuthorDirectoryInterface
{
    /** @var array<string, NewsAuthor> */
    public array $authors = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<list<string>> */
    public array $calls = [];

    public function know(string $userAccountId, string $username): void
    {
        $this->authors[$userAccountId] = new NewsAuthor($userAccountId, $username, 'Carpe diem', null, 'userbar.png');
    }

    public function findByIds(array $authorIds): array
    {
        $ids = array_map(static fn (AuthorId $id): string => $id->toString(), $authorIds);
        $this->calls[] = $ids;

        return array_intersect_key($this->authors, array_flip($ids));
    }

    public function isDeleted(AuthorId $authorId): bool
    {
        return in_array($authorId->toString(), $this->deleted, true);
    }
}
