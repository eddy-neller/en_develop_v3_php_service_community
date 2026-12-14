<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Portfolio\Storage;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * URL publique d'une capture d'écran : la base des images du service (un chemin relayé par nginx
 * en dev, le CDN en production), suivie de la clé de l'objet dans le bucket.
 */
final readonly class SiteImageUrlResolver implements SiteImageUrlResolverInterface
{
    public function __construct(
        #[Autowire(param: 'app.image.public_url')]
        private string $publicUrl,
    ) {
    }

    public function resolve(?string $imageName): ?string
    {
        if (null === $imageName || '' === $imageName) {
            return null;
        }

        return rtrim($this->publicUrl, '/') . '/' . S3SiteImageStorage::KEY_PREFIX . ltrim($imageName, '/');
    }
}
