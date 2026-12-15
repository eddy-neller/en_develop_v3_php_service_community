<?php

declare(strict_types=1);

namespace App\Presentation\Member\State\Member;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Member\ApiResource\MemberResource;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<MemberResource>
 */
final readonly class MemberGetProvider implements ProviderInterface
{
    use TargetMemberTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private MemberResourcePresenter $presenter,
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MemberResource
    {
        $member = $this->queryBus->dispatch(new DisplayMemberQuery($this->targetUserAccountId($uriVariables)));

        return $this->presenter->toResource($member);
    }

    protected function getSecurity(): Security
    {
        return $this->security;
    }
}
