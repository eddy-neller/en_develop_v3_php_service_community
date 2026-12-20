<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\UseCase\Command\UpdateTopic\UpdateTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Topic\TopicPatchInput;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Forum\State\Topic\TopicPatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class TopicPatchProcessorTest extends TestCase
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

    public function testProcessTellsTheCommandWhoEdits(): void
    {
        $input = new TopicPatchInput();
        $input->title = 'Welcome aboard';

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): TopicItem {
                $this->assertInstanceOf(UpdateTopicCommand::class, $command);
                $this->assertSame(self::TOPIC_ID, $command->topicId);
                $this->assertSame(self::OTHER_ID, $command->editorId);
                $this->assertTrue($command->isModerator);
                $this->assertSame('Welcome aboard', $command->title);
                $this->assertNull($command->content);

                return $this->createTopicItem(withInitialPost: true);
            });

        $this->processor($this->reader(self::OTHER_ID, true))->process($input, $this->operation, ['id' => self::TOPIC_ID]);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process(new stdClass(), $this->operation, ['id' => self::TOPIC_ID]);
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

        $this->processor($this->reader())->process(new TopicPatchInput(), $this->operation, $uriVariables);
    }

    private function processor(ForumReader $reader): TopicPatchProcessor
    {
        return new TopicPatchProcessor($this->commandBus, $this->presenter(), $reader);
    }
}
