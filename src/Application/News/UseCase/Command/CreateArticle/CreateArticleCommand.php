<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\CreateArticle;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class CreateArticleCommand implements CommandInterface
{
    /**
     * @param string                $authorId compte du modérateur ou de l'administrateur qui écrit
     * @param array<string, string> $title    une traduction par langue, l'anglais obligatoire
     * @param array<string, string> $content  une traduction par langue, l'anglais obligatoire
     */
    public function __construct(
        public string $authorId,
        public array $title,
        public array $content,
    ) {
    }
}
