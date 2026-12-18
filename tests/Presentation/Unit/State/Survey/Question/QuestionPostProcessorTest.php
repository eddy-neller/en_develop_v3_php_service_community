<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Question;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Application\Survey\UseCase\Command\CreateQuestion\CreateQuestionCommand;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Survey\Dto\Question\QuestionPostInput;
use App\Presentation\Survey\State\Question\QuestionPostProcessor;
use App\Tests\Presentation\Unit\State\Survey\SurveyItemFactoryTrait;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class QuestionPostProcessorTest extends TestCase
{
    use SurveyItemFactoryTrait;

    public function testProcessCreatesTheQuestionFromTheAnswerTitles(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): QuestionItem {
                $this->assertInstanceOf(CreateQuestionCommand::class, $command);
                $this->assertSame('Votre langage préféré ?', $command->title);
                $this->assertSame(['PHP', 'Python'], $command->answers);
                $this->assertTrue($command->published);

                return $this->createQuestionItem();
            });

        $input = new QuestionPostInput();
        $input->title = 'Votre langage préféré ?';
        $input->answers = [['title' => 'PHP'], ['title' => 'Python']];
        $input->published = true;

        $resource = new QuestionPostProcessor($commandBus, $this->presenter(true))->process($input, $this->createStub(Operation::class));

        $this->assertSame(self::QUESTION_ID, $resource->id);
        $this->assertTrue($resource->published);
    }

    public function testProcessRejectsAnotherInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new QuestionPostProcessor($commandBus, $this->presenter())->process(new stdClass(), $this->createStub(Operation::class));
    }
}
