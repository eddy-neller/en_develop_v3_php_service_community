<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\DeleteArticle;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteArticleCommand implements CommandInterface
{
    /**
     * @param string|null $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isAdministrator l'administrateur supprime tous les articles
     */
    public function __construct(
        public string $articleId,
        public ?string $editorId,
        public bool $isAdministrator,
    ) {
    }
}
