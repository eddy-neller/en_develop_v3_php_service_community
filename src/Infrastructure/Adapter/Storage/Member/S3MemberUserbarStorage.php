<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Storage\Member;

use App\Application\Member\Port\MemberUserbarStorageInterface;
use App\Application\Shared\Port\FileInterface;
use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\S3\S3Client;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Les userbars, dans le bucket du service sous `userbar/` : même bucket et même relais que les
 * captures du portfolio (`S3SiteImageStorage`), seul le préfixe change. Le GIF est admis, comme
 * dans l'ancienne API : une userbar est souvent animée.
 */
final readonly class S3MemberUserbarStorage implements MemberUserbarStorageInterface
{
    public const string KEY_PREFIX = 'userbar/';

    private const string FILE_NAME_PATTERN = '/^[a-z0-9]{32}\.(?:jpg|png|gif)$/D';

    private const string CACHE_CONTROL = 'public, max-age=31536000, immutable';

    private const array CONTENT_TYPES = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
    ];

    public function __construct(
        private S3Client $s3Client,
        private string $bucket,
        private LoggerInterface $logger,
    ) {
    }

    public function store(FileInterface $file): string
    {
        $userbarName = $this->generateUserbarName($file);
        $this->upload($userbarName, $file->getPathname());

        return $userbarName;
    }

    public function upload(string $userbarName, string $pathname): void
    {
        $contentType = $this->contentTypeFor($userbarName);

        $body = is_readable($pathname) ? fopen($pathname, 'r') : false;
        if (false === $body) {
            throw new RuntimeException('Unable to read userbar before storing it.');
        }

        try {
            $this->s3Client->putObject([
                'Bucket' => $this->bucket,
                'Key' => self::KEY_PREFIX . $userbarName,
                'Body' => $body,
                'ContentType' => $contentType,
                'CacheControl' => self::CACHE_CONTROL,
            ])->resolve();
        } catch (AwsException $exception) {
            throw new RuntimeException('Unable to store userbar.', previous: $exception);
        } finally {
            fclose($body);
        }
    }

    public function remove(string $userbarName): void
    {
        if (1 !== preg_match(self::FILE_NAME_PATTERN, $userbarName)) {
            $this->logger->warning('Unable to delete userbar with an invalid file name.', [
                'userbar' => $userbarName,
            ]);

            return;
        }

        try {
            $this->s3Client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => self::KEY_PREFIX . $userbarName,
            ])->resolve();
        } catch (AwsException $exception) {
            $this->logger->warning('Unable to delete userbar object.', [
                'userbar' => $userbarName,
                'exception' => $exception,
            ]);
        }
    }

    private function generateUserbarName(FileInterface $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/jpeg', 'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            default => throw new RuntimeException(sprintf('Unsupported userbar MIME type "%s".', $file->getMimeType())),
        };

        return bin2hex(random_bytes(16)) . '.' . $extension;
    }

    private function contentTypeFor(string $userbarName): string
    {
        if (1 !== preg_match(self::FILE_NAME_PATTERN, $userbarName)) {
            throw new RuntimeException('Invalid userbar file name.');
        }

        return self::CONTENT_TYPES[pathinfo($userbarName, PATHINFO_EXTENSION)];
    }
}
