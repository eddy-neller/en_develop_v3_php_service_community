<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\DeleteMemberContacts;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteMemberContactsCommand implements CommandInterface
{
    /**
     * @param string $userAccountId compte supprimé chez `service_identity`
     */
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
