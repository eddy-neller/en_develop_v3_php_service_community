<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Post;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\UseCase\Command\DeletePost\DeletePostCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\State\Post\PostDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PostDeleteProcessorTest extends TestCase
{
    use ForumStateTestTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProcessTellsTheCommandWhoDeletes(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(DeletePostCommand::class, $command);
                $this->assertSame(self::POST_ID, $command->postId);
                $this->assertSame(self::OTHER_ID, $command->editorId);
                $this->assertTrue($command->isModerator);

                return null;
            });

        new PostDeleteProcessor($this->commandBus, $this->reader(self::OTHER_ID, true))->process(null, $this->operation, ['id' => self::POST_ID]);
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

        new PostDeleteProcessor($this->commandBus, $this->reader())->process(null, $this->operation, $uriVariables);
    }
}
