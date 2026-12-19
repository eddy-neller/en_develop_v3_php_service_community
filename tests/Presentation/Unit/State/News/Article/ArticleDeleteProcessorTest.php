<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Article;

use ApiPlatform\Metadata\Operation;
use App\Application\News\UseCase\Command\DeleteArticle\DeleteArticleCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\State\Article\ArticleDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ArticleDeleteProcessorTest extends TestCase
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
        yield 'moderator' => [self::AUTHOR_ID, false];
        yield 'administrator' => [self::OTHER_ID, true];
    }

    #[DataProvider('provideEditors')]
    public function testProcessTellsTheCommandWhoDeletes(string $userAccountId, bool $isAdministrator): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) use ($userAccountId, $isAdministrator): null {
                $this->assertInstanceOf(DeleteArticleCommand::class, $command);
                $this->assertSame(self::ARTICLE_ID, $command->articleId);
                $this->assertSame($userAccountId, $command->editorId);
                $this->assertSame($isAdministrator, $command->isAdministrator);

                return null;
            });

        new ArticleDeleteProcessor($this->commandBus, $this->reader($userAccountId, $isAdministrator, true))
            ->process(null, $this->operation, ['id' => self::ARTICLE_ID]);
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

        new ArticleDeleteProcessor($this->commandBus, $this->reader())->process(null, $this->operation, $uriVariables);
    }
}
