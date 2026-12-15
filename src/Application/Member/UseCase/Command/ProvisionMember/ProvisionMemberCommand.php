<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\ProvisionMember;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un compte est né chez `service_identity`.
 *
 * @param string      $occurredAt instant du fait chez l'émetteur (ATOM) : il date le pseudo
 * @param string|null $username   absent tant que l'émetteur ne le publie pas
 */
final readonly class ProvisionMemberCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
        public ?string $username,
        public string $occurredAt,
    ) {
    }
}
