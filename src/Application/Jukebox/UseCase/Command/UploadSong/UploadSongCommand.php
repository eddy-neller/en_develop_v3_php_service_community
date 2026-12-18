<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\UploadSong;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class UploadSongCommand implements CommandInterface
{
    /**
     * @param string|null $ownerId  compte du modérateur qui dépose (le `sub` du JWT)
     * @param string|null $title    `null` : le titre des tags du fichier, sinon son nom
     * @param string|null $fileName nom du fichier côté client, dernier recours pour le titre
     */
    public function __construct(
        public ?string $ownerId,
        public string $categoryId,
        public FileInterface $songFile,
        public ?string $title = null,
        public ?string $fileName = null,
    ) {
    }
}
