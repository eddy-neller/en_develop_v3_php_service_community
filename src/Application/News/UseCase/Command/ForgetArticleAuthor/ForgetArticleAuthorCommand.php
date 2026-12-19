<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\ForgetArticleAuthor;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Le compte qui avait écrit ces articles a été supprimé chez `service_identity`.
 */
final readonly class ForgetArticleAuthorCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
