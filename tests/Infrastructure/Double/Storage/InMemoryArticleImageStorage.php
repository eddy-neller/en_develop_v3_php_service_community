<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Double\Storage;

use App\Application\News\Port\ArticleImageStorageInterface;
use App\Application\Shared\Port\FileInterface;

/**
 * Dépôt d'images en mémoire pour l'environnement de test.
 *
 * Les suites d'API ne doivent dépendre d'aucun S3 : la CI n'en a pas, et un conteneur de plus à
 * démarrer pour une suite fonctionnelle serait une dépendance de plus à tenir. Le nom rendu suit la
 * forme de celui de l'adaptateur S3, pour que les URL d'image restent réalistes.
 *
 * L'état est **statique** : le client de test redémarre le noyau entre deux requêtes, donc chaque
 * requête reçoit une nouvelle instance, et un test qui vérifie qu'une image a été retirée n'aurait
 * rien à observer. `reset()` le remet à zéro au début de chaque test qui s'en sert.
 */
final class InMemoryArticleImageStorage implements ArticleImageStorageInterface
{
    /** @var array<string, true> */
    private static array $stored = [];

    public function store(FileInterface $file): string
    {
        $imageName = bin2hex(random_bytes(16)) . ('image/png' === $file->getMimeType() ? '.png' : '.jpg');
        self::$stored[$imageName] = true;

        return $imageName;
    }

    public function remove(string $imageName): void
    {
        unset(self::$stored[$imageName]);
    }

    public static function reset(): void
    {
        self::$stored = [];
    }

    public static function has(string $imageName): bool
    {
        return isset(self::$stored[$imageName]);
    }

    /**
     * Pour vérifier qu'un dépôt refusé après coup n'a rien laissé derrière lui.
     *
     * @return list<string>
     */
    public static function stored(): array
    {
        return array_keys(self::$stored);
    }
}
