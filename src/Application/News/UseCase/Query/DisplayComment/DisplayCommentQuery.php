<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayComment;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Un commentaire seul, pour le formulaire qui le corrige : son auteur et les modérateurs seulement.
 *
 * Pas de cache : la réponse dépend de qui la demande, et ce lecteur va l'écrire aussitôt.
 */
final readonly class DisplayCommentQuery implements QueryInterface
{
    /**
     * @param string|null $viewerId    compte du lecteur (le `sub` du JWT)
     * @param bool        $isModerator un modérateur ouvre tous les commentaires
     */
    public function __construct(
        public string $commentId,
        public ?string $viewerId,
        public bool $isModerator,
    ) {
    }
}
