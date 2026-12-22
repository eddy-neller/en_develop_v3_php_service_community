<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\Double;

use App\Application\Member\Port\MemberForumPostCountReaderInterface;
use App\Domain\Member\ValueObject\UserAccountId;

/**
 * Compteurs en mémoire : ils comptent leurs appels, pour vérifier qu'une page n'en fait qu'un.
 */
final class InMemoryMemberForumPostCountReader implements MemberForumPostCountReaderInterface
{
    /** @var list<list<string>> */
    public array $calls = [];

    /**
     * @param array<string, int> $counts indexé par `userAccountId`
     */
    public function __construct(
        private readonly array $counts = [],
    ) {
    }

    public function countByMembers(array $userAccountIds): array
    {
        $ids = array_map(static fn (UserAccountId $id): string => $id->toString(), $userAccountIds);
        $this->calls[] = $ids;

        return array_intersect_key($this->counts, array_flip($ids));
    }
}
