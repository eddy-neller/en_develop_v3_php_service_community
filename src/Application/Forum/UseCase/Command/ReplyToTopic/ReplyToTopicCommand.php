<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\ReplyToTopic;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ReplyToTopicCommand implements CommandInterface
{
    /**
     * @param string $authorId compte du membre qui répond (le `sub` du JWT)
     */
    public function __construct(
        public string $topicId,
        public string $authorId,
        public string $content,
    ) {
    }
}
