<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Double\Storage;

use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Shared\Port\FileInterface;

/**
 * Dépôt de morceaux en mémoire pour l'environnement de test.
 *
 * Les suites d'API ne doivent dépendre d'aucun S3 : la CI n'en a pas, et un conteneur de plus à
 * démarrer pour une suite fonctionnelle serait une dépendance de plus à tenir. Le nom rendu suit la
 * forme de celui de l'adaptateur S3, pour que les URL des morceaux restent réalistes.
 *
 * L'état est **statique** : le client de test redémarre le noyau entre deux requêtes, donc chaque
 * requête reçoit une nouvelle instance, et un test qui vérifie qu'un morceau a été retiré n'aurait
 * rien à observer. `reset()` le remet à zéro au début de chaque test qui s'en sert.
 */
final class InMemorySongAudioStorage implements SongAudioStorageInterface
{
    /** @var array<string, true> */
    private static array $stored = [];

    public function store(FileInterface $file): string
    {
        $fileName = bin2hex(random_bytes(16)) . '.mp3';
        self::$stored[$fileName] = true;

        return $fileName;
    }

    public function remove(string $fileName): void
    {
        unset(self::$stored[$fileName]);
    }

    public static function reset(): void
    {
        self::$stored = [];
    }

    public static function has(string $fileName): bool
    {
        return isset(self::$stored[$fileName]);
    }

    public static function count(): int
    {
        return count(self::$stored);
    }
}
