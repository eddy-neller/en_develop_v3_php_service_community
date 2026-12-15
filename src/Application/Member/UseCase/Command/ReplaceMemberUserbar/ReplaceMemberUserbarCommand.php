<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\ReplaceMemberUserbar;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class ReplaceMemberUserbarCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
        public FileInterface $userbarFile,
    ) {
    }
}
