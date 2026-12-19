<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Storage\Jukebox;

use App\Application\Jukebox\Port\SongAudioUrlResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * URL publique d'un morceau : la base des fichiers audio du service (un chemin relayé par nginx en
 * dev, le CDN placé devant le bucket audio en production), suivie de la clé de l'objet.
 */
final readonly class SongAudioUrlResolver implements SongAudioUrlResolverInterface
{
    public function __construct(
        #[Autowire(param: 'app.audio.public_url')]
        private string $publicUrl,
    ) {
    }

    public function resolve(string $fileName): string
    {
        return rtrim($this->publicUrl, '/') . '/' . S3SongAudioStorage::KEY_PREFIX . ltrim($fileName, '/');
    }
}
