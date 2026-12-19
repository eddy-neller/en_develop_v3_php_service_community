<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\UpdateArticle;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un champ `null` est un champ absent du PATCH : il reste inchangé. Les traductions se remplacent
 * en bloc : une langue omise du tableau est retirée.
 */
final readonly class UpdateArticleCommand implements CommandInterface
{
    /**
     * @param string|null                $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool                       $isAdministrator l'administrateur retouche et publie tous les articles
     * @param array<string, string>|null $title
     * @param array<string, string>|null $content
     */
    public function __construct(
        public string $articleId,
        public ?string $editorId,
        public bool $isAdministrator,
        public ?array $title = null,
        public ?array $content = null,
        public ?bool $published = null,
    ) {
    }
}
