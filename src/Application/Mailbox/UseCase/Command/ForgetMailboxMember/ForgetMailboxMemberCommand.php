<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\ForgetMailboxMember;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ForgetMailboxMemberCommand implements CommandInterface
{
    /**
     * @param string $userAccountId compte supprimé chez `service_identity`
     */
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
