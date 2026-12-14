<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\DeleteSite;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteSiteCommand implements CommandInterface
{
    public function __construct(
        public string $siteId,
    ) {
    }
}
