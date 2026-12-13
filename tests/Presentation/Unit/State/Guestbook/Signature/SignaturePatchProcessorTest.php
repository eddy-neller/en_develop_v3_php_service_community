<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Guestbook\Signature;

use ApiPlatform\Metadata\Operation;
use App\Application\Guestbook\UseCase\Command\ModerateSignature\ModerateSignatureCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Guestbook\Dto\Signature\SignaturePatchInput;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Guestbook\State\Signature\SignaturePatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SignaturePatchProcessorTest extends TestCase
{
    use SignatureItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SignaturePatchProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SignaturePatchProcessor($this->commandBus, new SignatureResourcePresenter());
    }

    public function testProcessDispatchesModerateSignatureWithOmittedFieldsAsNull(): void
    {
        $input = new SignaturePatchInput();
        $input->message = 'Message corrigé';

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) {
                $this->assertInstanceOf(ModerateSignatureCommand::class, $command);
                $this->assertSame(self::SIGNATURE_ID, $command->signatureId);
                $this->assertNull($command->author);
                $this->assertSame('Message corrigé', $command->message);

                return $this->createSignatureItem();
            });

        $resource = $this->processor->process($input, $this->operation, ['id' => self::SIGNATURE_ID]);

        $this->assertSame(self::SIGNATURE_ID, $resource->id);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new stdClass(), $this->operation, ['id' => self::SIGNATURE_ID]);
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
    public function testProcessThrowsOnInvalidId(array $uriVariables): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new SignaturePatchInput(), $this->operation, $uriVariables);
    }
}
