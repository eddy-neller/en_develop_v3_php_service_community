<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\ForgetForumAuthor;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ForgetForumAuthorCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
