<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\CreateSite;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class CreateSiteCommand implements CommandInterface
{
    /**
     * @param string                $date        jour au format `Y-m-d`
     * @param array<string, string> $role        une traduction par langue, l'anglais obligatoire
     * @param array<string, string> $description une traduction par langue, l'anglais obligatoire
     */
    public function __construct(
        public string $title,
        public string $url,
        public string $date,
        public array $role,
        public string $technology,
        public array $description,
        public bool $published = false,
    ) {
    }
}
