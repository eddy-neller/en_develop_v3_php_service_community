<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Member\Member;

use ApiPlatform\Metadata\Operation;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Member\UseCase\Command\UpdateMemberProfile\UpdateMemberProfileCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Member\Dto\Member\MemberProfileInput;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Member\State\Member\MemberProfileProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Même cible que le provider (`TargetMemberTrait`) : l'URL pour un administrateur, le jeton sur `/me`.
 */
final class MemberProfileProcessorTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private const string TOKEN_SUBJECT = '650e8400-e29b-41d4-a716-446655440000';

    public function testProcessDispatchesTheSentFieldsForTheTokenSubject(): void
    {
        $input = new MemberProfileInput();
        $input->city = '';
        $input->signature = 'Salut';

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (UpdateMemberProfileCommand $command): MemberItem {
                $this->assertSame(self::TOKEN_SUBJECT, $command->userAccountId);
                $this->assertSame('', $command->city);
                $this->assertSame('Salut', $command->signature);
                $this->assertNull($command->job);

                return $this->item(self::TOKEN_SUBJECT);
            });

        new MemberProfileProcessor($commandBus, $this->presenter(), $this->security(self::TOKEN_SUBJECT))
            ->process($input, $this->createStub(Operation::class));
    }

    public function testProcessForAnAdministratorTargetsTheMemberOfTheUrl(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with($this->callback(static fn (UpdateMemberProfileCommand $command): bool => self::ACCOUNT === $command->userAccountId))
            ->willReturn($this->item(self::ACCOUNT));

        new MemberProfileProcessor($commandBus, $this->presenter(), $this->security(self::TOKEN_SUBJECT))
            ->process(new MemberProfileInput(), $this->createStub(Operation::class), ['userAccountId' => self::ACCOUNT]);
    }

    public function testProcessThrowsOnUnexpectedInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new MemberProfileProcessor($commandBus, $this->presenter(), $this->security(self::TOKEN_SUBJECT))
            ->process(new stdClass(), $this->createStub(Operation::class));
    }

    private function security(?string $subject): Security
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null === $subject ? null : new InMemoryUser($subject, null));

        return $security;
    }

    private function item(string $userAccountId): MemberItem
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return new MemberItem($userAccountId, 'venom', 'Paris', null, null, null, null, null, null, 7, $at, $at);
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
