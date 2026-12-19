<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Article;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\UseCase\Command\ReplaceArticleImage\ReplaceArticleImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Dto\Article\ArticleImageInput;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Article\ArticleImageProcessor;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ArticleImageProcessorTest extends TestCase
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

    public function testProcessAdaptsTheUploadAndTellsTheCommandWhoIllustrates(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): ArticleItem {
                $this->assertInstanceOf(ReplaceArticleImageCommand::class, $command);
                $this->assertSame(self::ARTICLE_ID, $command->articleId);
                $this->assertSame(self::OTHER_ID, $command->editorId);
                $this->assertTrue($command->isAdministrator);
                $this->assertInstanceOf(SymfonyFileAdapter::class, $command->imageFile);
                $this->assertSame(__FILE__, $command->imageFile->getPathname());

                return $this->createArticleItem();
            });

        $resource = $this->processor($this->reader(self::OTHER_ID, true))->process($this->createInput(), $this->operation, ['id' => self::ARTICLE_ID]);

        $this->assertSame('/uploads/images/community/news/abc.png', $resource->imageUrl);
    }

    public static function provideInvalidData(): iterable
    {
        yield 'unexpected input' => [new stdClass()];
        yield 'missing file' => [new ArticleImageInput()];
    }

    #[DataProvider('provideInvalidData')]
    public function testProcessThrowsOnInvalidData(object $data): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process($data, $this->operation, ['id' => self::ARTICLE_ID]);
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

    private function createInput(): ArticleImageInput
    {
        $input = new ArticleImageInput();
        $input->imageFile = new UploadedFile(__FILE__, 'article.png', 'image/png', null, true);

        return $input;
    }

    private function processor(NewsReader $reader): ArticleImageProcessor
    {
        return new ArticleImageProcessor($this->commandBus, $this->presenter($reader), $reader);
    }
}
