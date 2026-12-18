<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Category;

use App\Application\Gallery\UseCase\Command\UpdateCategory\UpdateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\Dto\Category\CategoryPatchInput;
use App\Presentation\Gallery\State\Category\CategoryPatchProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CategoryPatchProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    /**
     * Le serializer n'appelle que les setters des champs présents : c'est ainsi qu'un `null` envoyé
     * se distingue d'un champ absent.
     */
    public function testProcessTellsASentNullFromAnAbsentField(): void
    {
        $input = new CategoryPatchInput();
        $input->setParentId(null);

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with(new UpdateCategoryCommand(self::CATEGORY_ID, null, false, null, true))
            ->willReturn($this->categoryItem());

        new CategoryPatchProcessor($commandBus, $this->presenter())->process($input, $this->operation(), ['id' => self::CATEGORY_ID]);
    }

    public function testProcessPassesTheSentValues(): void
    {
        $input = new CategoryPatchInput();
        $input->title = 'Oil painting';
        $input->setDescription('Paintings made with oil.');

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with(new UpdateCategoryCommand(self::CATEGORY_ID, 'Oil painting', true, 'Paintings made with oil.', false))
            ->willReturn($this->categoryItem());

        new CategoryPatchProcessor($commandBus, $this->presenter())->process($input, $this->operation(), ['id' => self::CATEGORY_ID]);

        $this->assertSame('Paintings made with oil.', $input->getDescription());
        $this->assertNull($input->getParentId());
    }

    public function testProcessRefusesAnUnexpectedInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new CategoryPatchProcessor($commandBus, $this->presenter())->process(new stdClass(), $this->operation(), ['id' => self::CATEGORY_ID]));
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new CategoryPatchProcessor($commandBus, $this->presenter())->process(new CategoryPatchInput(), $this->operation(), $uriVariables));
    }
}
