<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\ForgetGalleryImageOwner;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ForgetGalleryImageOwnerCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
