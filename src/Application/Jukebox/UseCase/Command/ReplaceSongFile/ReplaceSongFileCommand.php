<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\ReplaceSongFile;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class ReplaceSongFileCommand implements CommandInterface
{
    /**
     * @param string|null $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isAdministrator l'administrateur retouche tous les morceaux
     */
    public function __construct(
        public string $songId,
        public ?string $editorId,
        public bool $isAdministrator,
        public FileInterface $songFile,
    ) {
    }
}
