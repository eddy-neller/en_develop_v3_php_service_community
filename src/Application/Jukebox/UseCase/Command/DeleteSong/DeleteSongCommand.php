<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\DeleteSong;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteSongCommand implements CommandInterface
{
    /**
     * @param string|null $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isAdministrator l'administrateur retouche tous les morceaux
     */
    public function __construct(
        public string $songId,
        public ?string $editorId,
        public bool $isAdministrator,
    ) {
    }
}
