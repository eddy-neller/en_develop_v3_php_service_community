<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\UseCase\Command\DeleteContact\DeleteContactCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Contact\State\Contact\ContactDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ContactDeleteProcessorTest extends TestCase
{
    use ContactStateTestTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProcessTellsTheCommandWhoRemoves(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(DeleteContactCommand::class, $command);
                $this->assertSame(self::CONTACT_ID, $command->contactId);
                $this->assertSame(self::REQUESTER_ID, $command->memberId);

                return null;
            });

        new ContactDeleteProcessor($this->commandBus, $this->currentMember())->process(null, $this->operation, ['id' => self::CONTACT_ID]);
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

        new ContactDeleteProcessor($this->commandBus, $this->currentMember())->process(null, $this->operation, $uriVariables);
    }
}
