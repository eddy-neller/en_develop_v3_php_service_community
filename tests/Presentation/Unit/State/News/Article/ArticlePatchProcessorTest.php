<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Article;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\UseCase\Command\UpdateArticle\UpdateArticleCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Dto\Article\ArticlePatchInput;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Article\ArticlePatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ArticlePatchProcessorTest extends TestCase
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
    public function testProcessTellsTheCommandWhoEdits(string $userAccountId, bool $isAdministrator): void
    {
        $input = new ArticlePatchInput();
        $input->title = ['en' => 'Site relaunch'];
        $input->content = ['en' => 'The site is back.'];
        $input->published = true;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) use ($userAccountId, $isAdministrator): ArticleItem {
                $this->assertInstanceOf(UpdateArticleCommand::class, $command);
                $this->assertSame(self::ARTICLE_ID, $command->articleId);
                $this->assertSame($userAccountId, $command->editorId);
                $this->assertSame($isAdministrator, $command->isAdministrator);
                $this->assertSame(['en' => 'Site relaunch'], $command->title);
                $this->assertSame(['en' => 'The site is back.'], $command->content);
                $this->assertTrue($command->published);

                return $this->createArticleItem();
            });

        $resource = $this->processor($this->reader($userAccountId, $isAdministrator, true))->process($input, $this->operation, ['id' => self::ARTICLE_ID]);

        $this->assertSame(self::ARTICLE_ID, $resource->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process(new stdClass(), $this->operation, ['id' => self::ARTICLE_ID]);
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

        $this->processor($this->reader())->process(new ArticlePatchInput(), $this->operation, $uriVariables);
    }

    private function processor(NewsReader $reader): ArticlePatchProcessor
    {
        return new ArticlePatchProcessor($this->commandBus, $this->presenter($reader), $reader);
    }
}
