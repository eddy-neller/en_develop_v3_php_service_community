<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Comment;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\CommentItem;
use App\Application\News\UseCase\Command\EditComment\EditCommentCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Dto\Comment\CommentPatchInput;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Comment\CommentPatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CommentPatchProcessorTest extends TestCase
{
    use NewsStateTestTrait;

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
            ->willReturnCallback(function ($command): CommentItem {
                $this->assertInstanceOf(EditCommentCommand::class, $command);
                $this->assertSame(self::COMMENT_ID, $command->commentId);
                $this->assertSame(self::OTHER_ID, $command->editorId);
                $this->assertTrue($command->isModerator);
                $this->assertSame('Moderated.', $command->content);

                return $this->createCommentItem();
            });

        $resource = $this->processor($this->reader(self::OTHER_ID, false, true))->process($this->createInput(), $this->operation, ['id' => self::COMMENT_ID]);

        $this->assertSame(self::COMMENT_ID, $resource->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process(new stdClass(), $this->operation, ['id' => self::COMMENT_ID]);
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

        $this->processor($this->reader())->process($this->createInput(), $this->operation, $uriVariables);
    }

    private function createInput(): CommentPatchInput
    {
        $input = new CommentPatchInput();
        $input->content = 'Moderated.';

        return $input;
    }

    private function processor(NewsReader $reader): CommentPatchProcessor
    {
        return new CommentPatchProcessor($this->commandBus, $this->presenter($reader), $reader);
    }
}
