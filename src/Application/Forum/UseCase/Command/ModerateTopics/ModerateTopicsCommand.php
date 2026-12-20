<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\ModerateTopics;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ModerateTopicsCommand implements CommandInterface
{
    /**
     * @param string       $action   `open`, `close`, `pin` ou `unpin` (`TopicModeration`)
     * @param list<string> $topicIds
     */
    public function __construct(
        public string $action,
        public array $topicIds,
    ) {
    }
}
