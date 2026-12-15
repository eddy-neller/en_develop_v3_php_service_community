<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\DeleteMember;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Le compte a été supprimé chez `service_identity`.
 */
final readonly class DeleteMemberCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
