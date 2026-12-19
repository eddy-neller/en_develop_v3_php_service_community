<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\ForgetCommentAuthor;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Le compte qui avait écrit ces commentaires a été supprimé chez `service_identity`.
 */
final readonly class ForgetCommentAuthorCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
