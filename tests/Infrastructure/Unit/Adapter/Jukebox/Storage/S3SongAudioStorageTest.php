<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Jukebox\Storage;

use App\Application\Shared\Port\FileInterface;
use App\Infrastructure\Adapter\Jukebox\Storage\S3SongAudioStorage;
use AsyncAws\S3\S3Client;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Éprouvé sur le **vrai** `S3Client` : seul le transport HTTP est simulé, ce qui vérifie la
 * requête réellement émise (verbe, chemin, en-têtes, corps) et pas un appel de méthode.
 */
final class S3SongAudioStorageTest extends TestCase
{
    private const string BUCKET = 'community-audio';

    /** @var list<array{method: string, url: string, headers: list<string>, body: string}> */
    private array $requests = [];

    private string $source;

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'jukebox-song-source-');
        if (false === $path) {
            self::fail('Unable to create temporary jukebox song source.');
        }

        file_put_contents($path, 'song-content');
        $this->source = $path;
    }

    protected function tearDown(): void
    {
        if (is_file($this->source)) {
            unlink($this->source);
        }
    }

    /**
     * Toujours `.mp3` et `audio/mpeg`, quel que soit le MIME déclaré : le lecteur a déjà vérifié le
     * contenu, et un navigateur envoie parfois un MP3 en `application/octet-stream`.
     */
    public function testStorePutsTheFileUnderTheJukeboxPrefixWithARandomMp3NameAndAnImmutableCache(): void
    {
        $fileName = $this->storage([new MockResponse('')])->store($this->file('application/octet-stream'));

        self::assertMatchesRegularExpression('/^[a-z0-9]{32}\.mp3$/', $fileName);
        self::assertCount(1, $this->requests);
        self::assertSame('PUT', $this->requests[0]['method']);
        self::assertSame('http://s3:9090/' . self::BUCKET . '/jukebox/' . $fileName, $this->requests[0]['url']);
        self::assertSame('song-content', $this->requests[0]['body']);
        self::assertContains('content-type: audio/mpeg', $this->requests[0]['headers']);
        self::assertContains('cache-control: public, max-age=31536000, immutable', $this->requests[0]['headers']);
    }

    /**
     * Le handler retire le morceau et garde le précédent : l'échec doit lever, pas passer pour un
     * dépôt réussi qui laisserait le morceau pointer vers un objet inexistant.
     */
    public function testStoreFailsWhenS3RejectsTheObject(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to store jukebox song.');

        $this->storage([$this->error(403, 'AccessDenied')])->store($this->file('audio/mpeg'));
    }

    public function testStoreFailsOnAFileThatCannotBeReadWithoutCallingS3(): void
    {
        unlink($this->source);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to read jukebox song before storing it.');

        $this->storage([])->store($this->file('audio/mpeg'));
    }

    public function testUploadKeepsTheGivenName(): void
    {
        $fileName = str_repeat('a', 32) . '.mp3';

        $this->storage([new MockResponse('')])->upload($fileName, $this->source);

        self::assertSame('http://s3:9090/' . self::BUCKET . '/jukebox/' . $fileName, $this->requests[0]['url']);
    }

    public function testUploadRefusesANameItDidNotGenerateWithoutCallingS3(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid jukebox song file name.');

        $this->storage([])->upload('../song.mp3', $this->source);
    }

    public function testRemoveDeletesTheObject(): void
    {
        $fileName = str_repeat('b', 32) . '.mp3';

        $this->storage([new MockResponse('', ['http_code' => 204])])->remove($fileName);

        self::assertSame('DELETE', $this->requests[0]['method']);
        self::assertSame('http://s3:9090/' . self::BUCKET . '/jukebox/' . $fileName, $this->requests[0]['url']);
    }

    public function testRemoveIgnoresAnInvalidFileNameWithoutCallingS3(): void
    {
        $this->storage([])->remove('../song.mp3');

        self::assertSame([], $this->requests);
    }

    /**
     * Appelée après le commit : une panne de S3 laisse un objet orphelin, journalisé, mais ne doit
     * pas faire échouer une commande déjà validée.
     */
    public function testRemoveOnlyLogsWhenS3Fails(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $warnings = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->warnings[] = (string) $message;
            }
        };

        $this->storage([$this->error(500, 'InternalError')], $logger)
            ->remove(str_repeat('c', 32) . '.mp3');

        self::assertSame(['Unable to delete jukebox song object.'], $logger->warnings);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function storage(array $responses, ?AbstractLogger $logger = null): S3SongAudioStorage
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $body = $options['body'] ?? '';
            if (is_callable($body)) {
                $chunks = '';
                while ('' !== $chunk = $body(16384)) {
                    $chunks .= $chunk;
                }

                $body = $chunks;
            } elseif (is_resource($body)) {
                $body = (string) stream_get_contents($body);
            }

            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'headers' => array_map(strtolower(...), $options['headers'] ?? []),
                'body' => (string) $body,
            ];

            return array_shift($responses) ?? self::fail('Unexpected S3 request: ' . $method . ' ' . $url);
        });

        $s3 = new S3Client([
            'region' => 'eu-west-3',
            'endpoint' => 'http://s3:9090',
            'pathStyleEndpoint' => 'true',
            'accessKeyId' => 'k',
            'accessKeySecret' => 's',
        ], null, $client, new NullLogger());

        return new S3SongAudioStorage($s3, self::BUCKET, $logger ?? new NullLogger());
    }

    private function file(string $mimeType): FileInterface
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('getPathname')->willReturn($this->source);
        $file->method('getMimeType')->willReturn($mimeType);

        return $file;
    }

    private function error(int $status, string $code): MockResponse
    {
        return new MockResponse(
            sprintf('<?xml version="1.0" encoding="UTF-8"?><Error><Code>%s</Code><Message>%s</Message></Error>', $code, $code),
            ['http_code' => $status, 'response_headers' => ['content-type: application/xml']],
        );
    }
}
