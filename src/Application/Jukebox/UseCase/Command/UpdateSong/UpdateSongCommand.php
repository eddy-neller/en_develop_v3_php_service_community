<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\UpdateSong;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class UpdateSongCommand implements CommandInterface
{
    /**
     * @param string|null $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isAdministrator l'administrateur retouche tous les morceaux
     * @param string|null $title           `null` : titre inchangé
     * @param string|null $categoryId      `null` : catégorie inchangée
     */
    public function __construct(
        public string $songId,
        public ?string $editorId,
        public bool $isAdministrator,
        public ?string $title = null,
        public ?string $categoryId = null,
    ) {
    }
}
