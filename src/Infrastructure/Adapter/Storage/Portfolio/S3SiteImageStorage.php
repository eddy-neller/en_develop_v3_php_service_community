<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Storage\Portfolio;

use App\Application\Portfolio\Port\SiteImageStorageInterface;
use App\Application\Shared\Port\FileInterface;
use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\S3\S3Client;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Dépose les captures d'écran des sites dans le bucket S3 du service, sous le préfixe `site/`.
 *
 * Un seul bucket pour tout service_community, un préfixe par module : les images de Partner,
 * News ou Gallery s'y rangeront à côté, sous la même URL publique `/uploads/images/community`.
 *
 * Le nom est aléatoire et l'extension est dérivée du MIME contrôlé par le validateur : aucun nom
 * fourni par le client n'atteint le bucket. Un nom n'appartient qu'à une image, jamais réécrite :
 * elle peut donc être mise en cache sans limite par un CDN ou un navigateur.
 */
final readonly class S3SiteImageStorage implements SiteImageStorageInterface
{
    public const string KEY_PREFIX = 'site/';

    private const string FILE_NAME_PATTERN = '/^[a-z0-9]{32}\.(?:jpg|png)$/D';

    private const string CACHE_CONTROL = 'public, max-age=31536000, immutable';

    private const array CONTENT_TYPES = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function __construct(
        private S3Client $s3Client,
        private string $bucket,
        private LoggerInterface $logger,
    ) {
    }

    public function store(FileInterface $file): string
    {
        $imageName = $this->generateImageName($file);
        $this->upload($imageName, $file->getPathname());

        return $imageName;
    }

    /**
     * Dépose un fichier local sous un nom déjà choisi. Public pour les fixtures de dev, qui
     * reprennent les noms de l'API en_develop_v2 pour ne pas accumuler d'objets à chaque rechargement.
     */
    public function upload(string $imageName, string $pathname): void
    {
        $contentType = $this->contentTypeFor($imageName);

        $body = is_readable($pathname) ? fopen($pathname, 'r') : false;
        if (false === $body) {
            throw new RuntimeException('Unable to read site image before storing it.');
        }

        try {
            $this->s3Client->putObject([
                'Bucket' => $this->bucket,
                'Key' => self::KEY_PREFIX . $imageName,
                'Body' => $body,
                'ContentType' => $contentType,
                'CacheControl' => self::CACHE_CONTROL,
            ])->resolve();
        } catch (AwsException $exception) {
            throw new RuntimeException('Unable to store site image.', previous: $exception);
        } finally {
            fclose($body);
        }
    }

    /**
     * Appelée après le commit : un échec ne doit pas faire échouer la commande déjà validée. Il
     * laisse un objet orphelin dans le bucket, journalisé, que rien ne référence plus.
     */
    public function remove(string $imageName): void
    {
        if (1 !== preg_match(self::FILE_NAME_PATTERN, $imageName)) {
            $this->logger->warning('Unable to delete site image with an invalid file name.', [
                'image' => $imageName,
            ]);

            return;
        }

        try {
            $this->s3Client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => self::KEY_PREFIX . $imageName,
            ])->resolve();
        } catch (AwsException $exception) {
            $this->logger->warning('Unable to delete site image object.', [
                'image' => $imageName,
                'exception' => $exception,
            ]);
        }
    }

    private function generateImageName(FileInterface $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/jpeg', 'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            default => throw new RuntimeException(sprintf('Unsupported site image MIME type "%s".', $file->getMimeType())),
        };

        return bin2hex(random_bytes(16)) . '.' . $extension;
    }

    private function contentTypeFor(string $imageName): string
    {
        if (1 !== preg_match(self::FILE_NAME_PATTERN, $imageName)) {
            throw new RuntimeException('Invalid site image file name.');
        }

        return self::CONTENT_TYPES[pathinfo($imageName, PATHINFO_EXTENSION)];
    }
}
