<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner;

use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

trait PartnerFactoryTrait
{
    private function createPartner(
        string $id = '550e8400-e29b-41d4-a716-446655440000',
        ?string $ownerId = '550e8400-e29b-41d4-a716-446655440011',
        bool $published = true,
        ?string $imageName = null,
    ): Partner {
        return Partner::reconstitute(
            id: PartnerId::fromString($id),
            ownerId: null !== $ownerId ? PartnerOwnerId::fromString($ownerId) : null,
            title: PartnerTitle::fromString('Café Crème'),
            slug: Slug::fromString('cafe-creme'),
            url: PartnerUrl::fromString('https://www.cafe-creme.fr'),
            description: PartnerDescription::fromTranslations(['en' => 'A coffee shop.', 'fr' => 'Un café.']),
            published: $published,
            clickCount: 42,
            imageName: $imageName,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }
}
