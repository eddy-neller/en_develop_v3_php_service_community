<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\RenameMember;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Le pseudo d'un compte a changé chez `service_identity`.
 *
 * @param string $occurredAt instant du fait chez l'émetteur (ATOM) : le plus récent gagne
 */
final readonly class RenameMemberCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
        public string $username,
        public string $occurredAt,
    ) {
    }
}
