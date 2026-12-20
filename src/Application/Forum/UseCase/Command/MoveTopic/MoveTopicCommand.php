<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\MoveTopic;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class MoveTopicCommand implements CommandInterface
{
    public function __construct(
        public string $topicId,
        public string $categoryId,
    ) {
    }
}
