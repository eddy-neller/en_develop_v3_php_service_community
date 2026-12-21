<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

use App\Domain\Mailbox\ValueObject\MemberId;

/**
 * Un auteur ou un destinataire, tel que le montre le module Member.
 */
final readonly class MailboxMember
{
    /**
     * @param string|null $username `null` tant que le pseudo n'est pas arrivé par le bus
     */
    public function __construct(
        public string $userAccountId,
        public ?string $username,
    ) {
    }

    /**
     * Le membre tel que l'annuaire le connaît, ou, inconnu de lui, son seul compte.
     *
     * @param array<string, self> $members ce que `MailboxMemberDirectoryInterface::findByIds()` a rendu
     */
    public static function in(MemberId $id, array $members): self
    {
        return $members[$id->toString()] ?? new self($id->toString(), null);
    }
}
