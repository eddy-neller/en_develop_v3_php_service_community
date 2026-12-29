<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Partner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

/**
 * Cinq partenaires, de plus en plus cliqués : les trois premiers publiés et illustrés, comme l'exige
 * `Partner::publish()`, les deux derniers en attente et sans image. L'ancre est le partenaire publié
 * le plus cliqué, qui ouvre la liste par défaut des visiteurs. Tous ont le même propriétaire, sauf le
 * cinquième, qui n'en a plus.
 */
final readonly class PartnerTestDataSeeder
{
    public const string ANCHOR_ID = '7b3e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string ANCHOR_TITLE = 'Partner 3';

    public const string ANCHOR_DATE = '2026-01-03 10:00:00';

    public const string PENDING_ID = '8c4f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string PENDING_TITLE = 'Partner 4';

    public const string ORPHAN_TITLE = 'Partner 5';

    public const string ANCHOR_IMAGE = '0123456789abcdef0123456789abcdef.png';

    public const int PUBLISHED_COUNT = 3;

    public const int COUNT = 5;

    public const int ANCHOR_CLICKS = 30;

    public function __construct(
        private PartnerRepositoryInterface $partners,
        private TransactionalInterface $transactional,
    ) {
    }

    public function seed(string $ownerId): void
    {
        $this->transactional->transactional(function () use ($ownerId): void {
            for ($index = 1; $index <= self::COUNT; ++$index) {
                $createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $index));

                $this->partners->add(Partner::reconstitute(
                    id: match ($index) {
                        3 => PartnerId::fromString(self::ANCHOR_ID),
                        4 => PartnerId::fromString(self::PENDING_ID),
                        default => $this->partners->nextIdentity(),
                    },
                    ownerId: self::COUNT === $index ? null : PartnerOwnerId::fromString($ownerId),
                    title: PartnerTitle::fromString('Partner ' . $index),
                    slug: Slug::fromString('partner-' . $index),
                    url: PartnerUrl::fromString(sprintf('https://www.partner-%d.example.com', $index)),
                    description: PartnerDescription::fromTranslations(
                        3 === $index ? ['en' => 'Description 3', 'fr' => 'Présentation 3'] : ['en' => 'Description ' . $index],
                    ),
                    published: $index <= self::PUBLISHED_COUNT,
                    clickCount: $index * 10,
                    imageName: match (true) {
                        3 === $index => self::ANCHOR_IMAGE,
                        $index <= self::PUBLISHED_COUNT => sprintf('%032d.png', $index),
                        default => null,
                    },
                    createdAt: $createdAt,
                    updatedAt: $createdAt,
                ));
            }
        });
    }
}
