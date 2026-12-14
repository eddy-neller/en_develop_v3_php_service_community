<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use ApiPlatform\Metadata\Operation;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Portfolio\UseCase\Command\ReplaceSiteImage\ReplaceSiteImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Portfolio\Dto\Site\SiteImageInput;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Portfolio\State\Site\SiteImageProcessor;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class SiteImageProcessorTest extends TestCase
{
    use SiteItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SiteImageProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SiteImageProcessor($this->commandBus, new SiteResourcePresenter());
    }

    public function testProcessAdaptsTheUploadAndDispatchesReplaceSiteImage(): void
    {
        $input = $this->createInput();

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): SiteItem {
                $this->assertInstanceOf(ReplaceSiteImageCommand::class, $command);
                $this->assertSame(self::SITE_ID, $command->siteId);
                $this->assertInstanceOf(SymfonyFileAdapter::class, $command->imageFile);
                $this->assertSame(__FILE__, $command->imageFile->getPathname());

                return $this->createSiteItem();
            });

        $resource = $this->processor->process($input, $this->operation, ['id' => self::SITE_ID]);

        $this->assertSame('/uploads/images/community/site/abc.png', $resource->imageUrl);
    }

    public static function provideInvalidData(): iterable
    {
        yield 'unexpected input' => [new stdClass()];
        yield 'missing file' => [new SiteImageInput()];
    }

    #[DataProvider('provideInvalidData')]
    public function testProcessThrowsOnInvalidData(object $data): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process($data, $this->operation, ['id' => self::SITE_ID]);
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

        $this->processor->process($this->createInput(), $this->operation, $uriVariables);
    }

    private function createInput(): SiteImageInput
    {
        $input = new SiteImageInput();
        $input->imageFile = new UploadedFile(__FILE__, 'site.png', 'image/png', null, true);

        return $input;
    }
}
