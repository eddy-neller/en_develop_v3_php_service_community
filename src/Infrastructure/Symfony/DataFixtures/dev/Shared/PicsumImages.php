<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Shared;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Photos de démonstration tirées de picsum.photos, pour les fixtures des contenus qui n'ont pas de
 * visuel versionné (partenaires, articles). Reprend l'idée des commandes `Generate*ImagesCommand`
 * de l'API en_develop_v2, sans la commande : c'est `make fixtures` qui les dépose.
 *
 * Une graine rend toujours la même photo, et le nom de l'image en est dérivé : un rechargement
 * réécrit les mêmes objets du bucket au lieu d'en accumuler. Les téléchargements partent en
 * parallèle.
 *
 * Picsum injoignable n'empêche pas de charger les fixtures : les contenus concernés restent sans
 * image, et un avertissement le dit.
 */
final readonly class PicsumImages
{
    private const string URL = 'https://picsum.photos/seed/%s/%d/%d.jpg';

    private const float TIMEOUT = 10.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, array{int, int}> $sizes  graine => [largeur, hauteur]
     * @param callable(string, string): void $upload reçoit le nom de l'image et le chemin d'un fichier local
     *
     * @return array<string, string> graine => nom de l'image déposée, pour les seules photos reçues
     */
    public function upload(array $sizes, callable $upload): array
    {
        $responses = [];
        foreach ($sizes as $seed => [$width, $height]) {
            $responses[$seed] = $this->httpClient->request('GET', sprintf(self::URL, rawurlencode($seed), $width, $height), [
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
            ]);
        }

        $imageNames = [];
        foreach ($responses as $seed => $response) {
            $content = $this->content($response);
            if (null === $content) {
                continue;
            }

            $imageName = md5($seed) . '.jpg';
            $this->uploadContent($imageName, $content, $upload);
            $imageNames[$seed] = $imageName;
        }

        if (count($imageNames) < count($sizes)) {
            $this->logger->warning(sprintf(
                'picsum.photos did not serve %d of %d demo images: their content stays without image.',
                count($sizes) - count($imageNames),
                count($sizes),
            ));
        }

        return $imageNames;
    }

    private function content(ResponseInterface $response): ?string
    {
        try {
            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $contentType = $response->getHeaders()['content-type'][0] ?? '';

            return str_starts_with($contentType, 'image/jpeg') ? $response->getContent() : null;
        } catch (ExceptionInterface) {
            return null;
        }
    }

    /**
     * @param callable(string, string): void $upload
     */
    private function uploadContent(string $imageName, string $content, callable $upload): void
    {
        $path = tempnam(sys_get_temp_dir(), 'picsum-');
        if (false === $path) {
            throw new RuntimeException('Unable to create a temporary file for a demo image.');
        }

        try {
            file_put_contents($path, $content);
            $upload($imageName, $path);
        } finally {
            unlink($path);
        }
    }
}
