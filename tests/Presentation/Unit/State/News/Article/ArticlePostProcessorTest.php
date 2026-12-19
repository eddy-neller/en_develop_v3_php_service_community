<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Article;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\UseCase\Command\CreateArticle\CreateArticleCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Dto\Article\ArticlePostInput;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Article\ArticlePostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ArticlePostProcessorTest extends TestCase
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
        yield 'moderator' => [self::AUTHOR_ID, false];
        yield 'administrator' => [self::OTHER_ID, true];
    }

    #[DataProvider('provideWriters')]
    public function testTheWriterIsTheAuthor(string $userAccountId, bool $isAdministrator): void
    {
        $input = new ArticlePostInput();
        $input->title = ['en' => 'Site launch'];
        $input->content = ['en' => 'The site is online.'];

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) use ($userAccountId): ArticleItem {
                $this->assertInstanceOf(CreateArticleCommand::class, $command);
                $this->assertSame($userAccountId, $command->authorId);
                $this->assertSame(['en' => 'Site launch'], $command->title);
                $this->assertSame(['en' => 'The site is online.'], $command->content);

                return $this->createArticleItem(published: false, authorId: $userAccountId);
            });

        $resource = $this->processor($this->reader($userAccountId, $isAdministrator, true))->process($input, $this->operation);

        $this->assertFalse($resource->published, "Son auteur sait que l'article est en attente.");
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader(self::AUTHOR_ID, false, true))->process(new stdClass(), $this->operation);
    }

    /**
     * La sécurité de l'opération l'interdit déjà : sans compte, rien à attribuer.
     */
    public function testProcessThrowsWithoutAWriter(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);

        $this->processor($this->reader())->process(new ArticlePostInput(), $this->operation);
    }

    private function processor(NewsReader $reader): ArticlePostProcessor
    {
        return new ArticlePostProcessor($this->commandBus, $this->presenter($reader), $reader);
    }
}
