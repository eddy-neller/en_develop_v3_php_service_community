<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Portfolio\Storage;

use App\Application\Portfolio\Port\SiteImageValidatorInterface;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Portfolio\Exception\InvalidSiteImageException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Contrôle la capture d'écran avant tout dépôt : PNG ou JPEG, au plus 2 Mio et 1280x960 pixels,
 * comme dans l'API en_develop_v2.
 *
 * Le type déclaré par le client ne suffit pas : le contenu est relu par `getimagesize()`, et les
 * deux doivent concorder. Un fichier renommé en `.png` est refusé.
 */
final readonly class NativeSiteImageValidator implements SiteImageValidatorInterface
{
    /** @var array<string, string> */
    private const array MIME_TYPE_ALIASES = [
        'image/jpeg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/png' => 'image/png',
    ];

    public function __construct(
        #[Autowire(param: 'app.site_image.max_size')]
        private int $maxSize,
        #[Autowire(param: 'app.site_image.max_width')]
        private int $maxWidth,
        #[Autowire(param: 'app.site_image.max_height')]
        private int $maxHeight,
    ) {
    }

    public function validate(FileInterface $file): void
    {
        if (!$file->isValid() || $file->getSize() <= 0) {
            throw InvalidSiteImageException::missing();
        }

        $declaredMimeType = $file->getMimeType();
        $declaredImageMime = self::MIME_TYPE_ALIASES[$declaredMimeType] ?? null;
        if (null === $declaredImageMime) {
            throw InvalidSiteImageException::invalidMimeType($declaredMimeType);
        }

        if ($file->getSize() > $this->maxSize) {
            throw InvalidSiteImageException::tooLarge($this->maxSize);
        }

        $dimensions = getimagesize($file->getPathname());
        if (false === $dimensions) {
            throw InvalidSiteImageException::unreadable();
        }

        if ((self::MIME_TYPE_ALIASES[$dimensions['mime']] ?? null) !== $declaredImageMime) {
            throw InvalidSiteImageException::invalidMimeType($declaredMimeType);
        }

        if ($dimensions[0] > $this->maxWidth || $dimensions[1] > $this->maxHeight) {
            throw InvalidSiteImageException::tooWide($this->maxWidth, $this->maxHeight);
        }
    }
}
