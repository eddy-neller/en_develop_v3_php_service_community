<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\UseCase\Command\OpenTopic\OpenTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Topic\TopicPostInput;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Forum\State\Topic\TopicPostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class TopicPostProcessorTest extends TestCase
{
    use ForumStateTestTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProcessOpensTheTopicInTheNameOfTheWriter(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): TopicItem {
                $this->assertInstanceOf(OpenTopicCommand::class, $command);
                $this->assertSame(self::CHILD_ID, $command->categoryId);
                $this->assertSame(self::AUTHOR_ID, $command->authorId);
                $this->assertSame('Welcome', $command->title);
                $this->assertSame('Hello everyone!', $command->content);

                return $this->createTopicItem(withInitialPost: true);
            });

        $topic = $this->processor($this->reader(self::AUTHOR_ID))->process($this->createInput(), $this->operation);

        $this->assertSame(self::TOPIC_ID, $topic->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader(self::AUTHOR_ID))->process(new stdClass(), $this->operation);
    }

    /**
     * La route exige un compte : sans lui, c'est la configuration qui est fausse.
     */
    public function testProcessThrowsWithoutAWriter(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process($this->createInput(), $this->operation);
    }

    private function createInput(): TopicPostInput
    {
        $input = new TopicPostInput();
        $input->categoryId = self::CHILD_ID;
        $input->title = 'Welcome';
        $input->content = 'Hello everyone!';

        return $input;
    }

    private function processor(ForumReader $reader): TopicPostProcessor
    {
        return new TopicPostProcessor($this->commandBus, $this->presenter(), $reader);
    }
}
