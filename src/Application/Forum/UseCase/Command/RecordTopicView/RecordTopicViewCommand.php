<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\RecordTopicView;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RecordTopicViewCommand implements CommandInterface
{
    public function __construct(
        public string $topicId,
    ) {
    }
}
