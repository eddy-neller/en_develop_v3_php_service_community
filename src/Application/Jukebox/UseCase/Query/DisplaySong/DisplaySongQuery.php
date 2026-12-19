<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplaySong;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplaySongQuery implements CacheableQueryInterface
{
    /**
     * Les morceaux, fiches et listes. Une écoute (`SongListenedEvent`) ne purge que ce tag : elle ne
     * change que le compteur d'un morceau, et laisse les catégories en cache.
     */
    public const string CACHE_TAG = 'jukebox-songs';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $songId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'jukebox-song-item-' . $this->songId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::CACHE_TAG];
    }
}
