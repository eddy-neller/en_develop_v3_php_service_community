<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\RecordPartnerClick;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RecordPartnerClickCommand implements CommandInterface
{
    public function __construct(
        public string $partnerId,
    ) {
    }
}
