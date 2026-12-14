<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use ApiPlatform\Metadata\Operation;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Portfolio\UseCase\Command\UpdateSite\UpdateSiteCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Portfolio\Dto\Site\SitePatchInput;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Portfolio\State\Site\SitePatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SitePatchProcessorTest extends TestCase
{
    use SiteItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SitePatchProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SitePatchProcessor($this->commandBus, new SiteResourcePresenter());
    }

    public function testProcessDispatchesOnlyTheSentFields(): void
    {
        $input = new SitePatchInput();
        $input->technologie = 'Symfony';
        $input->published = false;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): SiteItem {
                $this->assertInstanceOf(UpdateSiteCommand::class, $command);
                $this->assertSame(self::SITE_ID, $command->siteId);
                $this->assertSame('Symfony', $command->technology);
                $this->assertFalse($command->published);
                $this->assertNull($command->title);
                $this->assertNull($command->url);
                $this->assertNull($command->date);
                $this->assertNull($command->role);
                $this->assertNull($command->description);

                return $this->createSiteItem(published: false);
            });

        $resource = $this->processor->process($input, $this->operation, ['id' => self::SITE_ID]);

        $this->assertSame(self::SITE_ID, $resource->id);
        $this->assertFalse($resource->published);
    }

    public function testProcessThrowsOnUnexpectedInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new stdClass(), $this->operation, ['id' => self::SITE_ID]);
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

        $this->processor->process(new SitePatchInput(), $this->operation, $uriVariables);
    }
}
