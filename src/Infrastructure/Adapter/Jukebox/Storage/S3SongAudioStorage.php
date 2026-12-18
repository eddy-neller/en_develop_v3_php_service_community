<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Jukebox\Storage;

use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Shared\Port\FileInterface;
use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\S3\S3Client;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Les morceaux du jukebox, sous `jukebox/` dans le bucket **audio** du service : un bucket à part
 * de celui des images, pour que le CDN applique au son sa propre politique (requêtes `Range`,
 * durée de cache, taille des objets).
 *
 * Le nom est aléatoire, toujours en `.mp3` : le lecteur (`SongAudioReaderInterface`) a déjà refusé
 * tout autre format, et aucun nom fourni par le client n'atteint le bucket. Un nom n'appartient qu'à
 * un fichier, jamais réécrit : il peut donc être mis en cache sans limite.
 */
final readonly class S3SongAudioStorage implements SongAudioStorageInterface
{
    public const string KEY_PREFIX = 'jukebox/';

    private const string FILE_NAME_PATTERN = '/^[a-z0-9]{32}\.mp3$/D';

    private const string CONTENT_TYPE = 'audio/mpeg';

    private const string CACHE_CONTROL = 'public, max-age=31536000, immutable';

    public function __construct(
        private S3Client $s3Client,
        private string $bucket,
        private LoggerInterface $logger,
    ) {
    }

    public function store(FileInterface $file): string
    {
        $fileName = bin2hex(random_bytes(16)) . '.mp3';
        $this->upload($fileName, $file->getPathname());

        return $fileName;
    }

    /**
     * Dépose un fichier local sous un nom déjà choisi. Public pour les fixtures de dev, qui
     * gardent un nom stable par morceau, pour ne pas accumuler d'objets à chaque rechargement.
     */
    public function upload(string $fileName, string $pathname): void
    {
        if (1 !== preg_match(self::FILE_NAME_PATTERN, $fileName)) {
            throw new RuntimeException('Invalid jukebox song file name.');
        }

        $body = is_readable($pathname) ? fopen($pathname, 'r') : false;

        if (false === $body) {
            throw new RuntimeException('Unable to read jukebox song before storing it.');
        }

        try {
            $this->s3Client->putObject([
                'Bucket' => $this->bucket,
                'Key' => self::KEY_PREFIX . $fileName,
                'Body' => $body,
                'ContentType' => self::CONTENT_TYPE,
                'CacheControl' => self::CACHE_CONTROL,
            ])->resolve();
        } catch (AwsException $exception) {
            throw new RuntimeException('Unable to store jukebox song.', previous: $exception);
        } finally {
            fclose($body);
        }
    }

    /**
     * Appelée après le commit : un échec ne doit pas faire échouer la commande déjà validée. Il
     * laisse un objet orphelin dans le bucket, journalisé, que rien ne référence plus.
     */
    public function remove(string $fileName): void
    {
        if (1 !== preg_match(self::FILE_NAME_PATTERN, $fileName)) {
            $this->logger->warning('Unable to delete jukebox song with an invalid file name.', [
                'song' => $fileName,
            ]);

            return;
        }

        try {
            $this->s3Client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => self::KEY_PREFIX . $fileName,
            ])->resolve();
        } catch (AwsException $exception) {
            $this->logger->warning('Unable to delete jukebox song object.', [
                'song' => $fileName,
                'exception' => $exception,
            ]);
        }
    }
}
