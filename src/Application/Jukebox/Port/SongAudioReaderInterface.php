<?php

declare(strict_types=1);

namespace App\Application\Jukebox\Port;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Jukebox\Exception\InvalidJukeboxSongException;

interface SongAudioReaderInterface
{
    /**
     * Contrôle que le fichier est un MP3 lisible et rend ce que son contenu dit de lui : sa durée,
     * et le titre de ses tags quand il en a (« artiste - titre »).
     *
     * @return array{msDuration: int<1, max>, title: string|null}
     *
     * @throws InvalidJukeboxSongException
     */
    public function read(FileInterface $file): array;
}
