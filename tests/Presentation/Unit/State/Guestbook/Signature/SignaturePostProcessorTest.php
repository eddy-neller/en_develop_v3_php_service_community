<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Guestbook\Signature;

use ApiPlatform\Metadata\Operation;
use App\Application\Guestbook\UseCase\Command\PostSignature\PostSignatureCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Guestbook\Dto\Signature\SignaturePostInput;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Guestbook\State\Signature\SignaturePostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SignaturePostProcessorTest extends TestCase
{
    use SignatureItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SignaturePostProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SignaturePostProcessor($this->commandBus, new SignatureResourcePresenter());
    }

    public function testProcessDispatchesPostSignature(): void
    {
        $input = new SignaturePostInput();
        $input->auteur = 'Eddy';
        $input->message = 'Bravo pour le site';

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) {
                $this->assertInstanceOf(PostSignatureCommand::class, $command);
                $this->assertSame('Eddy', $command->author);
                $this->assertSame('Bravo pour le site', $command->message);

                return $this->createSignatureItem();
            });

        $resource = $this->processor->process($input, $this->operation);

        $this->assertSame(self::SIGNATURE_ID, $resource->id);
        $this->assertSame('Eddy', $resource->auteur);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new stdClass(), $this->operation);
    }
}
