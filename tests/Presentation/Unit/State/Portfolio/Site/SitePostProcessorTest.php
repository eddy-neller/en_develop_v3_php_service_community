<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use ApiPlatform\Metadata\Operation;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Portfolio\UseCase\Command\CreateSite\CreateSiteCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Portfolio\Dto\Site\SitePostInput;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Portfolio\State\Site\SitePostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SitePostProcessorTest extends TestCase
{
    use SiteItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SitePostProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SitePostProcessor($this->commandBus, new SiteResourcePresenter());
    }

    public function testProcessDispatchesCreateSiteAndPresentsTheSite(): void
    {
        $input = new SitePostInput();
        $input->title = 'Concours Outremer';
        $input->url = 'https://www.concours-outremer.org';
        $input->date = '2011-03-31';
        $input->role = ['en' => 'Developer', 'fr' => 'Développeur'];
        $input->technologie = 'PHP, SQL';
        $input->description = ['en' => 'A preparation site.'];
        $input->published = true;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): SiteItem {
                $this->assertInstanceOf(CreateSiteCommand::class, $command);
                $this->assertSame('Concours Outremer', $command->title);
                $this->assertSame('https://www.concours-outremer.org', $command->url);
                $this->assertSame('2011-03-31', $command->date);
                $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $command->role);
                $this->assertSame('PHP, SQL', $command->technology);
                $this->assertSame(['en' => 'A preparation site.'], $command->description);
                $this->assertTrue($command->published);

                return $this->createSiteItem();
            });

        $resource = $this->processor->process($input, $this->operation, [], ['request' => $this->requestIn('fr')]);

        $this->assertSame(self::SITE_ID, $resource->id);
        $this->assertSame('Développeur', $resource->role);
    }

    public function testProcessThrowsOnUnexpectedInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new stdClass(), $this->operation);
    }
}
