<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\UpdatePartner;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un champ `null` est un champ absent du PATCH : il reste inchangé. Les traductions se remplacent
 * en bloc : une langue omise du tableau est retirée. Un propriétaire se remplace, il ne s'efface pas :
 * seule la suppression du compte retire le lien (`ForgetPartnerOwnerCommand`).
 */
final readonly class UpdatePartnerCommand implements CommandInterface
{
    /**
     * @param array<string, string>|null $description
     */
    public function __construct(
        public string $partnerId,
        public ?string $title = null,
        public ?string $url = null,
        public ?array $description = null,
        public ?bool $published = null,
        public ?string $ownerId = null,
    ) {
    }
}
