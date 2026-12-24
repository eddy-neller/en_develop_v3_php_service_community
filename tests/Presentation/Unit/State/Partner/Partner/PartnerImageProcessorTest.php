<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Partner\Partner;

use ApiPlatform\Metadata\Operation;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Partner\UseCase\Command\ReplacePartnerImage\ReplacePartnerImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Partner\Dto\Partner\PartnerImageInput;
use App\Presentation\Partner\State\Partner\PartnerImageProcessor;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PartnerImageProcessorTest extends TestCase
{
    use PartnerItemFactoryTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private PartnerImageProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $reader = $this->reader(self::OTHER_ID, true);
        $this->processor = new PartnerImageProcessor($this->commandBus, $this->presenter($reader), $reader);
    }

    public function testProcessAdaptsTheUploadAndDispatchesReplacePartnerImage(): void
    {
        $input = $this->createInput();

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): PartnerItem {
                $this->assertInstanceOf(ReplacePartnerImageCommand::class, $command);
                $this->assertSame(self::PARTNER_ID, $command->partnerId);
                $this->assertSame(self::OTHER_ID, $command->editorId);
                $this->assertTrue($command->isAdministrator);
                $this->assertInstanceOf(SymfonyFileAdapter::class, $command->imageFile);
                $this->assertSame(__FILE__, $command->imageFile->getPathname());

                return $this->createPartnerItem();
            });

        $resource = $this->processor->process($input, $this->operation, ['id' => self::PARTNER_ID]);

        $this->assertSame('/uploads/images/community/partner/abc.png', $resource->imageUrl);
    }

    public static function provideInvalidData(): iterable
    {
        yield 'unexpected input' => [new stdClass()];
        yield 'missing file' => [new PartnerImageInput()];
    }

    #[DataProvider('provideInvalidData')]
    public function testProcessThrowsOnInvalidData(object $data): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process($data, $this->operation, ['id' => self::PARTNER_ID]);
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

    private function createInput(): PartnerImageInput
    {
        $input = new PartnerImageInput();
        $input->imageFile = new UploadedFile(__FILE__, 'partner.png', 'image/png', null, true);

        return $input;
    }
}
