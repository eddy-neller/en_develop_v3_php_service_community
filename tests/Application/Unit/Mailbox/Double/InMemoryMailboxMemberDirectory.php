<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\Double;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Domain\Mailbox\ValueObject\MemberId;

/**
 * Annuaire en mémoire : il compte ses appels, pour vérifier qu'une page n'en fait qu'un.
 */
final class InMemoryMailboxMemberDirectory implements MailboxMemberDirectoryInterface
{
    /** @var array<string, MailboxMember> */
    public array $members = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<list<string>> */
    public array $calls = [];

    public function know(string $userAccountId, ?string $username): void
    {
        $this->members[$userAccountId] = new MailboxMember($userAccountId, $username);
    }

    public function findByIds(array $memberIds): array
    {
        $ids = array_map(static fn (MemberId $id): string => $id->toString(), $memberIds);
        $this->calls[] = $ids;

        return array_intersect_key($this->members, array_flip($ids));
    }

    public function isDeleted(MemberId $memberId): bool
    {
        return in_array($memberId->toString(), $this->deleted, true);
    }
}
