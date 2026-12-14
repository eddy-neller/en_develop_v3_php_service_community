<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\RecordSiteClick;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RecordSiteClickCommand implements CommandInterface
{
    public function __construct(
        public string $siteId,
    ) {
    }
}
