<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Portfolio;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

/**
 * Cinq sites, un par année : les trois premiers publiés, les deux derniers non. L'ancre est le
 * site publié le plus récent, qui ouvre la liste par défaut (tri par date décroissante).
 */
final readonly class SiteTestDataSeeder
{
    public const string ANCHOR_ID = '7b3e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string ANCHOR_TITLE = 'Site 3';

    public const string ANCHOR_DATE = '2025-01-03 10:00:00';

    public const string UNPUBLISHED_ID = '8c4f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string ANCHOR_IMAGE = '0123456789abcdef0123456789abcdef.png';

    public const int PUBLISHED_COUNT = 3;

    public const int COUNT = 5;

    public const int ANCHOR_CLICKS = 30;

    public function __construct(
        private SiteRepositoryInterface $sites,
        private TransactionalInterface $transactional,
    ) {
    }

    public function seed(): void
    {
        $this->transactional->transactional(function (): void {
            for ($index = 1; $index <= self::COUNT; ++$index) {
                $createdAt = new DateTimeImmutable(sprintf('2025-01-%02d 10:00:00', $index));

                $this->sites->add(Site::reconstitute(
                    id: match ($index) {
                        3 => SiteId::fromString(self::ANCHOR_ID),
                        4 => SiteId::fromString(self::UNPUBLISHED_ID),
                        default => $this->sites->nextIdentity(),
                    },
                    title: SiteTitle::fromString('Site ' . $index),
                    slug: Slug::fromString('site-' . $index),
                    url: SiteUrl::fromString(sprintf('https://www.site-%d.example.com', $index)),
                    date: SiteDate::fromString(sprintf('201%d-06-15', $index)),
                    role: SiteRole::fromTranslations(['en' => 'Developer ' . $index, 'fr' => 'Développeur ' . $index]),
                    technology: SiteTechnology::fromString('PHP, SQL'),
                    description: SiteDescription::fromTranslations(['en' => 'Description ' . $index]),
                    published: $index <= self::PUBLISHED_COUNT,
                    clickCount: $index * 10,
                    imageName: 3 === $index ? self::ANCHOR_IMAGE : null,
                    createdAt: $createdAt,
                    updatedAt: $createdAt,
                ));
            }
        });
    }
}
