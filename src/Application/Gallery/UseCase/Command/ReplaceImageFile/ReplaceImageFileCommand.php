<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\ReplaceImageFile;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class ReplaceImageFileCommand implements CommandInterface
{
    /**
     * @param string|null $editorId        compte de la personne qui agit (le `sub` du JWT)
     * @param bool        $isAdministrator l'administrateur retouche toutes les images
     */
    public function __construct(
        public string $imageId,
        public ?string $editorId,
        public bool $isAdministrator,
        public FileInterface $imageFile,
    ) {
    }
}
