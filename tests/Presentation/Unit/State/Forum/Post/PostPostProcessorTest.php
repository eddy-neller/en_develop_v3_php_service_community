<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Post;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\UseCase\Command\ReplyToTopic\ReplyToTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Post\PostPostInput;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Forum\State\Post\PostPostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PostPostProcessorTest extends TestCase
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

    public function testProcessRepliesInTheNameOfTheWriter(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): PostItem {
                $this->assertInstanceOf(ReplyToTopicCommand::class, $command);
                $this->assertSame(self::TOPIC_ID, $command->topicId);
                $this->assertSame(self::AUTHOR_ID, $command->authorId);
                $this->assertSame('Glad to be here.', $command->content);

                return $this->createPostItem();
            });

        $post = $this->processor($this->reader(self::AUTHOR_ID))->process($this->createInput(), $this->operation);

        $this->assertSame(self::POST_ID, $post->id);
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

    private function createInput(): PostPostInput
    {
        $input = new PostPostInput();
        $input->topicId = self::TOPIC_ID;
        $input->content = 'Glad to be here.';

        return $input;
    }

    private function processor(ForumReader $reader): PostPostProcessor
    {
        return new PostPostProcessor($this->commandBus, $this->presenter(), $reader);
    }
}
