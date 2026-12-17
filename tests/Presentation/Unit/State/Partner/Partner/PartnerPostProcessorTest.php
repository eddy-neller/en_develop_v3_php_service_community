<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Partner\Partner;

use ApiPlatform\Metadata\Operation;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Partner\UseCase\Command\CreatePartner\CreatePartnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Partner\Dto\Partner\PartnerPostInput;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Partner\State\Partner\PartnerPostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PartnerPostProcessorTest extends TestCase
{
    use PartnerItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public static function provideOwners(): iterable
    {
        yield 'a member proposes in its own name' => [false, null, self::OTHER_ID];
        yield 'a member cannot name someone else' => [false, self::OWNER_ID, self::OTHER_ID];
        yield 'an administrator names the owner' => [true, self::OWNER_ID, self::OWNER_ID];
        yield 'an administrator is never the owner by default' => [true, null, null];
    }

    #[DataProvider('provideOwners')]
    public function testProcessDispatchesCreatePartnerForTheRightOwner(bool $isAdministrator, ?string $named, ?string $expectedOwner): void
    {
        $input = new PartnerPostInput();
        $input->title = 'Café Crème';
        $input->url = 'https://www.cafe-creme.fr';
        $input->description = ['en' => 'A coffee shop.', 'fr' => 'Un café.'];
        $input->userAccountId = $named;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command) use ($expectedOwner): PartnerItem {
                $this->assertInstanceOf(CreatePartnerCommand::class, $command);
                $this->assertSame($expectedOwner, $command->ownerId);
                $this->assertSame('Café Crème', $command->title);
                $this->assertSame('https://www.cafe-creme.fr', $command->url);
                $this->assertSame(['en' => 'A coffee shop.', 'fr' => 'Un café.'], $command->description);

                return $this->createPartnerItem();
            });

        $resource = $this->processor($this->reader(self::OTHER_ID, $isAdministrator))
            ->process($input, $this->operation, [], ['request' => $this->requestIn('fr')]);

        $this->assertSame(self::PARTNER_ID, $resource->id);
        $this->assertSame('Un café.', $resource->description);
    }

    public function testProcessThrowsOnUnexpectedInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($this->reader())->process(new stdClass(), $this->operation);
    }

    private function processor(PartnerReader $reader): PartnerPostProcessor
    {
        return new PartnerPostProcessor($this->commandBus, $this->presenter($reader), $reader);
    }
}
