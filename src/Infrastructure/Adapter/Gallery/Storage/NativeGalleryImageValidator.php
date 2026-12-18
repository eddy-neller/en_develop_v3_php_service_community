<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Gallery\Storage;

use App\Application\Gallery\Port\GalleryImageValidatorInterface;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Gallery\Exception\InvalidGalleryImageException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Contrôle une image de la galerie avant tout dépôt : PNG ou JPEG, au plus 5 Mio et 2560x1920
 * pixels, comme dans l'API en_develop_v2. Ses dimensions sont rendues : la galerie les affiche.
 *
 * Le type déclaré par le client ne suffit pas : le contenu est relu par `getimagesize()`, et les
 * deux doivent concorder. Un fichier renommé en `.png` est refusé.
 */
final readonly class NativeGalleryImageValidator implements GalleryImageValidatorInterface
{
    /** @var array<string, string> */
    private const array MIME_TYPE_ALIASES = [
        'image/jpeg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/png' => 'image/png',
    ];

    public function __construct(
        #[Autowire(param: 'app.gallery_image.max_size')]
        private int $maxSize,
        #[Autowire(param: 'app.gallery_image.max_width')]
        private int $maxWidth,
        #[Autowire(param: 'app.gallery_image.max_height')]
        private int $maxHeight,
    ) {
    }

    public function validate(FileInterface $file): array
    {
        if (!$file->isValid() || $file->getSize() <= 0) {
            throw InvalidGalleryImageException::missing();
        }

        $declaredMimeType = $file->getMimeType();
        $declaredImageMime = self::MIME_TYPE_ALIASES[$declaredMimeType] ?? null;
        if (null === $declaredImageMime) {
            throw InvalidGalleryImageException::invalidMimeType($declaredMimeType);
        }

        if ($file->getSize() > $this->maxSize) {
            throw InvalidGalleryImageException::tooLarge($this->maxSize);
        }

        $dimensions = getimagesize($file->getPathname());
        if (false === $dimensions) {
            throw InvalidGalleryImageException::unreadable();
        }

        if ((self::MIME_TYPE_ALIASES[$dimensions['mime']] ?? null) !== $declaredImageMime) {
            throw InvalidGalleryImageException::invalidMimeType($declaredMimeType);
        }

        if ($dimensions[0] > $this->maxWidth || $dimensions[1] > $this->maxHeight) {
            throw InvalidGalleryImageException::tooWide($this->maxWidth, $this->maxHeight);
        }

        [$width, $height] = $dimensions;

        // `getimagesize()` rend 0 pour une image qu'il reconnaît sans pouvoir en lire la taille.
        if ($width < 1 || $height < 1) {
            throw InvalidGalleryImageException::unreadable();
        }

        return ['width' => $width, 'height' => $height];
    }
}
