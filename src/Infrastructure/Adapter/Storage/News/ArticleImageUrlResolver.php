<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Storage\News;

use App\Application\News\Port\ArticleImageUrlResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * URL publique de l'image d'un article d'actualité : la base des images du service (un chemin relayé par nginx
 * en dev, le CDN en production), suivie de la clé de l'objet dans le bucket.
 */
final readonly class ArticleImageUrlResolver implements ArticleImageUrlResolverInterface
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

        return rtrim($this->publicUrl, '/') . '/' . S3ArticleImageStorage::KEY_PREFIX . ltrim($imageName, '/');
    }
}
