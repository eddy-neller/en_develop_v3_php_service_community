<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Question;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Application\Survey\UseCase\Command\UpdateQuestion\UpdateQuestionCommand;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Survey\Dto\Question\QuestionPatchInput;
use App\Presentation\Survey\State\Question\QuestionPatchProcessor;
use App\Tests\Presentation\Unit\State\Survey\SurveyItemFactoryTrait;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class QuestionPatchProcessorTest extends TestCase
{
    use SurveyItemFactoryTrait;

    public function testProcessPassesTheAnswersWithOrWithoutTheirId(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): QuestionItem {
                $this->assertInstanceOf(UpdateQuestionCommand::class, $command);
                $this->assertSame(self::QUESTION_ID, $command->questionId);
                $this->assertSame('Votre framework ?', $command->title);
                $this->assertSame([['id' => self::ANSWER_A, 'title' => 'Symfony'], ['id' => null, 'title' => 'Laravel']], $command->answers);
                $this->assertNull($command->published);

                return $this->createQuestionItem();
            });

        $input = new QuestionPatchInput();
        $input->title = 'Votre framework ?';
        $input->answers = [['id' => self::ANSWER_A, 'title' => 'Symfony'], ['title' => 'Laravel']];

        $resource = new QuestionPatchProcessor($commandBus, $this->presenter())
            ->process($input, $this->createStub(Operation::class), ['id' => self::QUESTION_ID]);

        $this->assertSame(self::QUESTION_ID, $resource->id);
    }

    public function testProcessLeavesTheAnswersAloneWhenAbsent(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): QuestionItem {
                $this->assertInstanceOf(UpdateQuestionCommand::class, $command);
                $this->assertNull($command->title);
                $this->assertNull($command->answers);
                $this->assertFalse($command->published);

                return $this->createQuestionItem(published: false);
            });

        $input = new QuestionPatchInput();
        $input->published = false;

        new QuestionPatchProcessor($commandBus, $this->presenter())->process($input, $this->createStub(Operation::class), ['id' => self::QUESTION_ID]);
    }

    public function testProcessRejectsAnotherInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new QuestionPatchProcessor($commandBus, $this->presenter())->process(new stdClass(), $this->createStub(Operation::class), ['id' => self::QUESTION_ID]);
    }

    public function testProcessRejectsAMissingId(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);

        new QuestionPatchProcessor($commandBus, $this->presenter())->process(new QuestionPatchInput(), $this->createStub(Operation::class), []);
    }
}
