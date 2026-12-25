<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\UpdateSong;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class UpdateSongCommand implements CommandInterface
{
    /**
     * @param string|null $title      `null` : titre inchangé
     * @param string|null $categoryId `null` : catégorie inchangée
     */
    public function __construct(
        public string $songId,
        public ?string $title = null,
        public ?string $categoryId = null,
    ) {
    }
}
