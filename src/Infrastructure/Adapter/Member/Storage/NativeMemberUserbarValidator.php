<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Member\Storage;

use App\Application\Member\Port\MemberUserbarValidatorInterface;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Member\Exception\InvalidMemberUserbarException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Bornes de l'ancienne API : PNG, GIF ou JPEG, 200 Ko au plus, **exactement** 350x19 pixels. Le
 * type déclaré doit être celui que lit `getimagesize()` : un PHP renommé en `.png` est refusé.
 */
final readonly class NativeMemberUserbarValidator implements MemberUserbarValidatorInterface
{
    private const array MIME_TYPE_ALIASES = [
        'image/jpeg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/png' => 'image/png',
        'image/gif' => 'image/gif',
    ];

    public function __construct(
        #[Autowire(param: 'app.member_userbar.max_size')]
        private int $maxSize,
        #[Autowire(param: 'app.member_userbar.width')]
        private int $width,
        #[Autowire(param: 'app.member_userbar.height')]
        private int $height,
    ) {
    }

    public function validate(FileInterface $file): void
    {
        if (!$file->isValid() || $file->getSize() <= 0) {
            throw InvalidMemberUserbarException::missing();
        }

        $declaredMimeType = $file->getMimeType();
        $declaredImageMime = self::MIME_TYPE_ALIASES[$declaredMimeType] ?? null;
        if (null === $declaredImageMime) {
            throw InvalidMemberUserbarException::invalidMimeType($declaredMimeType);
        }

        if ($file->getSize() > $this->maxSize) {
            throw InvalidMemberUserbarException::tooLarge($this->maxSize);
        }

        $dimensions = getimagesize($file->getPathname());
        if (false === $dimensions) {
            throw InvalidMemberUserbarException::unreadable();
        }

        if ((self::MIME_TYPE_ALIASES[$dimensions['mime']] ?? null) !== $declaredImageMime) {
            throw InvalidMemberUserbarException::invalidMimeType($declaredMimeType);
        }

        if ($dimensions[0] !== $this->width || $dimensions[1] !== $this->height) {
            throw InvalidMemberUserbarException::wrongDimensions($this->width, $this->height);
        }
    }
}
