<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\ReplaceArticleImage;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

/**
 * Seule entorse au « primitives seulement » : le fichier téléversé, que rien ne sérialise. La
 * commande n'est jamais routée vers un transport asynchrone.
 */
final readonly class ReplaceArticleImageCommand implements CommandInterface
{
    /**
     * @param string|null $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isAdministrator l'administrateur illustre tous les articles
     */
    public function __construct(
        public string $articleId,
        public ?string $editorId,
        public bool $isAdministrator,
        public FileInterface $imageFile,
    ) {
    }
}
