<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\EditComment;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class EditCommentCommand implements CommandInterface
{
    /**
     * @param string|null $editorId    compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isModerator un modérateur corrige tous les commentaires
     */
    public function __construct(
        public string $commentId,
        public ?string $editorId,
        public bool $isModerator,
        public string $content,
    ) {
    }
}
