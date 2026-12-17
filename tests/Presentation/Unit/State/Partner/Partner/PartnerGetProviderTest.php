<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Partner\Partner;

use ApiPlatform\Metadata\Operation;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Partner\State\Partner\PartnerGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PartnerGetProviderTest extends TestCase
{
    use PartnerItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public static function provideReaders(): iterable
    {
        yield 'visitor' => [null, false];
        yield 'member' => [self::OTHER_ID, false];
        yield 'administrator' => [self::OTHER_ID, true];
    }

    #[DataProvider('provideReaders')]
    public function testProvideTellsTheQueryWhoIsReading(?string $userAccountId, bool $isAdministrator): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($userAccountId, $isAdministrator): PartnerItem {
                $this->assertInstanceOf(DisplayPartnerQuery::class, $query);
                $this->assertSame(self::PARTNER_ID, $query->partnerId);
                $this->assertSame($userAccountId, $query->viewerId);
                $this->assertSame($isAdministrator, $query->includeUnpublished);

                return $this->createPartnerItem();
            });

        $resource = $this->provider($this->reader($userAccountId, $isAdministrator))
            ->provide($this->operation, ['id' => self::PARTNER_ID], ['request' => $this->requestIn('fr')]);

        $this->assertSame(self::PARTNER_ID, $resource->id);
        $this->assertSame('Café Crème', $resource->title);
        $this->assertSame('cafe-creme', $resource->slug);
        $this->assertSame('https://www.cafe-creme.fr', $resource->url);
        $this->assertSame('Un café.', $resource->description);
        $this->assertSame(42, $resource->nbClic);
        $this->assertSame('/uploads/images/community/partner/abc.png', $resource->imageUrl);
    }

    public static function provideReservedFields(): iterable
    {
        $translations = ['description' => ['en' => 'A coffee shop.', 'fr' => 'Un café.']];

        yield 'visitor' => [null, false, self::OWNER_ID, null, null, null];
        yield 'another member' => [self::OTHER_ID, false, self::OWNER_ID, null, null, null];
        yield 'its owner' => [self::OWNER_ID, false, self::OWNER_ID, false, null, null];
        yield 'administrator' => [self::OTHER_ID, true, self::OWNER_ID, false, self::OWNER_ID, $translations];
        yield 'visitor, partner without owner' => [null, false, null, null, null, null];
        yield 'administrator, partner without owner' => [self::OTHER_ID, true, null, false, null, $translations];
    }

    /**
     * Un champ à `null` est absent de la réponse : qui ne doit pas connaître le propriétaire ou la
     * publication ne reçoit rien.
     *
     * @param array<string, array<string, string>>|null $translations
     */
    #[DataProvider('provideReservedFields')]
    public function testReservedFieldsDependOnTheReader(
        ?string $userAccountId,
        bool $isAdministrator,
        ?string $ownerId,
        ?bool $published,
        ?string $shownOwner,
        ?array $translations,
    ): void {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createPartnerItem(published: false, ownerId: $ownerId));

        $resource = $this->provider($this->reader($userAccountId, $isAdministrator))->provide($this->operation, ['id' => self::PARTNER_ID]);

        $this->assertSame($published, $resource->published);
        $this->assertSame($shownOwner, $resource->userAccountId);
        $this->assertSame($translations, $resource->translations);
    }

    public function testProvideFallsBackToEnglish(): void
    {
        $this->queryBus->expects($this->exactly(2))->method('dispatch')->willReturn($this->createPartnerItem());
        $provider = $this->provider($this->reader());

        $inGerman = $provider->provide($this->operation, ['id' => self::PARTNER_ID], ['request' => $this->requestIn('de')]);
        $withoutRequest = $provider->provide($this->operation, ['id' => self::PARTNER_ID]);

        $this->assertSame('A coffee shop.', $inGerman->description);
        $this->assertSame('A coffee shop.', $withoutRequest->description);
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideThrowsOnInvalidId(array $uriVariables): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->provider($this->reader())->provide($this->operation, $uriVariables);
    }

    private function provider(PartnerReader $reader): PartnerGetProvider
    {
        return new PartnerGetProvider($this->queryBus, $this->presenter($reader), $reader);
    }
}
