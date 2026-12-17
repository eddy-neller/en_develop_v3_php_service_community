<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\CreatePartner;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class CreatePartnerCommand implements CommandInterface
{
    /**
     * @param string|null           $ownerId     compte du membre qui propose, ou celui que l'administrateur désigne
     * @param array<string, string> $description une traduction par langue, l'anglais obligatoire
     */
    public function __construct(
        public ?string $ownerId,
        public string $title,
        public string $url,
        public array $description,
    ) {
    }
}
