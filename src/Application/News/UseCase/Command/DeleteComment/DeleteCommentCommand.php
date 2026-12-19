<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\DeleteComment;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteCommentCommand implements CommandInterface
{
    /**
     * @param string|null $editorId    compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isModerator un modérateur supprime tous les commentaires
     */
    public function __construct(
        public string $commentId,
        public ?string $editorId,
        public bool $isModerator,
    ) {
    }
}
