<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\UpdateSite;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un champ `null` est un champ absent du PATCH : il reste inchangé. Les traductions se remplacent
 * en bloc : une langue omise du tableau est retirée.
 */
final readonly class UpdateSiteCommand implements CommandInterface
{
    /**
     * @param array<string, string>|null $role
     * @param array<string, string>|null $description
     */
    public function __construct(
        public string $siteId,
        public ?string $title = null,
        public ?string $url = null,
        public ?string $date = null,
        public ?array $role = null,
        public ?string $technology = null,
        public ?array $description = null,
        public ?bool $published = null,
    ) {
    }
}
