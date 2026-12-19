<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayArticle;

/**
 * La part du lecteur dans une clé de cache des actualités : ce qu'il voit d'un article en attente.
 */
final class NewsReaderKey
{
    public static function of(?string $viewerId, bool $includeUnpublished): string
    {
        return match (true) {
            $includeUnpublished => 'all',
            null !== $viewerId => 'viewer-' . $viewerId,
            default => 'published',
        };
    }
}
