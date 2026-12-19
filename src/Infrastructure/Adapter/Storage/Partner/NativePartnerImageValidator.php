<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Storage\Partner;

use App\Application\Partner\Port\PartnerImageValidatorInterface;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Partner\Exception\InvalidPartnerImageException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Contrôle l'image d'un partenaire avant tout dépôt : PNG ou JPEG, au plus 2 Mio et 1280x960 pixels,
 * comme dans l'API en_develop_v2.
 *
 * Le type déclaré par le client ne suffit pas : le contenu est relu par `getimagesize()`, et les
 * deux doivent concorder. Un fichier renommé en `.png` est refusé.
 */
final readonly class NativePartnerImageValidator implements PartnerImageValidatorInterface
{
    /** @var array<string, string> */
    private const array MIME_TYPE_ALIASES = [
        'image/jpeg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/png' => 'image/png',
    ];

    public function __construct(
        #[Autowire(param: 'app.partner_image.max_size')]
        private int $maxSize,
        #[Autowire(param: 'app.partner_image.max_width')]
        private int $maxWidth,
        #[Autowire(param: 'app.partner_image.max_height')]
        private int $maxHeight,
    ) {
    }

    public function validate(FileInterface $file): void
    {
        if (!$file->isValid() || $file->getSize() <= 0) {
            throw InvalidPartnerImageException::missing();
        }

        $declaredMimeType = $file->getMimeType();
        $declaredImageMime = self::MIME_TYPE_ALIASES[$declaredMimeType] ?? null;
        if (null === $declaredImageMime) {
            throw InvalidPartnerImageException::invalidMimeType($declaredMimeType);
        }

        if ($file->getSize() > $this->maxSize) {
            throw InvalidPartnerImageException::tooLarge($this->maxSize);
        }

        $dimensions = getimagesize($file->getPathname());
        if (false === $dimensions) {
            throw InvalidPartnerImageException::unreadable();
        }

        if ((self::MIME_TYPE_ALIASES[$dimensions['mime']] ?? null) !== $declaredImageMime) {
            throw InvalidPartnerImageException::invalidMimeType($declaredMimeType);
        }

        if ($dimensions[0] > $this->maxWidth || $dimensions[1] > $this->maxHeight) {
            throw InvalidPartnerImageException::tooWide($this->maxWidth, $this->maxHeight);
        }
    }
}
