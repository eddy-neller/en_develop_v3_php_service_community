<?php

declare(strict_types=1);

namespace App\Presentation\Member\State\Member;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Member\UseCase\Command\UpdateMemberProfile\UpdateMemberProfileCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Member\ApiResource\MemberResource;
use App\Presentation\Member\Dto\Member\MemberProfileInput;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProcessorInterface<mixed, MemberResource>
 */
final readonly class MemberProfileProcessor implements ProcessorInterface
{
    use TargetMemberTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private MemberResourcePresenter $presenter,
        private Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MemberResource
    {
        if (!$data instanceof MemberProfileInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new UpdateMemberProfileCommand(
            userAccountId: $this->targetUserAccountId($uriVariables),
            city: $data->city,
            hobbies: $data->hobbies,
            job: $data->job,
            quote: $data->quote,
            signature: $data->signature,
            website: $data->website,
        ));

        return $this->presenter->toResource($output);
    }

    protected function getSecurity(): Security
    {
        return $this->security;
    }
}
