<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\Double;

use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\ReadModel\ForumAuthor;
use App\Domain\Forum\ValueObject\AuthorId;

/**
 * Annuaire en mémoire : il compte ses appels, pour vérifier qu'une page n'en fait qu'un.
 */
final class InMemoryForumAuthorDirectory implements ForumAuthorDirectoryInterface
{
    /** @var array<string, ForumAuthor> */
    public array $authors = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<list<string>> */
    public array $calls = [];

    public function know(string $userAccountId, string $username, int $postCount = 3): void
    {
        $this->authors[$userAccountId] = new ForumAuthor($userAccountId, $username, 'Carpe diem', null, 'userbar.png', $postCount);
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
