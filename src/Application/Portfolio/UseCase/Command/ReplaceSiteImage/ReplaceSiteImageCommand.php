<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\ReplaceSiteImage;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

/**
 * Seule entorse au « primitives seulement » : le fichier téléversé, que rien ne sérialise. La
 * commande n'est jamais routée vers un transport asynchrone.
 */
final readonly class ReplaceSiteImageCommand implements CommandInterface
{
    public function __construct(
        public string $siteId,
        public FileInterface $imageFile,
    ) {
    }
}
