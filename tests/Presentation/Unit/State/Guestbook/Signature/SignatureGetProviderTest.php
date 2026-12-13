<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Guestbook\Signature;

use ApiPlatform\Metadata\Operation;
use App\Application\Guestbook\UseCase\Query\DisplaySignature\DisplaySignatureQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Guestbook\State\Signature\SignatureGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SignatureGetProviderTest extends TestCase
{
    use SignatureItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    private SignatureGetProvider $provider;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->provider = new SignatureGetProvider($this->queryBus, new SignatureResourcePresenter());
    }

    public function testProvideReturnsTheSignatureResource(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) {
                $this->assertInstanceOf(DisplaySignatureQuery::class, $query);
                $this->assertSame(self::SIGNATURE_ID, $query->signatureId);

                return $this->createSignatureItem();
            });

        $resource = $this->provider->provide($this->operation, ['id' => self::SIGNATURE_ID]);

        $this->assertSame(self::SIGNATURE_ID, $resource->id);
        $this->assertSame('Eddy', $resource->auteur);
        $this->assertSame('Bravo pour le site', $resource->message);
        $this->assertSame('2025-01-02 10:00:00', $resource->updatedAt->format('Y-m-d H:i:s'));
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

        $this->provider->provide($this->operation, $uriVariables);
    }
}
