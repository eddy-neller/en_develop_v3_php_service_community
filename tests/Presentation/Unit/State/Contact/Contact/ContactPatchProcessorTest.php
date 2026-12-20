<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\UseCase\Command\AnswerContact\AnswerContactCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Contact\Dto\Contact\ContactPatchInput;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\State\Contact\ContactPatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ContactPatchProcessorTest extends TestCase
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

    public function testProcessSendsTheAnswerOfTheAuthenticatedMember(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): ContactItem {
                $this->assertInstanceOf(AnswerContactCommand::class, $command);
                $this->assertSame(self::CONTACT_ID, $command->contactId);
                $this->assertSame(self::RECIPIENT_ID, $command->memberId);
                $this->assertSame('accepted', $command->answer);

                return $this->createContactItem('accepted');
            });

        $resource = $this->processor()->process($this->input(), $this->operation, ['id' => self::CONTACT_ID]);

        $this->assertSame('accepted', $resource->state);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor()->process(new stdClass(), $this->operation, ['id' => self::CONTACT_ID]);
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

        $this->processor()->process($this->input(), $this->operation, $uriVariables);
    }

    private function input(): ContactPatchInput
    {
        $input = new ContactPatchInput();
        $input->state = 'accepted';

        return $input;
    }

    private function processor(): ContactPatchProcessor
    {
        return new ContactPatchProcessor($this->commandBus, new ContactResourcePresenter(), $this->currentMember(self::RECIPIENT_ID));
    }
}
