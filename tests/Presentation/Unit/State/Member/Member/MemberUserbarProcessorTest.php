<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Member\Member;

use ApiPlatform\Metadata\Operation;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Member\UseCase\Command\ReplaceMemberUserbar\ReplaceMemberUserbarCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Member\Dto\Member\MemberUserbarInput;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Member\State\Member\MemberUserbarProcessor;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class MemberUserbarProcessorTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private const string TOKEN_SUBJECT = '650e8400-e29b-41d4-a716-446655440000';

    public function testProcessOnMeUploadsForTheTokenSubject(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (ReplaceMemberUserbarCommand $command): MemberItem {
                $this->assertSame(self::TOKEN_SUBJECT, $command->userAccountId);
                $this->assertInstanceOf(SymfonyFileAdapter::class, $command->userbarFile);
                $this->assertSame(__FILE__, $command->userbarFile->getPathname());

                return $this->item(self::TOKEN_SUBJECT);
            });

        $resource = $this->processor($commandBus)->process($this->input(), $this->createStub(Operation::class));

        $this->assertSame('/uploads/images/community/userbar/abc.gif', $resource->userbarUrl);
    }

    public function testProcessForAnAdministratorTargetsTheMemberOfTheUrl(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with($this->callback(static fn (ReplaceMemberUserbarCommand $command): bool => self::ACCOUNT === $command->userAccountId))
            ->willReturn($this->item(self::ACCOUNT));

        $this->processor($commandBus)->process($this->input(), $this->createStub(Operation::class), ['userAccountId' => self::ACCOUNT]);
    }

    public static function provideInvalidData(): iterable
    {
        yield 'unexpected input' => [new stdClass()];
        yield 'missing file' => [new MemberUserbarInput()];
    }

    #[DataProvider('provideInvalidData')]
    public function testProcessThrowsOnInvalidData(object $data): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor($commandBus)->process($data, $this->createStub(Operation::class));
    }

    private function processor(CommandBusInterface $commandBus): MemberUserbarProcessor
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser(self::TOKEN_SUBJECT, null));

        return new MemberUserbarProcessor($commandBus, $this->presenter(), $security);
    }

    private function input(): MemberUserbarInput
    {
        $input = new MemberUserbarInput();
        $input->userbarFile = new UploadedFile(__FILE__, 'userbar.gif', 'image/gif', null, true);

        return $input;
    }

    private function item(string $userAccountId): MemberItem
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return new MemberItem($userAccountId, 'venom', null, null, null, null, null, null, 'abc.gif', 7, $at, $at);
    }

    private function presenter(): MemberResourcePresenter
    {
        $resolver = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/userbar/' . $name,
        );

        return new MemberResourcePresenter($resolver);
    }
}
