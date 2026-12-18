<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Gallery\Storage;

use App\Application\Gallery\Port\GalleryImageUrlResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * URL publique d'une image de la galerie : la base des images du service (un chemin relayé par nginx
 * en dev, le CDN en production), suivie de la clé de l'objet dans le bucket.
 */
final readonly class GalleryImageUrlResolver implements GalleryImageUrlResolverInterface
{
    public function __construct(
        #[Autowire(param: 'app.image.public_url')]
        private string $publicUrl,
    ) {
    }

    public function resolve(string $imageName): string
    {
        return rtrim($this->publicUrl, '/') . '/' . S3GalleryImageStorage::KEY_PREFIX . ltrim($imageName, '/');
    }
}
