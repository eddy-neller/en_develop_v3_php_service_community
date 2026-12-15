<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\UpdateMemberProfile;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Sémantique de PATCH : `null` laisse le champ tel quel, une chaîne vide l'efface.
 */
final readonly class UpdateMemberProfileCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
        public ?string $city = null,
        public ?string $hobbies = null,
        public ?string $job = null,
        public ?string $quote = null,
        public ?string $signature = null,
        public ?string $website = null,
    ) {
    }
}
