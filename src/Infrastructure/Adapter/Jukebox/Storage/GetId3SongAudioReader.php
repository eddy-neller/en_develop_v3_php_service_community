<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Jukebox\Storage;

use App\Application\Jukebox\Port\SongAudioReaderInterface;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Jukebox\Exception\InvalidJukeboxSongException;
use getID3;
use getid3_lib;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lit un MP3 avec getID3 (`james-heinrich/getid3`), la bibliothèque de l'API en_develop_v2.
 *
 * C'est le **contenu** qui décide, pas le MIME déclaré : selon le navigateur, un MP3 arrive en
 * `audio/mpeg`, `audio/mp3` ou `application/octet-stream`. Un fichier dans lequel getID3 ne trouve
 * aucune trame MPEG est refusé, comme un MP3 dont il ne peut pas tirer la durée.
 *
 * Le titre vient des tags (ID3v2, ID3v1, APE…), que getID3 range par ordre de confiance dans
 * `comments` une fois `CopyTagsToComments()` appelé : `analyze()` seul ne les y met pas.
 */
final readonly class GetId3SongAudioReader implements SongAudioReaderInterface
{
    public function __construct(
        #[Autowire(param: 'app.song_audio.max_size')]
        private int $maxSize,
    ) {
    }

    public function read(FileInterface $file): array
    {
        if (!$file->isValid() || $file->getSize() <= 0) {
            throw InvalidJukeboxSongException::missing();
        }

        if ($file->getSize() > $this->maxSize) {
            throw InvalidJukeboxSongException::tooLarge($this->maxSize);
        }

        $getId3 = new getID3();
        // Une pochette embarquée peut peser plusieurs Mio : inutile de la garder en mémoire.
        $getId3->option_save_attachments = false;

        $info = $getId3->analyze($file->getPathname());

        if ('mp3' !== ($info['fileformat'] ?? null)) {
            throw InvalidJukeboxSongException::notMp3();
        }

        $playtime = $info['playtime_seconds'] ?? null;
        $msDuration = is_numeric($playtime) ? (int) round((float) $playtime * 1000) : 0;

        if (isset($info['error']) || $msDuration < 1) {
            throw InvalidJukeboxSongException::unreadable();
        }

        getid3_lib::CopyTagsToComments($info);

        return ['msDuration' => $msDuration, 'title' => $this->titleFromTags($info)];
    }

    /**
     * « Artiste - Titre », comme les noms de fichiers des morceaux de l'ancienne API ; le titre seul
     * sans artiste ; rien sans titre.
     *
     * @param array<array-key, mixed> $info
     */
    private function titleFromTags(array $info): ?string
    {
        $title = $this->firstComment($info, 'title');

        if (null === $title) {
            return null;
        }

        $artist = $this->firstComment($info, 'artist');

        return null === $artist ? $title : $artist . ' - ' . $title;
    }

    /**
     * @param array<array-key, mixed> $info
     */
    private function firstComment(array $info, string $key): ?string
    {
        $comments = $info['comments'] ?? null;
        $values = is_array($comments) ? ($comments[$key] ?? null) : null;
        $value = is_array($values) ? ($values[0] ?? null) : null;

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
