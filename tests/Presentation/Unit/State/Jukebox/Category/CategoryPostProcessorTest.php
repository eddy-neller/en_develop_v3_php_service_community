<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Category;

use App\Application\Jukebox\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\Dto\Category\CategoryPostInput;
use App\Presentation\Jukebox\State\Category\CategoryPostProcessor;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CategoryPostProcessorTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProcessDispatchesTheCreation(): void
    {
        $input = new CategoryPostInput();
        $input->title = 'Heavy';
        $input->parentId = self::PARENT_ID;

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with(new CreateCategoryCommand('Heavy', null, self::PARENT_ID))
            ->willReturn($this->categoryItem());

        $resource = new CategoryPostProcessor($commandBus, $this->presenter())->process($input, $this->operation());

        $this->assertSame(self::CATEGORY_ID, $resource->id);
    }

    public function testProcessRefusesAnUnexpectedInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new CategoryPostProcessor($commandBus, $this->presenter())->process(new stdClass(), $this->operation()));
    }
}
