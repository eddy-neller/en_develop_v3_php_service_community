<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Comment;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\CommentItem;
use App\Application\News\UseCase\Command\PostComment\PostCommentCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Dto\Comment\CommentPostInput;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Comment\CommentPostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CommentPostProcessorTest extends TestCase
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

    public static function provideWriters(): iterable
    {
        yield 'member' => [self::AUTHOR_ID];
        yield 'moderator' => [self::OTHER_ID];
    }

    #[DataProvider('provideWriters')]
    public function testTheWriterIsTheAuthor(string $userAccountId): void
    {
        $input = new CommentPostInput();
        $input->articleId = self::ARTICLE_ID;
        $input->content = 'Great article!';

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) use ($userAccountId): CommentItem {
                $this->assertInstanceOf(PostCommentCommand::class, $command);
                $this->assertSame(self::ARTICLE_ID, $command->articleId);
                $this->assertSame($userAccountId, $command->authorId);
                $this->assertSame('Great article!', $command->content);

                return $this->createCommentItem();
            });

        $resource = $this->processor($this->reader($userAccountId))->process($input, $this->operation);

        $this->assertSame(self::COMMENT_ID, $resource->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader(self::AUTHOR_ID))->process(new stdClass(), $this->operation);
    }

    public function testProcessThrowsWithoutAWriter(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);

        $this->processor($this->reader())->process(new CommentPostInput(), $this->operation);
    }

    private function processor(NewsReader $reader): CommentPostProcessor
    {
        return new CommentPostProcessor($this->commandBus, $this->presenter($reader), $reader);
    }
}
