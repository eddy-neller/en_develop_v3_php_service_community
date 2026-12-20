<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Post;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\UseCase\Command\EditPost\EditPostCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Post\PostPatchInput;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Forum\State\Post\PostPatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PostPatchProcessorTest extends TestCase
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
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): PostItem {
                $this->assertInstanceOf(EditPostCommand::class, $command);
                $this->assertSame(self::POST_ID, $command->postId);
                $this->assertSame(self::AUTHOR_ID, $command->editorId);
                $this->assertFalse($command->isModerator);
                $this->assertSame('Moderated.', $command->content);

                return $this->createPostItem();
            });

        $this->processor($this->reader(self::AUTHOR_ID))->process($this->createInput(), $this->operation, ['id' => self::POST_ID]);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process(new stdClass(), $this->operation, ['id' => self::POST_ID]);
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

        $this->processor($this->reader())->process($this->createInput(), $this->operation, $uriVariables);
    }

    private function createInput(): PostPatchInput
    {
        $input = new PostPatchInput();
        $input->content = 'Moderated.';

        return $input;
    }

    private function processor(ForumReader $reader): PostPatchProcessor
    {
        return new PostPatchProcessor($this->commandBus, $this->presenter(), $reader);
    }
}
