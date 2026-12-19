<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\PostComment;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class PostCommentCommand implements CommandInterface
{
    /**
     * @param string $authorId compte du membre qui commente (le `sub` du JWT)
     */
    public function __construct(
        public string $articleId,
        public string $authorId,
        public string $content,
    ) {
    }
}
