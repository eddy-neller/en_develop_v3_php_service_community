<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\ForgetPartnerOwner;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Le compte qui avait proposé ces partenaires a été supprimé chez `service_identity`.
 */
final readonly class ForgetPartnerOwnerCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
