<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\OpenTopic;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class OpenTopicCommand implements CommandInterface
{
    /**
     * @param string $authorId compte du membre qui ouvre le sujet (le `sub` du JWT)
     * @param string $content  le message initial
     */
    public function __construct(
        public string $categoryId,
        public string $authorId,
        public string $title,
        public string $content,
    ) {
    }
}
