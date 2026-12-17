<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Partner\Partner;

use App\Application\Partner\Port\PartnerImageUrlResolverInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Presentation\Partner\Presenter\PartnerResourcePresenter;
use App\Presentation\Partner\Security\PartnerReader;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;

trait PartnerItemFactoryTrait
{
    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    private function createPartnerItem(bool $published = true, ?string $ownerId = self::OWNER_ID): PartnerItem
    {
        return new PartnerItem(
            id: self::PARTNER_ID,
            ownerId: $ownerId,
            title: 'Café Crème',
            slug: 'cafe-creme',
            url: 'https://www.cafe-creme.fr',
            description: ['en' => 'A coffee shop.', 'fr' => 'Un café.'],
            clickCount: 42,
            published: $published,
            imageName: 'abc.png',
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme.
     */
    private function reader(?string $userAccountId = null, bool $isAdministrator = false): PartnerReader
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturn($isAdministrator);

        return new PartnerReader($security);
    }

    private function presenter(?PartnerReader $reader = null): PartnerResourcePresenter
    {
        $resolver = $this->createStub(PartnerImageUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/partner/' . $name,
        );

        return new PartnerResourcePresenter($resolver, $reader ?? $this->reader());
    }

    private function requestIn(string $locale): Request
    {
        $request = new Request();
        $request->setLocale($locale);

        return $request;
    }
}
