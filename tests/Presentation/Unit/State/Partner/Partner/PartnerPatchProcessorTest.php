<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Partner\Partner;

use ApiPlatform\Metadata\Operation;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Partner\UseCase\Command\UpdatePartner\UpdatePartnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Partner\Dto\Partner\PartnerPatchInput;
use App\Presentation\Partner\State\Partner\PartnerPatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PartnerPatchProcessorTest extends TestCase
{
    use PartnerItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private PartnerPatchProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new PartnerPatchProcessor($this->commandBus, $this->presenter($this->reader(self::OTHER_ID, true)));
    }

    public function testProcessDispatchesOnlyTheSentFields(): void
    {
        $input = new PartnerPatchInput();
        $input->url = 'https://www.cafe-noir.fr';
        $input->published = false;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): PartnerItem {
                $this->assertInstanceOf(UpdatePartnerCommand::class, $command);
                $this->assertSame(self::PARTNER_ID, $command->partnerId);
                $this->assertSame('https://www.cafe-noir.fr', $command->url);
                $this->assertFalse($command->published);
                $this->assertNull($command->title);
                $this->assertNull($command->description);
                $this->assertNull($command->ownerId);

                return $this->createPartnerItem(published: false);
            });

        $resource = $this->processor->process($input, $this->operation, ['id' => self::PARTNER_ID]);

        $this->assertSame(self::PARTNER_ID, $resource->id);
        $this->assertFalse($resource->published);
    }

    public function testProcessHandsTheOwnerToTheCommand(): void
    {
        $input = new PartnerPatchInput();
        $input->userAccountId = self::OTHER_ID;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): PartnerItem {
                $this->assertInstanceOf(UpdatePartnerCommand::class, $command);
                $this->assertSame(self::OTHER_ID, $command->ownerId);

                return $this->createPartnerItem();
            });

        $this->processor->process($input, $this->operation, ['id' => self::PARTNER_ID]);
    }

    public function testProcessThrowsOnUnexpectedInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new stdClass(), $this->operation, ['id' => self::PARTNER_ID]);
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

        $this->processor->process(new PartnerPatchInput(), $this->operation, $uriVariables);
    }
}
