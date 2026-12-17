<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\DeletePartner;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeletePartnerCommand implements CommandInterface
{
    public function __construct(
        public string $partnerId,
    ) {
    }
}
