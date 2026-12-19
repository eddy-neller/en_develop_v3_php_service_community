<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Comment;

use ApiPlatform\Metadata\Operation;
use App\Application\News\UseCase\Command\DeleteComment\DeleteCommentCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\State\Comment\CommentDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CommentDeleteProcessorTest extends TestCase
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

    public static function provideEditors(): iterable
    {
        yield 'member' => [self::AUTHOR_ID, false];
        yield 'moderator' => [self::OTHER_ID, true];
    }

    #[DataProvider('provideEditors')]
    public function testProcessTellsTheCommandWhoDeletes(string $userAccountId, bool $isModerator): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) use ($userAccountId, $isModerator): null {
                $this->assertInstanceOf(DeleteCommentCommand::class, $command);
                $this->assertSame(self::COMMENT_ID, $command->commentId);
                $this->assertSame($userAccountId, $command->editorId);
                $this->assertSame($isModerator, $command->isModerator);

                return null;
            });

        new CommentDeleteProcessor($this->commandBus, $this->reader($userAccountId, false, $isModerator))
            ->process(null, $this->operation, ['id' => self::COMMENT_ID]);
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

        new CommentDeleteProcessor($this->commandBus, $this->reader())->process(null, $this->operation, $uriVariables);
    }
}
